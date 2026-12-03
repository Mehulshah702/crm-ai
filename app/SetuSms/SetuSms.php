<?php

namespace App\SetuSms;

use App\Jobs\SendStageChangeSmsJob;
use App\Models\Lead;
use App\Models\SmsTemplate;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The link to Setu-SMS, the separate SMS website and app that share this database (docs/setu-sms.md).
 *
 * A stage rule can send its SMS step through the employees' own phones instead of MSG91: give the SMS template the provider "Setu-SMS
 * (employee phones)". The rule fills the template in for the lead and asks Setu-SMS to send it from the phone of the lead's employee.
 * Setu-SMS owns everything after that (which phone, spacing, daily limit, quiet hours, opt-outs, delivery, the lead's timeline row).
 *
 * Server to server, signed: headers X-SetuCRM-Timestamp (unix seconds) and X-SetuCRM-Signature (hex hmac-sha256 of "{timestamp}.{body}"
 * with SETU_SMS_SECRET). With SETU_SMS_URL or SETU_SMS_SECRET empty the whole link is off and nothing changes for existing rules.
 */
class SetuSms
{
    /** The name a template's "provider" carries when its SMS must go out through Setu-SMS. */
    public const PROVIDER = 'Setu-SMS (employee phones)';

    public static function enabled(): bool
    {
        return filled(config('services.setu_sms.url')) && filled(config('services.setu_sms.secret'));
    }

    public static function isProvider(?string $name): bool
    {
        return $name === self::PROVIDER;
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
     * ##placeholders## of an SMS template filled with the lead's and contact's data (the keys of SmsTemplateController::leadVariables()/contactVariables()).
     * $phone = the number the SMS goes to: it is what ##contact_phone## becomes (else the contact's saved number).
     *
     * This and Setu-SMS's own renderer (its website and phone app: SmsTemplates::data/render) must give the same text for the same lead: both repos
     * render tests/fixtures/sms_template_contract.json (SetuSmsRenderContractTest). Change the wording rules in both, or neither.
     */
    public static function renderTemplate(Lead $lead, SmsTemplate $template, ?string $phone = null): string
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

    /** What every ##placeholder## stands for, for this lead. The stage rule's own map (MSG91 uses it too, untouched) with the two differences of an SMS from a SIM. */
    public static function data(Lead $lead, ?string $phone = null): array
    {
        $lead = Lead::with(['contact', 'assignee', 'source', 'stage', 'pipeline'])->find($lead->id) ?? $lead;
        $data = SendStageChangeSmsJob::buildCrmData($lead);
        // 1500.00 reads "1500", 99.90 reads "99.9" (Setu-SMS formats it so, and a customer should not read "Rs 1500.00")
        $data['lead_value'] = ($lead->value === null || $lead->value === '') ? '' : rtrim(rtrim(number_format((float) $lead->value, 2, '.', ''), '0'), '.');
        if ($phone) {
            $data['contact_phone'] = $phone;
        }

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
     * Ask Setu-SMS to send $text to the lead from its employee's phone. $ref names this SMS: asking twice with the same ref texts the customer once.
     *
     * @return array{0: bool, 1: string} [ok, a line for the log]
     */
    public static function send(int $adminId, int $leadId, string $text, string $ref, ?Carbon $notBefore = null): array
    {
        if (! self::enabled()) {
            return [false, 'Setu-SMS is not set up here (SETU_SMS_URL and SETU_SMS_SECRET are empty)'];
        }
        $body = json_encode(array_filter(['admin_id' => $adminId, 'lead_id' => $leadId, 'message' => $text, 'ref' => $ref, 'not_before' => $notBefore?->toIso8601String()], fn ($v) => $v !== null));
        $ts = (string) now()->timestamp;
        try {
            $res = Http::connectTimeout(4)->timeout(10)->acceptJson()->withHeaders(['X-SetuCRM-Timestamp' => $ts, 'X-SetuCRM-Signature' => self::sign($ts, $body, (string) config('services.setu_sms.secret'))])
                ->withBody($body, 'application/json')->post(rtrim((string) config('services.setu_sms.url'), '/').'/api/crm/v1/send');
        } catch (\Throwable $e) {
            Log::warning('SetuSms: Setu-SMS not reachable: '.$e->getMessage());

            return [false, 'Setu-SMS could not be reached: '.$e->getMessage()];
        }
        if ($res->successful()) {
            if (! $res->json('duplicate')) {
                SmsWebhooks::fire('sms.sent', $adminId, $leadId, [
                    'id' => $res->json('message_id'), 'ref' => $ref, 'body' => $text, 'status' => 'queued',
                    'scheduled_at' => $res->json('scheduled_at'), 'queued_at' => now()->toIso8601String(),
                ]);
            }

            return [true, ($res->json('duplicate') ? 'Setu-SMS already had this SMS' : 'Queued in Setu-SMS').($res->json('scheduled_at') ? ' for '.$res->json('scheduled_at') : '')];
        }
        $why = $res->json('message') ?: 'HTTP '.$res->status();
        Log::warning("SetuSms: Setu-SMS refused lead #{$leadId}: {$why}");

        return [false, 'Setu-SMS refused: '.$why];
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

        return [false, ['message' => $json['message'] ?? ('Setu-SMS answered HTTP '.$res->status()), 'code' => $json['code'] ?? null, 'status' => $res->status() >= 500 ? 502 : $res->status()]];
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
     * The recent SMS with a lead's customer, and what an AI must check before it answers (STOP, a person's own recent SMS, a newer text).
     * Server to server, for SetuCRM's own AI: no person at a screen, so no user. @return array [ok, answer: messages, opted_out, last_human_out_at, newest_inbound_id, numbers]
     */
    public static function conversation(Lead $lead, int $limit = 20, ?string $phone = null): array
    {
        return self::call('lead/conversation', array_filter(['admin_id' => (int) $lead->admin_id, 'lead_id' => (int) $lead->id, 'limit' => $limit, 'phone' => $phone], fn ($v) => $v !== null));
    }

    /**
     * An SMS SetuCRM sends on its own account (not a person's click): source "ai" (the auto-reply) or "stage_rule". It is automatic, so Setu-SMS applies the
     * phone's daily limit, gap and quiet hours, and refuses a customer who texted STOP. $replyToMessageId = the customer's SMS it answers: the answer leaves from
     * the phone that received it, to the number that texted. The same $ref sends once. @return array [ok, answer or the error]
     */
    public static function sendAutomatic(int $adminId, int $leadId, string $text, string $ref, string $source = 'ai', ?int $replyToMessageId = null, ?int $templateId = null): array
    {
        return self::call('send', array_filter(['admin_id' => $adminId, 'lead_id' => $leadId, 'message' => $text, 'ref' => $ref, 'source' => $source,
            'reply_to_message_id' => $replyToMessageId, 'template_id' => $templateId], fn ($v) => $v !== null));
    }

    /**
     * The SMS step of a stage rule. Fills the template in for the lead and queues it in Setu-SMS (after $delayMinutes when the step is delayed).
     * Never throws: the rule goes on; the answer is the line written to the rule's log.
     */
    public static function fromRule(Lead $lead, SmsTemplate $template, int $ruleId, int $stepId, int $delayMinutes = 0): string
    {
        try {
            if (! self::enabled()) {
                return "Skipped SMS - provider \"{$template->provider}\" is not set up (SETU_SMS_URL / SETU_SMS_SECRET)";
            }
            $text = self::renderTemplate($lead, $template);
            if ($text === '') {
                return "Skipped SMS - template #{$template->id} is empty for lead #{$lead->id}";
            }
            // one name per stage change: a retry of the same rule run is the same SMS, the lead entering the stage again later is a new one
            $ref = "rule:{$ruleId}:step:{$stepId}:lead:{$lead->id}:".now()->format('YmdHi');
            [$ok, $line] = self::send((int) $lead->admin_id, (int) $lead->id, $text, $ref, $delayMinutes > 0 ? now()->addMinutes($delayMinutes) : null);

            return ($ok ? 'SMS through Setu-SMS: ' : 'SMS through Setu-SMS FAILED: ').$line.($delayMinutes > 0 ? " (after {$delayMinutes} total minutes)" : '');
        } catch (\Throwable $e) {
            Log::error('SetuSms::fromRule failed: '.$e->getMessage());

            return 'SMS through Setu-SMS FAILED: '.$e->getMessage();
        }
    }
}
