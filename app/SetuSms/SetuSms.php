<?php

namespace App\SetuSms;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The link to Setu-SMS, the separate SMS website and app with its own database (docs/setu-sms.md).
 *
 * Setu-SMS and MSG91 are completely separate: Setu-SMS texts come from the employees' own phones, use only the templates in `setusms_templates`
 * (SetuSmsTemplate, written through MCP) and share no template, screen or job with MSG91's `sms_templates`. This class fills a Setu-SMS template in
 * for a lead and asks Setu-SMS to send it; Setu-SMS owns everything after that (which phone, spacing, daily limit, quiet hours, opt-outs, delivery,
 * the lead's timeline row).
 *
 * Server to server, signed: headers X-SetuCRM-Timestamp (unix seconds) and X-SetuCRM-Signature (hex hmac-sha256 of "{timestamp}.{body}"
 * with SETU_SMS_SECRET). With SETU_SMS_URL or SETU_SMS_SECRET empty the whole link is off.
 */
class SetuSms
{
    /** Placeholder key => label: what a Setu-SMS template may contain as ##key##. This list is Setu-SMS's own (the MSG91 editor has its own). */
    public const VARIABLES = [
        'lead_title' => 'Lead title', 'lead_value' => 'Lead value', 'lead_status' => 'Lead status', 'lead_priority' => 'Lead priority', 'lead_source' => 'Lead source',
        'pipeline_name' => 'Pipeline', 'stage_name' => 'Stage', 'assigned_to' => 'Assigned user', 'created_at' => 'Created date',
        'contact_name' => 'Contact name', 'contact_phone' => 'Contact phone', 'contact_email' => 'Contact email', 'contact_address' => 'Address', 'contact_city' => 'City',
        'contact_taluka' => 'Taluka', 'contact_district' => 'District', 'contact_state' => 'State', 'contact_country' => 'Country', 'contact_zip' => 'Zip code',
        'contact_pan' => 'PAN no', 'contact_source' => 'Contact source',
    ];

    public static function enabled(): bool
    {
        return filled(config('services.setu_sms.url')) && filled(config('services.setu_sms.secret'));
    }

    public static function sign(string $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    /** The signature of an event FROM Setu-SMS (it signs "setusms-event.{timestamp}.{body}"; see VerifySetuSmsSignature). */
    public static function signEvent(string $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', 'setusms-event.'.$timestamp.'.'.$body, $secret);
    }

    /**
     * ##placeholders## of a Setu-SMS template filled with the lead's and contact's data (the keys of self::VARIABLES).
     * $phone = the number the SMS goes to: it is what ##contact_phone## becomes (else the contact's saved number).
     *
     * The single renderer: Setu-SMS's website and phone app ask this (the `render` call) instead of filling templates themselves.
     * tests/fixtures/sms_template_contract.json pins the wording rules (SetuSmsRenderContractTest).
     */
    public static function renderTemplate(Lead $lead, SetuSmsTemplate $template, ?string $phone = null): string
    {
        return self::fill((string) $template->message, self::data($lead, $phone));
    }

    /** Many templates for one lead (the Messenger tab's template picker): the lead and its data are read once. @return array<int, string> template id => text */
    public static function renderMany(Lead $lead, iterable $templates, ?string $phone = null): array
    {
        $data = self::data($lead, $phone);
        $out = [];
        foreach ($templates as $t) {
            $out[(int) $t->id] = self::fill((string) $t->message, $data);
        }

        return $out;
    }

    /**
     * What every ##placeholder## stands for, for this lead. Built here, on purpose not borrowed from an MSG91 job: the two never share code.
     * 1500.00 reads "1500", 99.90 reads "99.9" (a customer should not read "Rs 1500.00").
     */
    public static function data(Lead $lead, ?string $phone = null): array
    {
        $lead = Lead::with(['contact', 'assignee', 'source', 'stage', 'pipeline'])->find($lead->id) ?? $lead;
        $contact = $lead->contact;
        $data = [
            // Lead
            'lead_title'      => $lead->title ?? '',
            'lead_value'      => ($lead->value === null || $lead->value === '') ? '' : rtrim(rtrim(number_format((float) $lead->value, 2, '.', ''), '0'), '.'),
            'lead_status'     => $lead->status ?? '',
            'lead_priority'   => $lead->priority ?? '',
            'lead_source'     => $lead->source?->name ?? '',
            'pipeline_name'   => $lead->pipeline?->name ?? '',
            'stage_name'      => $lead->stage?->name ?? '',
            'assigned_to'     => $lead->assignee?->name ?? '',
            'created_at'      => optional($lead->created_at)->format('d M Y') ?? '',
            // Contact
            'contact_name'    => $contact?->name ?? '',
            'contact_phone'   => $phone ?: ($contact?->phones()->whereNull('company_id')->value('phone') ?? ''),
            'contact_email'   => $contact?->emails()->whereNull('company_id')->value('email') ?? '',
            'contact_address' => $contact?->address ?? '',
            'contact_city'    => $contact?->city ?? '',
            'contact_taluka'  => $contact?->taluka ?? '',
            'contact_district' => $contact?->district ?? '',
            'contact_state'   => $contact?->state ?? '',
            'contact_country' => $contact?->country ?? '',
            'contact_zip'     => $contact?->zip_code ?? '',
            'contact_pan'     => $contact?->pan_no ?? '',
            'contact_source'  => $contact?->source?->name ?? '',
        ];

        return $data;
    }

    /** The text with each ##token## replaced; unknown or empty ones become nothing, runs of spaces become one. */
    public static function fill(string $message, array $data): string
    {
        $text = preg_replace_callback('/##([\w.]+)##/', fn ($m) => (string) ($data[$m[1]] ?? ''), $message);

        return trim(preg_replace('/[ \t]{2,}/', ' ', $text));
    }

    // ------------------------------------------------------------------ the nudge (docs/setu-sms-sync.md: POST {site}/api/crm/v1/changed)

    /** @var array<int, array<string, true>> company => scopes waiting to be announced at the end of this request */
    private static array $nudges = [];

    private static ?\WeakReference $nudgeApp = null;

    /**
     * Tell Setu-SMS that something changed for a company, so it syncs at once (scopes: "directory" = people, roles, pipelines, templates, shares; "big" = leads,
     * contacts and their phones and emails). A hint only, best effort: Setu-SMS also pulls every minute, so a lost nudge costs seconds, never data.
     * Sent once per company at the end of the request (after the answer has gone out), at most one per company every 2 seconds, never waits more than 3 seconds,
     * is skipped for 30 seconds after one failed, and never throws.
     *
     * @param  list<string>  $scopes
     */
    public static function nudge(int $adminId, array $scopes): void
    {
        if ($adminId <= 0 || ! self::enabled() || ! config('services.setu_sms.nudge', true)) {
            return;
        }
        foreach ($scopes as $scope) {
            if (in_array($scope, ['directory', 'big'], true)) {
                self::$nudges[$adminId][$scope] = true;
            }
        }
        if (! isset(self::$nudges[$adminId])) {
            return;
        }
        // one callback per application: Laravel runs every terminating callback at every terminate() of a long-lived process, and an empty queue sends nothing
        $app = app();
        if (self::$nudgeApp?->get() !== $app) {
            self::$nudgeApp = \WeakReference::create($app);
            $app->terminating(fn () => self::flushNudges());
        }
    }

    /** Throw away what nudge() collected and forget the terminating callback (tests: the queue is static). */
    public static function resetNudges(): void
    {
        self::$nudges = [];
        self::$nudgeApp = null;
    }

    /** Send what nudge() collected (the terminating callback; public so a test or a long import can flush on purpose). */
    public static function flushNudges(): void
    {
        $batch = self::$nudges;
        self::$nudges = [];
        foreach ($batch as $adminId => $scopes) {
            try {
                self::sendNudge((int) $adminId, array_keys($scopes));
            } catch (\Throwable $e) {
                Log::warning('SetuSms: nudge failed: '.$e->getMessage());
            }
        }
    }

    private static function sendNudge(int $adminId, array $scopes): void
    {
        // No "one per two seconds" window any more: it DROPPED the change that came a moment after another one, which then waited for the
        // next minute's pull. One hint per request is already collapsed in nudge(); the website joins hints that arrive while it is copying
        // (Runner: "again" note), and a site that does not answer is left alone for 30 seconds ("down").
        if (! self::enabled() || \Illuminate\Support\Facades\Cache::has('setusms:nudge:down')) {
            return;
        }
        sort($scopes);
        $body = json_encode(['admin_id' => $adminId, 'scopes' => array_values(array_reverse($scopes))]);   // "directory" before "big"
        $ts = (string) now()->timestamp;
        try {
            $res = Http::connectTimeout(1)->timeout(3)->acceptJson()->withHeaders(['X-SetuCRM-Timestamp' => $ts, 'X-SetuCRM-Signature' => self::sign($ts, $body, (string) config('services.setu_sms.secret'))])
                ->withBody($body, 'application/json')->post(rtrim((string) config('services.setu_sms.url'), '/').'/api/crm/v1/changed');
            \App\SetuSms\Sync\Status::nudged($adminId, $res->successful(), $res->status());
            if ($res->serverError()) {
                \Illuminate\Support\Facades\Cache::put('setusms:nudge:down', 1, 30);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Cache::put('setusms:nudge:down', 1, 30);
            \App\SetuSms\Sync\Status::nudged($adminId, false);
        }
    }

    /**
     * One signed call to Setu-SMS. Never throws.
     *
     * @return array{0: bool, 1: array} [ok, the JSON answer] or [false, ['message' => why, 'code' => …, 'status' => the HTTP status to pass on]]
     */
    private static function call(string $path, array $payload): array
    {
        if (! self::enabled()) {
            return [false, ['message' => 'Setu-SMS is not set up here (SETU_SMS_URL and SETU_SMS_SECRET are empty).', 'code' => 'disabled', 'status' => 503]];
        }
        $body = json_encode($payload);
        $ts = (string) now()->timestamp;
        try {
            $res = Http::connectTimeout(4)->timeout(12)->acceptJson()->withHeaders(['X-SetuCRM-Timestamp' => $ts, 'X-SetuCRM-Signature' => self::sign($ts, $body, (string) config('services.setu_sms.secret'))])
                ->withBody($body, 'application/json')->post(rtrim((string) config('services.setu_sms.url'), '/').'/api/crm/v1/'.ltrim($path, '/'));
        } catch (\Throwable $e) {
            Log::warning('SetuSms: Setu-SMS not reachable: '.$e->getMessage());

            return [false, ['message' => 'Setu-SMS could not be reached. Check that its website is running.', 'code' => 'unreachable', 'status' => 502]];
        }
        $json = (array) ($res->json() ?? []);
        if ($res->successful()) {
            return [true, $json];
        }

        // the refusal's own fields too (an "is_lead" answer says which lead), after the three every refusal has
        return [false, ['message' => $json['message'] ?? ('Setu-SMS answered HTTP '.$res->status()), 'code' => $json['code'] ?? null, 'status' => $res->status() >= 500 ? 502 : $res->status()] + $json];
    }

    /** The SMS tab of a lead: its conversation with the customer (every number saved on the contact, every phone) and who may text it from where. */
    public static function leadMessages(User $user, Lead $lead, int $afterId = 0, bool $markRead = false): array
    {
        return self::call('lead/messages', array_filter(['admin_id' => (int) $lead->admin_id, 'lead_id' => (int) $lead->id, 'user_id' => (int) $user->id,
            'after_id' => $afterId ?: null, 'mark_read' => $markRead ?: null], fn ($v) => $v !== null));
    }

    /**
     * Send an SMS to the lead from the SMS tab. $ref names this click: the same ref twice sends once.
     * A customer who texted STOP: Setu-SMS answers 409 code "opted_out_confirm" until the person has been asked and $confirmOptedOut is true.
     */
    public static function leadSend(User $user, Lead $lead, string $text, string $ref, ?string $phone = null, ?int $templateId = null, bool $confirmOptedOut = false): array
    {
        return self::call('lead/send', array_filter(['admin_id' => (int) $lead->admin_id, 'lead_id' => (int) $lead->id, 'user_id' => (int) $user->id,
            'text' => $text, 'ref' => $ref, 'phone' => $phone, 'template_id' => $templateId, 'confirm_opted_out' => $confirmOptedOut ?: null], fn ($v) => $v !== null));
    }

    /**
     * Send an SMS to a phone number that is not (or need not be) a lead, from $from's own phone: MCP `send_sms_to_number`. $ref names this send (same ref = once).
     * Setu-SMS refuses a number that belongs to a lead (code "is_lead": use leadSend, which keeps the lead's AI switch and timeline) and a customer who texted
     * STOP until $confirmOptedOut. @return array [ok, answer or the error]
     */
    public static function numberSend(User $from, string $phone, string $text, string $ref, ?string $name = null, ?int $templateId = null, bool $confirmOptedOut = false): array
    {
        return self::call('number/send', array_filter(['admin_id' => (int) ($from->admin_id ?? $from->id), 'user_id' => (int) $from->id, 'phone' => $phone, 'text' => $text,
            'ref' => $ref, 'name' => $name, 'template_id' => $templateId, 'confirm_opted_out' => $confirmOptedOut ?: null], fn ($v) => $v !== null));
    }

    /**
     * Campaigns (one text to many leads, sent from the employees' phones): $action preview | start | list | show | cancel. The payload carries admin_id and user_id (the
     * admin acting) plus what the action needs (docs/setu-sms-sync.md "Calls from SetuCRM"). @return array [ok, answer or the error]
     */
    public static function campaign(string $action, User $by, array $payload = []): array
    {
        return self::call('campaign/'.$action, array_filter(['admin_id' => (int) ($by->admin_id ?? $by->id), 'user_id' => (int) $by->id] + $payload, fn ($v) => $v !== null));
    }

    /**
     * The recent SMS with a lead's customer, and what an AI must check before it answers (STOP, a person's own recent SMS, a newer text).
     * Server to server, for SetuCRM's own AI: no person at a screen, so no user. @return array [ok, answer: messages, opted_out, last_human_out_at, newest_inbound_id, numbers]
     */
    public static function conversation(Lead $lead, int $limit = 20, ?string $phone = null): array
    {
        return self::call('lead/conversation', array_filter(['admin_id' => (int) $lead->admin_id, 'lead_id' => (int) $lead->id, 'limit' => $limit, 'phone' => $phone], fn ($v) => $v !== null));
    }

    /**
     * An SMS SetuCRM sends on its own account (not a person's click): source "ai" (the auto-reply). It is automatic, so Setu-SMS applies the
     * phone's daily limit, gap and quiet hours, and refuses a customer who texted STOP. $replyToMessageId = the customer's SMS it answers: the answer leaves from
     * the phone that received it, to the number that texted. The same $ref sends once. @return array [ok, answer or the error]
     */
    public static function sendAutomatic(int $adminId, int $leadId, string $text, string $ref, string $source = 'ai', ?int $replyToMessageId = null, ?int $templateId = null): array
    {
        return self::call('send', array_filter(['admin_id' => $adminId, 'lead_id' => $leadId, 'message' => $text, 'ref' => $ref, 'source' => $source,
            'reply_to_message_id' => $replyToMessageId, 'template_id' => $templateId], fn ($v) => $v !== null));
    }
}
