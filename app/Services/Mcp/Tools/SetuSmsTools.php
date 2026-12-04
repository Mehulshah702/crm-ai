<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\Lead;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\SetuSms\SetuSms;
use App\SetuSms\SetuSmsTemplate;
use App\SetuSms\SmsAiSettings;
use App\SetuSms\Sync\Render;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Setu-SMS, run from MCP: its templates, texting a number that is not a lead, campaigns to many leads and the AI-by-SMS switches.
 * (Texting one lead is send_lead_sms in SmsMessengerTools: the Messenger tab's own send.)
 *
 * Setu-SMS templates live ONLY here: they are written by these tools into their own table (SetuSmsTemplate) and nowhere else. MSG91's
 * templates, providers and Bulk SMS (MessagingTools, send_bulk_sms) are a different table and different tools, and are never mixed with these.
 *
 * Every send goes out from a real SIM and spends an employee's airtime, so the bulk ones are two steps: preview, then start with the audience size the
 * person was shown (expected_count) and confirm. Setu-SMS applies its own rules to every SMS: the phone's daily limit, the gap, quiet hours, STOP.
 */
class SetuSmsTools implements ToolModule
{
    use ActsAsAdmin;

    private const MAX_EXCLUDED = 5000;

    public function tools(): array
    {
        $int  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str  = fn (string $d) => ['type' => 'string', 'description' => $d];
        $bool = fn (string $d) => ['type' => 'boolean', 'description' => $d];
        $obj  = fn (array $props, array $required = []) => array_filter(['type' => 'object', 'properties' => $props ?: (object) [], 'required' => $required, 'additionalProperties' => false], fn ($v) => $v !== []);
        $tpl  = $int('From list_setusms_templates.');
        $audience = [
            'pipeline_id' => $int('Only leads of this sales pipeline (list_pipelines).'),
            'stage_ids'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Only leads in these stages (list_pipelines).'],
            'assigned_to' => $int('Only leads owned by this user (list_users).'),
            'status'      => ['type' => 'string', 'enum' => ['open', 'won', 'lost'], 'description' => 'Only leads with this status.'],
            'include_ai_off_leads' => $bool('Default false: leads whose AI switch is OFF are left out, because an AI agent may not message them itself. Set true ONLY when a person explicitly asked to include them.'),
        ];

        return [
            'list_setusms_templates' => [
                'description' => "List the company's Setu-SMS templates (the ready-made texts employees send from their own phones, picked in a lead's Messenger tab and in Setu-SMS, and the only ones the AI auto-reply may choose from). These are NOT the MSG91 templates (list_templates, channel sms).",
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->list($admin),
            ],
            'get_setusms_template' => [
                'description' => 'Get one Setu-SMS template with the ##placeholders## it uses and the full list of placeholders a template may contain.',
                'schema'      => $obj(['template_id' => $tpl], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->get($admin, $args),
            ],
            'create_setusms_template' => [
                'description' => 'Create a Setu-SMS template. Write plain SMS text (up to 1600 characters, keep it short) and insert CRM values as ##placeholder##, e.g. "Hi ##contact_name##, your order is ready." SetuCRM fills the placeholders in for each customer; one that has no value for a customer becomes nothing. No provider, no Template ID: Setu-SMS sends from the employees\' phones, not through MSG91. The optional ai_hint tells the AI auto-reply WHEN to pick this template.',
                'schema'      => $obj([
                    'name'    => $str('A short name shown in the pickers. Unique within the company.'),
                    'message' => $str('The SMS text, with ##placeholders##.'),
                    'ai_hint' => $str('Optional, max 300 characters: when the AI auto-reply should send this one, e.g. "The customer asks for the price".'),
                ], ['name', 'message']),
                'handler'     => fn (User $admin, array $args) => $this->create($admin, $args),
            ],
            'update_setusms_template' => [
                'description' => 'Edit a Setu-SMS template; only the fields passed change. An empty ai_hint clears it. SMS already sent or queued keep the text they were sent with.',
                'schema'      => $obj([
                    'template_id' => $tpl,
                    'name'        => $str('New name.'),
                    'message'     => $str('New SMS text, with ##placeholders##.'),
                    'ai_hint'     => ['type' => ['string', 'null'], 'description' => 'Max 300 characters; empty or null clears it.'],
                ], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->update($admin, $args),
            ],
            'delete_setusms_template' => [
                'description' => 'Delete a Setu-SMS template. Campaigns already started keep their text; sent SMS keep their history. Requires confirm: true.',
                'schema'      => $obj(['template_id' => $tpl, 'confirm' => $bool('Must be true.')], ['template_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->delete($admin, $args),
            ],
            'preview_setusms_template' => [
                'description' => 'Show a Setu-SMS template filled in for one lead (and optionally one of its numbers), exactly as it would be sent, and which placeholders had no value for that customer. Sends nothing.',
                'schema'      => $obj(['template_id' => $tpl, 'lead_id' => $int('From list_leads, search_pipeline_leads or find_contact.'),
                    'phone' => $str('Optional: the number it would go to (becomes ##contact_phone##).')], ['template_id', 'lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->preview($admin, $args),
            ],

            'send_sms_to_number' => [
                'description' => "Send an SMS to a phone number that is NOT saved on a lead, from one employee's own phone (Setu-SMS). Give the text, or a Setu-SMS template (only ##contact_name## and ##contact_phone## can be filled: there is no lead). A number that belongs to a lead is refused: use send_lead_sms for it, so the lead's AI switch and timeline apply. A customer who texted STOP is not texted unless a person explicitly confirms (confirm_opted_out). Goes out from a real SIM and costs airtime: keep it short. The same text to the same number twice in one minute is sent once.",
                'schema'      => $obj([
                    'phone'        => $str('The number, with or without country code.'),
                    'from_user_id' => $int("The employee whose phone sends it (list_users): their phone must be signed in to Setu-SMS."),
                    'text'         => $str('The SMS text (up to 1600 characters). Give this or template_id.'),
                    'template_id'  => $int('A Setu-SMS template (list_setusms_templates). Give this or text.'),
                    'name'         => $str('Optional: what to call the person (##contact_name##, and the chat name).'),
                    'confirm_opted_out' => $bool('Only after a person has explicitly said to text a customer who sent STOP anyway.'),
                ], ['phone', 'from_user_id']),
                'handler'     => fn (User $admin, array $args) => $this->sendToNumber($admin, $args),
            ],

            'preview_setusms_campaign' => [
                'description' => 'Count the leads a Setu-SMS campaign would text (leads with a saved phone number, narrowed by the filters) and show a few names. Sends nothing. Always run this first and show the person the number.',
                'schema'      => $obj($audience),
                'handler'     => fn (User $admin, array $args) => $this->campaignPreview($admin, $args),
            ],
            'start_setusms_campaign' => [
                'description' => "Start a Setu-SMS campaign: one text to many leads, sent one by one from each lead's own employee's phone over the next minutes and hours (daily limit per phone, gaps between SMS, never to a number that texted STOP). Costs the employees' airtime and cannot be recalled once sent, only stopped (cancel_setusms_campaign). Run preview_setusms_campaign first, show the person the count, then pass it as expected_count: the campaign is refused if the audience is a different size now. Needs confirm: true. Give template_id (a Setu-SMS template) or message (text with optional ##placeholders##).",
                'schema'      => $obj([
                    'name'           => $str('A name for the campaign, shown in Setu-SMS.'),
                    'template_id'    => $int('A Setu-SMS template (list_setusms_templates). Give this or message.'),
                    'message'        => $str('The SMS text, up to 1600 characters. Give this or template_id.'),
                    'expected_count' => $int('The audience size preview_setusms_campaign returned for these same filters.'),
                    'confirm'        => $bool('Must be true: a person has seen the count and agreed.'),
                ] + $audience, ['name', 'expected_count', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->campaignStart($admin, $args),
            ],
            'list_setusms_campaigns' => [
                'description' => 'List the latest Setu-SMS campaigns with their progress (queued, sent, delivered, failed, replied).',
                'schema'      => $obj(['limit' => $int('How many, default 20, max 50.')]),
                'handler'     => fn (User $admin, array $args) => $this->campaignCall($admin, 'list', ['limit' => max(1, min(50, (int) ($args['limit'] ?? 20)))]),
            ],
            'get_setusms_campaign' => [
                'description' => 'One Setu-SMS campaign with its progress.',
                'schema'      => $obj(['campaign_id' => $int('From list_setusms_campaigns.')], ['campaign_id']),
                'handler'     => fn (User $admin, array $args) => $this->campaignCall($admin, 'show', ['campaign_id' => (int) ($args['campaign_id'] ?? 0)]),
            ],
            'cancel_setusms_campaign' => [
                'description' => 'Stop a Setu-SMS campaign: SMS still waiting are cancelled; the ones already sent stay sent. Requires confirm: true.',
                'schema'      => $obj(['campaign_id' => $int('From list_setusms_campaigns.'), 'confirm' => $bool('Must be true.')], ['campaign_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->campaignCancel($admin, $args),
            ],

            'get_setusms_ai_settings' => [
                'description' => "What the AI may do with SMS for this company (the Setu-SMS page → AI replies by SMS): the AI draft button, the automatic answer to a customer's text, and its limits. Also how many Setu-SMS templates the AI may choose from.",
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->aiGet($admin),
            ],
            'update_setusms_ai_settings' => [
                'description' => "Change the AI-by-SMS settings; only the fields passed change. Turning auto_reply ON makes the AI text customers by itself (it picks one of the Setu-SMS templates, never writes its own text), so it needs confirm: true, and only after a person explicitly asked for it. Turning it off needs no confirmation.",
                'schema'      => $obj([
                    'draft_enabled'          => $bool('The AI draft button in the Messenger tab (a person always reads and sends).'),
                    'auto_reply'             => $bool('Answer a customer\'s text automatically with one Setu-SMS template. Off by default.'),
                    'auto_max_per_day'       => $int('Most automatic answers per customer in 24 hours, 0-10.'),
                    'auto_delay_seconds'     => $int('Wait before answering, 10-900 seconds (lets a person who is already typing go first).'),
                    'human_cooldown_minutes' => $int('No automatic answer within this many minutes of a person\'s own SMS, 0-1440.'),
                    'instructions'           => ['type' => ['string', 'null'], 'description' => 'Business instructions for the AI, max 2000 characters; empty or null clears them.'],
                    'confirm'                => $bool('Required when turning auto_reply on.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->aiUpdate($admin, $args),
            ],
        ];
    }

    // ------------------------------------------------------------------ templates

    private function payload(SetuSmsTemplate $t): array
    {
        $used = Render::tokensIn((string) $t->message);

        return ['id' => $t->id, 'name' => $t->name, 'message' => $t->message, 'ai_hint' => $t->ai_hint, 'placeholders' => $used,
            'unknown_placeholders' => array_values(array_diff($used, array_keys(SetuSms::VARIABLES))), 'updated_at' => $t->updated_at?->toDateTimeString()];
    }

    private function owned(User $admin, array $args): SetuSmsTemplate
    {
        $id = (int) ($args['template_id'] ?? 0);

        return SetuSmsTemplate::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("Setu-SMS template {$id} was not found for this tenant. Use list_setusms_templates (MSG91 templates are listed by list_templates and cannot be used here).");
    }

    public function list(User $admin): array
    {
        return ['templates' => SetuSmsTemplate::forCompany($this->adminIdOf($admin))->get()->map(fn ($t) => $this->payload($t))->values()->all(),
            'placeholders' => SetuSms::VARIABLES];
    }

    public function get(User $admin, array $args): array
    {
        return $this->payload($this->owned($admin, $args)) + ['available_placeholders' => SetuSms::VARIABLES];
    }

    /** @return array{name?: string, message?: string, ai_hint?: ?string} the cleaned fields that were passed */
    private function fields(array $args, bool $creating): array
    {
        $out = [];
        if ($creating || array_key_exists('name', $args)) {
            $name = trim((string) ($args['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 255) {
                throw new McpToolException('name is required and may be at most 255 characters.');
            }
            $out['name'] = $name;
        }
        if ($creating || array_key_exists('message', $args)) {
            $message = trim((string) ($args['message'] ?? ''));
            if ($message === '' || mb_strlen($message) > 1600) {
                throw new McpToolException('message is required and may be at most 1600 characters.');
            }
            $out['message'] = $message;
        }
        if (array_key_exists('ai_hint', $args)) {
            $hint = trim((string) ($args['ai_hint'] ?? ''));
            if (mb_strlen($hint) > 300) {
                throw new McpToolException('ai_hint may be at most 300 characters.');
            }
            $out['ai_hint'] = $hint === '' ? null : $hint;
        }

        return $out;
    }

    private function assertNameFree(int $adminId, string $name, ?int $exceptId = null): void
    {
        $taken = SetuSmsTemplate::where('admin_id', $adminId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->exists();
        if ($taken) {
            throw new McpToolException("A Setu-SMS template named \"{$name}\" already exists. Pick another name, or update that one (list_setusms_templates).");
        }
    }

    public function create(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $f = $this->fields($args, true);
        $this->assertNameFree($adminId, $f['name']);
        $t = SetuSmsTemplate::create($f + ['admin_id' => $adminId]);

        return $this->payload($t);
    }

    public function update(User $admin, array $args): array
    {
        $t = $this->owned($admin, $args);
        $f = $this->fields($args, false);
        if (isset($f['name'])) {
            $this->assertNameFree((int) $t->admin_id, $f['name'], (int) $t->id);
        }
        if ($f) {
            $t->update($f);
        }

        return $this->payload($t->fresh());
    }

    public function delete(User $admin, array $args): array
    {
        $t = $this->owned($admin, $args);
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('confirm must be true to delete the template.');
        }
        $name = $t->name;
        $t->delete();

        return ['deleted_template_id' => (int) $args['template_id'], 'name' => $name];
    }

    public function preview(User $admin, array $args): array
    {
        $t = $this->owned($admin, $args);
        $lead = Lead::where('admin_id', $this->adminIdOf($admin))->find((int) ($args['lead_id'] ?? 0))
            ?? throw new McpToolException('lead_id '.($args['lead_id'] ?? '').' was not found for this tenant. Use list_leads or search_pipeline_leads.');
        $phone = ! empty($args['phone']) ? (string) $args['phone'] : null;
        $data = SetuSms::data($lead, $phone);
        $text = SetuSms::fill((string) $t->message, $data);

        return ['template_id' => $t->id, 'lead_id' => $lead->id, 'text' => $text, 'characters' => mb_strlen($text),
            'empty_placeholders' => array_values(array_filter(Render::tokensIn((string) $t->message), fn ($k) => ((string) ($data[$k] ?? '')) === ''))];
    }

    // ------------------------------------------------------------------ one number

    public function sendToNumber(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $phone = trim((string) ($args['phone'] ?? ''));
        if ($phone === '' || preg_match('/\d{6,}/', preg_replace('/\D/', '', $phone) ?? '') !== 1) {
            throw new McpToolException('phone must be a phone number.');
        }
        $from = User::where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))->find((int) ($args['from_user_id'] ?? 0))
            ?? throw new McpToolException('from_user_id '.($args['from_user_id'] ?? '').' is not a person of this company. Use list_users.');
        $name = trim((string) ($args['name'] ?? '')) ?: null;
        $templateId = null;
        $hasText = trim((string) ($args['text'] ?? '')) !== '';
        $hasTemplate = ! empty($args['template_id']);
        if ($hasText === $hasTemplate) {
            throw new McpToolException('Give exactly one of text or template_id.');
        }
        if ($hasTemplate) {
            $t = $this->owned($admin, $args);
            $templateId = (int) $t->id;
            $text = SetuSms::fill((string) $t->message, array_filter(['contact_phone' => $phone, 'contact_name' => $name], fn ($v) => $v !== null));
        } else {
            $text = trim((string) $args['text']);
        }
        if ($text === '' || mb_strlen($text) > 1600) {
            throw new McpToolException('The text is empty (the template had nothing to fill in) or longer than 1600 characters.');
        }

        $ref = 'mcp-number:'.sha1($phone.'|'.$text).':'.now()->format('YmdHi');
        [$ok, $r] = SetuSms::numberSend($from, $phone, $text, $ref, $name, $templateId, ! empty($args['confirm_opted_out']));
        if (! $ok) {
            $code = $r['code'] ?? null;
            if ($code === 'opted_out_confirm') {
                throw new McpToolException('This customer texted STOP earlier, so the SMS was NOT sent. Ask the person whether to text them anyway; only if they clearly say yes, call send_sms_to_number again with confirm_opted_out true.');
            }
            if ($code === 'is_lead') {
                throw new McpToolException('This number is saved on a lead (#'.($r['lead_id'] ?? '?').'). Use send_lead_sms with that lead_id, so the lead\'s AI switch and timeline apply.');
            }
            throw new McpToolException((string) ($r['message'] ?? 'Setu-SMS refused the SMS.'));
        }

        return ['queued' => true, 'duplicate' => (bool) ($r['duplicate'] ?? false), 'sms_id' => $r['message_id'] ?? null, 'status' => $r['status'] ?? null,
            'to' => $r['number'] ?? null, 'from_user_id' => $from->id, 'text' => $text, 'warning' => $r['warning'] ?? null];
    }

    // ------------------------------------------------------------------ campaigns

    /** The filters of a campaign call, validated: pipeline_id, stage_ids, assigned_to, status. */
    private function filters(array $args): array
    {
        $status = $args['status'] ?? null;
        if ($status !== null && ! in_array($status, ['open', 'won', 'lost'], true)) {
            throw new McpToolException('status must be open, won or lost.');
        }
        $f = ['pipeline_id' => ! empty($args['pipeline_id']) ? (int) $args['pipeline_id'] : null,
            'stage_ids' => array_values(array_filter(array_map('intval', (array) ($args['stage_ids'] ?? [])))),
            'assigned_to' => ! empty($args['assigned_to']) ? (int) $args['assigned_to'] : null, 'status' => $status];

        return array_filter($f, fn ($v) => $v !== null && $v !== []);
    }

    /** Leads of this company whose AI switch is OFF: an AI agent may not message them itself, so a campaign skips them unless a person said otherwise. */
    private function aiOffLeadIds(int $adminId): array
    {
        return DB::table('leads')->where('admin_id', $adminId)->whereNull('deleted_at')->where('ai_enabled', false)->limit(self::MAX_EXCLUDED)->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    private function audiencePayload(User $admin, array $args): array
    {
        $payload = ['filters' => $this->filters($args)];
        if (empty($args['include_ai_off_leads'])) {
            $ids = $this->aiOffLeadIds($this->adminIdOf($admin));
            if ($ids) {
                $payload['exclude_lead_ids'] = $ids;
            }
        }

        return $payload;
    }

    private function campaignCall(User $admin, string $action, array $payload): array
    {
        [$ok, $r] = SetuSms::campaign($action, $admin, $payload);
        if (! $ok) {
            throw new McpToolException((string) ($r['message'] ?? 'Setu-SMS refused the request.'));
        }

        return $r;
    }

    public function campaignPreview(User $admin, array $args): array
    {
        $r = $this->campaignCall($admin, 'preview', $this->audiencePayload($admin, $args));

        return $r + ['note' => empty($args['include_ai_off_leads']) ? 'Leads whose AI switch is off are left out.' : 'Leads whose AI switch is off are included (a person asked for it).'];
    }

    public function campaignStart(User $admin, array $args): array
    {
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('confirm must be true: run preview_setusms_campaign, show the person the count, and only start once they agree.');
        }
        $name = trim((string) ($args['name'] ?? ''));
        if ($name === '') {
            throw new McpToolException('name is required.');
        }
        $hasText = trim((string) ($args['message'] ?? '')) !== '';
        $hasTemplate = ! empty($args['template_id']);
        if ($hasText === $hasTemplate) {
            throw new McpToolException('Give exactly one of template_id or message.');
        }
        $templateId = null;
        if ($hasTemplate) {
            $t = $this->owned($admin, $args);
            $templateId = (int) $t->id;
            $message = (string) $t->message;
        } else {
            $message = trim((string) $args['message']);
        }
        if (mb_strlen($message) > 1600) {
            throw new McpToolException('The message is too long for SMS (limit 1600 characters).');
        }

        $audience = $this->audiencePayload($admin, $args);
        $count = (int) ($this->campaignCall($admin, 'preview', $audience)['count'] ?? -1);
        if ($count !== (int) ($args['expected_count'] ?? -2)) {
            throw new McpToolException("The audience is {$count} leads now, not the ".($args['expected_count'] ?? '?').' you were shown. Run preview_setusms_campaign again and confirm the new number with the person.');
        }

        $r = $this->campaignCall($admin, 'start', $audience + ['name' => $name, 'message' => $message, 'template_id' => $templateId]);
        Log::info('Setu-SMS campaign started through MCP', ['admin_id' => $this->adminIdOf($admin), 'campaign' => $r['campaign']['id'] ?? null, 'audience' => $count]);

        return $r;
    }

    public function campaignCancel(User $admin, array $args): array
    {
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('confirm must be true to stop the campaign.');
        }

        return $this->campaignCall($admin, 'cancel', ['campaign_id' => (int) ($args['campaign_id'] ?? 0)]);
    }

    // ------------------------------------------------------------------ AI by SMS

    private function aiPayload(int $adminId): array
    {
        $s = SmsAiSettings::forAdmin($adminId);

        return ['draft_enabled' => (bool) $s->draft_enabled, 'auto_reply' => (bool) $s->auto_reply, 'auto_max_per_day' => (int) $s->auto_max_per_day,
            'auto_delay_seconds' => (int) $s->auto_delay_seconds, 'human_cooldown_minutes' => (int) $s->human_cooldown_minutes, 'instructions' => $s->instructions,
            'ai_configured_on_server' => \App\Services\AiReplyResolver::isConfigured(), 'setusms_templates_the_ai_may_use' => \App\SetuSms\SmsAutoReply::library($adminId)->count()];
    }

    public function aiGet(User $admin): array
    {
        return $this->aiPayload($this->adminIdOf($admin));
    }

    public function aiUpdate(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $set = [];
        foreach (['draft_enabled', 'auto_reply'] as $k) {
            if (array_key_exists($k, $args)) {
                $set[$k] = (bool) $args[$k];
            }
        }
        $ranges = ['auto_max_per_day' => [0, 10], 'auto_delay_seconds' => [10, 900], 'human_cooldown_minutes' => [0, 1440]];
        foreach ($ranges as $k => [$lo, $hi]) {
            if (array_key_exists($k, $args)) {
                $v = (int) $args[$k];
                if ($v < $lo || $v > $hi) {
                    throw new McpToolException("{$k} must be between {$lo} and {$hi}.");
                }
                $set[$k] = $v;
            }
        }
        if (array_key_exists('instructions', $args)) {
            $i = trim((string) ($args['instructions'] ?? ''));
            if (mb_strlen($i) > 2000) {
                throw new McpToolException('instructions may be at most 2000 characters.');
            }
            $set['instructions'] = $i === '' ? null : $i;
        }
        if (($set['auto_reply'] ?? false) && ! SmsAiSettings::forAdmin($adminId)->auto_reply && ($args['confirm'] ?? false) !== true) {
            throw new McpToolException('Turning auto_reply on lets the AI text customers by itself. Only after a person explicitly asked for it, call again with confirm: true.');
        }
        if ($set) {
            SmsAiSettings::updateOrCreate(['admin_id' => $adminId], $set);
        }

        return $this->aiPayload($adminId);
    }
}
