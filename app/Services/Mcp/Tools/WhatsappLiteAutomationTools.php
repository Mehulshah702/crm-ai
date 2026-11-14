<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Mcp\Tools\Concerns\FetchesRemoteFiles;
use App\WaLite\Automation\Broadcaster;
use App\WaLite\Automation\Engine;
use App\WaLite\Automation\Http\BotController;
use App\WaLite\Automation\Http\BroadcastController;
use App\WaLite\Automation\Http\TemplateController;
use App\WaLite\Automation\Models\Bot;
use App\WaLite\Automation\Models\BotRun;
use App\WaLite\Automation\Models\Broadcast;
use App\WaLite\Automation\Models\BroadcastRecipient;
use App\WaLite\Automation\Models\Template;
use App\WaLite\Automation\Outbox;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\CrmBridge;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * WhatsApp Lite automation (WhatsApp Lite → Templates, Salesbot, Broadcasts).
 *
 * Writes go through the same web controllers as the browser (run as the tenant
 * admin), so validation, the per-minute / per-day sending limits, opt-out
 * handling and permission checks are identical. Anything that messages many
 * people — a broadcast, a Salesbot started on several leads — first returns a
 * preview and needs confirm:true.
 */
class WhatsappLiteAutomationTools implements ToolModule
{
    use ActsAsAdmin, FetchesRemoteFiles;

    private const MAX_FILE_KB = 16384;

    /** walite_run_salesbot messages each lead straight away, so keep one call short. */
    private const RUN_LIMIT = 10;

    public function tools(): array
    {
        $int  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str  = fn (string $d) => ['type' => 'string', 'description' => $d];
        $bool = fn (string $d) => ['type' => 'boolean', 'description' => $d];
        $obj  = fn (array $props, array $required = []) => array_filter([
            'type'                 => 'object',
            'properties'           => $props ?: (object) [],
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);
        $ids  = fn (string $d) => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => $d];

        $templateId = $int('Template id, from walite_list_templates.');
        $botId      = $int('Salesbot id, from walite_list_salesbots.');
        $bcId       = $int('Broadcast id, from walite_list_broadcasts.');
        $category   = ['type' => 'string', 'enum' => array_keys(Template::CATEGORIES), 'description' => 'Template category. Default "other".'];
        $steps      = ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'Ordered steps (1–40). Each is {type, …}: message {text?, template_id?}; question {text?, template_id?, branches:[{keywords:"price, rate", to:"next|end|<step number>"}], else_to, timeout_minutes, timeout_to}; wait {minutes}; tag {tags:"Hot, Gujarat"}; stage {stage_id}; assign {user_id}; task {text, due_minutes}; note {text}; goto {to}; stop {}. Step numbers are 1-based. Texts may use placeholders (walite_salesbot_options).'];
        $trigger    = ['type' => 'string', 'enum' => array_keys(Bot::TRIGGERS), 'description' => 'first_message, keyword, any_message, stage or manual (see walite_salesbot_options).'];
        $trigCfg    = ['type' => 'object', 'description' => 'keyword trigger: {keywords:"price, rate", match:"contains|exact"}; any_message: {cooldown_hours}; stage trigger: {stage_ids:[…]}. cooldown_hours (1–720, default 24) applies to message triggers.'];
        $audience   = [
            'lead_ids'    => $ids('Explicit leads to message (list_leads / search_pipeline_leads). Takes priority over pipeline_id.'),
            'pipeline_id' => $int('Or: every lead of this pipeline (list_pipelines) matching filters.'),
            'filters'     => ['type' => 'object', 'description' => 'With pipeline_id: the pipeline search parameters, e.g. {"q":"seeds","stage":"12","state":"Gujarat","source":"…","city":"…"} (also country, taluka, district, zip, contacttype, x_<custom field>).'],
        ];

        return [
            // --- Templates
            'walite_list_templates' => [
                'description' => 'WhatsApp Lite message templates (WhatsApp Lite → Templates): reusable texts with placeholders and an optional attachment. Also returns the categories and placeholders.',
                'schema'      => $obj(['category' => $category]),
                'handler'     => fn (User $admin, array $args) => $this->listTemplates($admin, $args),
            ],
            'walite_get_template' => [
                'description' => 'One WhatsApp Lite template with its full text and attachment details.',
                'schema'      => $obj(['template_id' => $templateId], ['template_id']),
                'handler'     => fn (User $admin, array $args) => ['template' => $this->presentTemplate($this->template($admin, $args['template_id'] ?? 0))],
            ],
            'walite_create_template' => [
                'description' => 'Create a WhatsApp Lite template. Needs body, an attachment (file_url) or both. Placeholders like {first_name} {company_name} {my_name} are filled per lead when sent.',
                'schema'      => $obj([
                    'name'      => $str('Template name (max 120).'),
                    'category'  => $category,
                    'body'      => $str('Message text, up to 4096 characters. WhatsApp formatting (*bold*, _italic_) and placeholders allowed.'),
                    'file_url'  => $str('Optional public http(s) link to an image, video or document saved with the template.'),
                    'file_name' => $str('Optional file name shown to recipients.'),
                ], ['name']),
                'handler'     => fn (User $admin, array $args) => $this->saveTemplate($admin, $args, null),
            ],
            'walite_update_template' => [
                'description' => 'Edit a WhatsApp Lite template. Only the fields you send change; file_url replaces the attachment, remove_file:true drops it.',
                'schema'      => $obj([
                    'template_id' => $templateId,
                    'name'        => $str('New name.'),
                    'category'    => $category,
                    'body'        => $str('New text (empty string clears it, if the template keeps an attachment).'),
                    'file_url'    => $str('Public http(s) link to a new attachment.'),
                    'file_name'   => $str('File name for the new attachment.'),
                    'remove_file' => $bool('true to remove the current attachment.'),
                ], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->saveTemplate($admin, $args, $this->template($admin, $args['template_id'] ?? 0)),
            ],
            'walite_delete_template' => [
                'description' => 'Delete a WhatsApp Lite template and its attachment. Needs confirm:true (without it, shows what would be deleted).',
                'schema'      => $obj(['template_id' => $templateId, 'confirm' => $bool('true to delete.')], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteTemplate($admin, $args),
            ],
            'walite_render_template' => [
                'description' => 'A template\'s text with its placeholders filled for one lead (and the sending number for {my_name}/{my_phone}) — what the composer inserts. Send the result with walite_send_to_lead.',
                'schema'      => $obj([
                    'template_id' => $templateId,
                    'lead_id'     => $int('Lead whose details fill the placeholders (optional).'),
                    'account_id'  => $int('Sending number, for {my_name} / {my_phone} (walite_list_accounts, optional).'),
                ], ['template_id']),
                'handler'     => fn (User $admin, array $args) => $this->renderTemplate($admin, $args),
            ],
            'walite_ai_draft_template' => [
                'description' => 'Draft a short WhatsApp message with AI from a brief ("Write with AI" on Templates). Returns text only; nothing is saved. Works only when the server has an AI provider configured.',
                'schema'      => $obj([
                    'brief' => $str('What the message should say (max 600 characters).'),
                    'tone'  => $str('Optional tone, e.g. "friendly", "formal" (max 30).'),
                ], ['brief']),
                'handler'     => fn (User $admin, array $args) => $this->web($admin, fn () => app(TemplateController::class)->ai($this->request('POST', array_filter([
                    'brief' => $args['brief'] ?? null, 'tone' => $args['tone'] ?? null,
                ])))),
            ],

            // --- Salesbot
            'walite_salesbot_options' => [
                'description' => 'Everything needed to build a Salesbot: trigger types, step types, placeholders, and this account\'s numbers, templates, pipelines/stages and users (ids for account_ids, template_id, stage_id, user_id).',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->botOptions($admin),
            ],
            'walite_list_salesbots' => [
                'description' => 'WhatsApp Lite Salesbots with their trigger, on/off state, number of steps and how many runs are active right now.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->listBots($admin),
            ],
            'walite_get_salesbot' => [
                'description' => 'One Salesbot in full: trigger, trigger_config, numbers it listens on, and its steps.',
                'schema'      => $obj(['bot_id' => $botId], ['bot_id']),
                'handler'     => fn (User $admin, array $args) => ['salesbot' => $this->presentBot($this->bot($admin, $args['bot_id'] ?? 0), true)],
            ],
            'walite_create_salesbot' => [
                'description' => 'Create a Salesbot (it is created switched off unless is_active:true). Use walite_salesbot_options for ids and the step format.',
                'schema'      => $obj([
                    'name'                => $str('Bot name (max 120).'),
                    'trigger'             => $trigger,
                    'trigger_config'      => $trigCfg,
                    'account_ids'         => $ids('Numbers the bot works on (walite_list_accounts). Leave out for all numbers.'),
                    'steps'               => $steps,
                    'stop_on_human_reply' => $bool('Stop the bot when a person replies from the CRM or phone. Default true.'),
                    'is_active'           => $bool('Switch on straight away. Default false.'),
                ], ['name', 'trigger', 'steps']),
                'handler'     => fn (User $admin, array $args) => $this->saveBot($admin, $args, null),
            ],
            'walite_update_salesbot' => [
                'description' => 'Edit a Salesbot. Only the fields you send change (steps, when sent, replace the whole list).',
                'schema'      => $obj([
                    'bot_id'              => $botId,
                    'name'                => $str('New name.'),
                    'trigger'             => $trigger,
                    'trigger_config'      => $trigCfg,
                    'account_ids'         => $ids('Numbers the bot works on; empty array for all numbers.'),
                    'steps'               => $steps,
                    'stop_on_human_reply' => $bool('Stop when a person replies.'),
                    'is_active'           => $bool('On or off. Switching off stops its active runs.'),
                ], ['bot_id']),
                'handler'     => fn (User $admin, array $args) => $this->saveBot($admin, $args, $this->bot($admin, $args['bot_id'] ?? 0)),
            ],
            'walite_set_salesbot_active' => [
                'description' => 'Switch a Salesbot on or off. Switching it off stops every run that is still in progress.',
                'schema'      => $obj(['bot_id' => $botId, 'active' => $bool('true = on, false = off.')], ['bot_id', 'active']),
                'handler'     => fn (User $admin, array $args) => $this->setBotActive($admin, $args),
            ],
            'walite_delete_salesbot' => [
                'description' => 'Delete a Salesbot and stop its active runs. Needs confirm:true (without it, shows how many runs would be stopped).',
                'schema'      => $obj(['bot_id' => $botId, 'confirm' => $bool('true to delete.')], ['bot_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteBot($admin, $args),
            ],
            'walite_run_salesbot' => [
                'description' => 'Start a Salesbot for one or more leads now (as "Start Salesbot" on the lead panel). The bot must be switched on. Leads it is already running for are skipped. Starting it for more than one lead needs confirm:true; without it you get a preview.',
                'schema'      => $obj([
                    'bot_id'   => $botId,
                    'lead_ids' => $ids('Leads to start it for (max ' . self::RUN_LIMIT . ' per call).'),
                    'confirm'  => $bool('Required as true for more than one lead.'),
                ], ['bot_id', 'lead_ids']),
                'handler'     => fn (User $admin, array $args) => $this->runBot($admin, $args),
            ],
            'walite_list_salesbot_runs' => [
                'description' => 'Recent Salesbot runs (newest first) with lead, step, status, log and last error.',
                'schema'      => $obj([
                    'bot_id'  => $int('Only this bot\'s runs.'),
                    'lead_id' => $int('Only runs for this lead.'),
                    'active'  => $bool('true = only runs still in progress.'),
                    'limit'   => $int('Default 30, max 100.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->listRuns($admin, $args),
            ],
            'walite_stop_salesbot_run' => [
                'description' => 'Stop one Salesbot run that is still in progress (run_id from walite_list_salesbot_runs).',
                'schema'      => $obj(['run_id' => $int('From walite_list_salesbot_runs.')], ['run_id']),
                'handler'     => fn (User $admin, array $args) => $this->stopRun($admin, $args),
            ],

            // --- Broadcasts
            'walite_broadcast_audience' => [
                'description' => 'Preview a broadcast audience before creating it: how many leads match and how many distinct WhatsApp numbers they reach.',
                'schema'      => $obj($audience),
                'handler'     => fn (User $admin, array $args) => $this->audience($admin, $args),
            ],
            'walite_create_broadcast' => [
                'description' => 'Send one message to many leads from one WhatsApp Lite number, slowly (max ' . Broadcast::MAX_PER_MINUTE . '/minute, ' . Broadcast::MAX_PER_DAY . '/day; leads tagged as opted out are skipped). Without confirm:true this only previews the audience. confirm:true also confirms these people agreed to hear from you on WhatsApp.',
                'schema'      => $obj([
                    'name'         => $str('Broadcast name (max 120).'),
                    'account_id'   => $int('Number to send from (walite_list_accounts).'),
                    'template_id'  => $int('Template to send (walite_list_templates); placeholders are filled per lead.'),
                    'body'         => $str('Message text (instead of, or on top of, the template), up to 4096 characters.'),
                    'file_url'     => $str('Optional public http(s) link to an attachment.'),
                    'file_name'    => $str('Optional file name for the attachment.'),
                    'per_minute'   => $int('Messages per minute, 1–' . Broadcast::MAX_PER_MINUTE . '. Default 4.'),
                    'daily_cap'    => $int('Max messages per day, 1–' . Broadcast::MAX_PER_DAY . '. Default 150.'),
                    'scheduled_at' => $str('Optional future start time (e.g. 2026-11-10 10:00). Leave out to start now.'),
                    'confirm'      => $bool('true to create and start/schedule it; leave out to preview.'),
                ] + $audience, ['name', 'account_id']),
                'handler'     => fn (User $admin, array $args) => $this->createBroadcast($admin, $args),
            ],
            'walite_list_broadcasts' => [
                'description' => 'WhatsApp Lite broadcasts, newest first, with status and sent / failed / replied counts.',
                'schema'      => $obj(['status' => ['type' => 'string', 'enum' => array_keys(Broadcast::STATUS), 'description' => 'Only this status.']]),
                'handler'     => fn (User $admin, array $args) => $this->listBroadcasts($admin, $args),
            ],
            'walite_get_broadcast' => [
                'description' => 'One broadcast with its message, settings, progress and a page of recipients (lead, phone, status, error, sent/replied time).',
                'schema'      => $obj([
                    'broadcast_id'     => $bcId,
                    'recipient_status' => $str('Only recipients with this status (e.g. pending, sent, failed, skipped).'),
                    'page'             => $int('Recipients page (100 per page). Default 1.'),
                ], ['broadcast_id']),
                'handler'     => fn (User $admin, array $args) => $this->getBroadcast($admin, $args),
            ],
            'walite_broadcast_status' => [
                'description' => 'Live progress of a broadcast: status, total, sent, failed, replied, last error and percent done.',
                'schema'      => $obj(['broadcast_id' => $bcId], ['broadcast_id']),
                'handler'     => fn (User $admin, array $args) => ['broadcast_id' => (int) ($args['broadcast_id'] ?? 0)] + $this->web($admin, fn () => app(BroadcastController::class)->status($this->broadcast($admin, $args['broadcast_id'] ?? 0))),
            ],
            'walite_broadcast_action' => [
                'description' => 'Pause, resume or cancel a broadcast. cancel cannot be undone and needs confirm:true.',
                'schema'      => $obj([
                    'broadcast_id' => $bcId,
                    'action'       => ['type' => 'string', 'enum' => ['pause', 'resume', 'cancel']],
                    'confirm'      => $bool('Required as true for cancel.'),
                ], ['broadcast_id', 'action']),
                'handler'     => fn (User $admin, array $args) => $this->broadcastAction($admin, $args),
            ],
        ];
    }

    /* ---------------- Templates ---------------- */

    private function template(User $admin, mixed $id): Template
    {
        return Template::where('admin_id', $this->adminIdOf($admin))->find((int) $id)
            ?? throw new McpToolException("template_id {$id} was not found. Use walite_list_templates.");
    }

    private function presentTemplate(Template $t, bool $full = true): array
    {
        return [
            'id'         => $t->id,
            'name'       => $t->name,
            'category'   => $t->category,
            'body'       => $full ? $t->body : mb_substr((string) $t->body, 0, 200),
            'attachment' => $t->media_path ? ['name' => $t->media_name, 'mime' => $t->media_mime] : null,
            'used_count' => (int) $t->used_count,
            'updated_at' => optional($t->updated_at)->toIso8601String(),
        ];
    }

    private function listTemplates(User $admin, array $args): array
    {
        $q = Template::where('admin_id', $this->adminIdOf($admin));
        if (!empty($args['category'])) {
            $q->where('category', $args['category']);
        }

        return [
            'templates'    => $q->orderBy('category')->orderBy('name')->get()->map(fn ($t) => $this->presentTemplate($t, false))->values()->all(),
            'categories'   => Template::CATEGORIES,
            'placeholders' => collect(Outbox::PLACEHOLDERS)->mapWithKeys(fn ($label, $k) => ['{' . $k . '}' => $label])->all(),
        ];
    }

    private function saveTemplate(User $admin, array $args, ?Template $current): array
    {
        $data = [
            'name'     => array_key_exists('name', $args) ? $args['name'] : $current?->name,
            'category' => array_key_exists('category', $args) ? $args['category'] : ($current?->category ?? 'other'),
            'body'     => array_key_exists('body', $args) ? $args['body'] : $current?->body,
        ];
        if (!empty($args['remove_file'])) {
            $data['remove_file'] = 1;
        }
        $fileUrl = trim((string) ($args['file_url'] ?? ''));
        $file    = $fileUrl !== '' ? $this->fetchAsUpload($fileUrl, 'file_url', self::MAX_FILE_KB, $args['file_name'] ?? null) : null;

        try {
            $res = $this->web($admin, function () use ($data, $file, $current) {
                $request = $this->request('POST', $data, $file ? ['file' => $file] : []);
                $c       = app(TemplateController::class);

                return $current ? $c->update($request, $current) : $c->store($request);
            });
        } finally {
            if ($file) {
                $this->discardUploads($file);
            }
        }

        $saved = Template::find($res['template']['id'] ?? 0);

        return [($current ? 'updated' : 'created') => true, 'template' => $saved ? $this->presentTemplate($saved) : $res['template']];
    }

    private function deleteTemplate(User $admin, array $args): array
    {
        $t = $this->template($admin, $args['template_id'] ?? 0);
        if (($args['confirm'] ?? false) !== true) {
            return ['deleted' => false, 'template' => $this->presentTemplate($t, false),
                'message' => 'Nothing was changed. Call walite_delete_template again with confirm: true to delete it.'];
        }
        $this->web($admin, fn () => app(TemplateController::class)->destroy($t));

        return ['deleted' => true, 'template_id' => $t->id];
    }

    private function renderTemplate(User $admin, array $args): array
    {
        $t = $this->template($admin, $args['template_id'] ?? 0);
        if (!empty($args['lead_id']) && !CrmBridge::lead((int) $args['lead_id'], $this->adminIdOf($admin))) {
            throw new McpToolException("lead_id {$args['lead_id']} was not found for this tenant.");
        }
        $params = array_filter(['lead_id' => $args['lead_id'] ?? null, 'account_id' => $args['account_id'] ?? null]);

        return $this->web($admin, fn () => app(TemplateController::class)->render($this->request('GET', $params), $t));
    }

    /* ---------------- Salesbot ---------------- */

    private function bot(User $admin, mixed $id): Bot
    {
        return Bot::where('admin_id', $this->adminIdOf($admin))->find((int) $id)
            ?? throw new McpToolException("bot_id {$id} was not found. Use walite_list_salesbots.");
    }

    private function presentBot(Bot $b, bool $full = false, ?int $active = null): array
    {
        $out = [
            'id'                  => $b->id,
            'name'                => $b->name,
            'is_active'           => (bool) $b->is_active,
            'trigger'             => $b->trigger,
            'trigger_label'       => Bot::TRIGGERS[$b->trigger] ?? $b->trigger,
            'trigger_config'      => $b->trigger_config,
            'account_ids'         => $b->account_ids ?: [],
            'stop_on_human_reply' => (bool) $b->stop_on_human_reply,
            'steps_count'         => count((array) $b->steps),
            'runs_count'          => (int) $b->runs_count,
            'active_runs'         => $active ?? BotRun::where('bot_id', $b->id)->whereIn('status', BotRun::ACTIVE)->count(),
        ];
        if ($full) {
            $out['steps'] = array_values((array) $b->steps);
        }

        return $out;
    }

    private function botOptions(User $admin): array
    {
        $adminId = $this->adminIdOf($admin);
        $stages  = [];
        foreach (CrmBridge::stagesByPipeline($adminId) as $pipelineId => $rows) {
            foreach ($rows as $id => $name) {
                $stages[] = ['id' => $id, 'name' => $name, 'pipeline_id' => $pipelineId];
            }
        }

        return [
            'triggers'     => Bot::TRIGGERS,
            'step_types'   => Engine::STEP_TYPES,
            'placeholders' => collect(Outbox::PLACEHOLDERS)->mapWithKeys(fn ($label, $k) => ['{' . $k . '}' => $label])->all(),
            'accounts'     => WaLiteAccount::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name', 'phone', 'status'])->toArray(),
            'templates'    => Template::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name'])->toArray(),
            'pipelines'    => collect(CrmBridge::pipelines($adminId))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all(),
            'stages'       => $stages,
            'users'        => collect(CrmBridge::users($adminId))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all(),
        ];
    }

    private function listBots(User $admin): array
    {
        $adminId = $this->adminIdOf($admin);
        $active  = BotRun::where('admin_id', $adminId)->whereIn('status', BotRun::ACTIVE)
            ->selectRaw('bot_id, COUNT(*) n')->groupBy('bot_id')->pluck('n', 'bot_id');

        return ['salesbots' => Bot::where('admin_id', $adminId)->orderByDesc('is_active')->orderBy('name')->get()
            ->map(fn (Bot $b) => $this->presentBot($b, false, (int) ($active[$b->id] ?? 0)))->values()->all()];
    }

    private function saveBot(User $admin, array $args, ?Bot $current): array
    {
        // The controller drops unknown number ids, and an empty list means "every number":
        // one wrong id must not turn the bot on for all numbers.
        if (array_key_exists('account_ids', $args) && $args['account_ids'] !== null) {
            $wanted  = array_values(array_unique(array_map('intval', (array) $args['account_ids'])));
            $unknown = array_values(array_diff($wanted, WaLiteAccount::where('admin_id', $this->adminIdOf($admin))->pluck('id')->map(fn ($id) => (int) $id)->all()));
            if ($unknown) {
                throw new McpToolException('account_ids ' . implode(', ', $unknown) . ' are not WhatsApp Lite numbers of this account (walite_list_accounts). Pass [] to listen on every number.');
            }
        }
        $data = [];
        foreach (['name', 'trigger', 'trigger_config', 'account_ids', 'steps', 'stop_on_human_reply', 'is_active'] as $k) {
            $data[$k] = array_key_exists($k, $args) ? $args[$k] : $current?->{$k};
        }
        foreach (['stop_on_human_reply', 'is_active'] as $k) {
            if ($data[$k] !== null) {
                $data[$k] = $data[$k] ? 1 : 0;
            }
        }
        $data      = array_filter($data, fn ($v) => $v !== null);
        $wasActive = (bool) $current?->is_active;

        // Same permission checks and validation as BotController@store/update.
        // Its $request->validate() keeps only each step's validated "type", so
        // the step bodies are then cleaned with the controller's own rules.
        $bot = $this->web($admin, function () use ($data, $current) {
            abort_unless(\App\WaLite\Services\Access::canSalesbot(), 403);
            $d          = $this->invoke(app(BotController::class), 'validated', $this->request('POST', $data));
            $d['steps'] = $this->cleanSteps((array) $data['steps']);
            if ($current) {
                $current->update($d);

                return $current;
            }

            return Bot::create($d + ['admin_id' => \App\WaLite\Services\Access::adminId(), 'created_by' => auth()->id()]);
        });
        $bot = $bot->fresh();

        // Switching a bot off by edit stops its runs, as the toggle does.
        if ($wasActive && !$bot->is_active) {
            BotRun::where('bot_id', $bot->id)->whereIn('status', BotRun::ACTIVE)->update(['status' => 'stopped', 'resume_at' => null]);
        }

        return [($current ? 'updated' : 'created') => true, 'salesbot' => $this->presentBot($bot, true)];
    }

    /** BotController::validated()'s step clean-up, applied to the steps as sent. */
    private function cleanSteps(array $steps): array
    {
        $keys = ['type', 'text', 'template_id', 'branches', 'else_to', 'timeout_minutes', 'timeout_to', 'minutes', 'tags', 'stage_id', 'user_id', 'due_minutes', 'to'];

        return array_map(function ($s) use ($keys) {
            $s = array_intersect_key((array) $s, array_flip($keys));
            if (isset($s['text'])) {
                $s['text'] = mb_substr((string) $s['text'], 0, 4096);
            }
            if (isset($s['branches'])) {
                $s['branches'] = array_slice(array_values(array_map(fn ($b) => ['keywords' => mb_substr((string) ($b['keywords'] ?? ''), 0, 300), 'to' => (string) ($b['to'] ?? 'next')], (array) $s['branches'])), 0, 10);
            }

            return $s;
        }, array_values($steps));
    }

    private function setBotActive(User $admin, array $args): array
    {
        $bot  = $this->bot($admin, $args['bot_id'] ?? 0);
        $want = (bool) ($args['active'] ?? false);
        if ((bool) $bot->is_active !== $want) {
            $this->web($admin, fn () => app(BotController::class)->toggle($bot));
        }

        return ['bot_id' => $bot->id, 'is_active' => (bool) $bot->fresh()->is_active];
    }

    private function deleteBot(User $admin, array $args): array
    {
        $bot    = $this->bot($admin, $args['bot_id'] ?? 0);
        $active = BotRun::where('bot_id', $bot->id)->whereIn('status', BotRun::ACTIVE)->count();
        if (($args['confirm'] ?? false) !== true) {
            return ['deleted' => false, 'salesbot' => $this->presentBot($bot, false, $active),
                'message' => "Nothing was changed. Call walite_delete_salesbot again with confirm: true to delete it and stop its {$active} active run(s)."];
        }
        $this->web($admin, fn () => app(BotController::class)->destroy($bot));

        return ['deleted' => true, 'bot_id' => $bot->id, 'runs_stopped' => $active];
    }

    private function runBot(User $admin, array $args): array
    {
        $bot     = $this->bot($admin, $args['bot_id'] ?? 0);
        $leadIds = array_values(array_unique(array_filter(array_map('intval', (array) ($args['lead_ids'] ?? [])))));
        if (!$leadIds) {
            throw new McpToolException('Pass at least one lead id in lead_ids.');
        }
        if (count($leadIds) > self::RUN_LIMIT) {
            throw new McpToolException('At most ' . self::RUN_LIMIT . ' leads per call (each one is messaged straight away).');
        }
        if (!$bot->is_active) {
            throw new McpToolException('Switch the bot on first (walite_set_salesbot_active).');
        }
        $adminId = $this->adminIdOf($admin);
        // A retry must not message the same lead twice: skip leads this bot is already talking to.
        $running = BotRun::where('bot_id', $bot->id)->whereIn('status', BotRun::ACTIVE)->whereIn('lead_id', $leadIds)->pluck('lead_id')->map(fn ($id) => (int) $id)->all();
        $leadIds = array_values(array_diff($leadIds, $running));
        if (!$leadIds) {
            return ['started' => false, 'bot_id' => $bot->id, 'already_running' => $running, 'message' => 'This bot is already running for every one of these leads.'];
        }
        if (count($leadIds) > 1 && ($args['confirm'] ?? false) !== true) {
            $found = array_values(array_filter($leadIds, fn ($id) => (bool) CrmBridge::lead($id, $adminId)));

            return ['started' => false, 'salesbot' => $this->presentBot($bot), 'leads_found' => count($found),
                'leads_not_found' => array_values(array_diff($leadIds, $found)),
                'message' => 'Nothing was sent. Call walite_run_salesbot again with confirm: true to start this bot for these leads (it messages each of them).'];
        }

        $results = [];
        foreach ($leadIds as $leadId) {
            try {
                $r = $this->web($admin, fn () => app(BotController::class)->run($this->request('POST', ['lead_id' => $leadId]), $bot), "lead_id {$leadId} was not found for this tenant.");
                $results[] = ['lead_id' => $leadId, 'ok' => !in_array($r['status'] ?? '', ['failed', 'error'], true)] + $r;
            } catch (McpToolException $e) {
                $results[] = ['lead_id' => $leadId, 'ok' => false, 'error' => $e->getMessage()];
            }
        }

        return ['bot_id' => $bot->id, 'results' => $results] + ($running ? ['already_running' => $running] : []);
    }

    private function listRuns(User $admin, array $args): array
    {
        $q = BotRun::with('bot')->where('admin_id', $this->adminIdOf($admin));
        if (!empty($args['bot_id'])) {
            $q->where('bot_id', (int) $args['bot_id']);
        }
        if (!empty($args['lead_id'])) {
            $q->where('lead_id', (int) $args['lead_id']);
        }
        if (!empty($args['active'])) {
            $q->whereIn('status', BotRun::ACTIVE);
        }
        $runs   = $q->latest('id')->limit(max(1, min(100, (int) ($args['limit'] ?? 30))))->get();
        $titles = DB::table('leads')->whereIn('id', $runs->pluck('lead_id')->filter())->pluck('title', 'id');

        return ['runs' => $runs->map(fn (BotRun $r) => [
            'id'         => $r->id,
            'bot_id'     => $r->bot_id,
            'bot'        => optional($r->bot)->name,
            'lead_id'    => $r->lead_id,
            'lead'       => $r->lead_id ? ($titles[$r->lead_id] ?? null) : null,
            'phone'      => $r->phone,
            'account_id' => $r->account_id,
            'step'       => (int) $r->step + 1,   // 1-based, like the step numbers in the bot's steps
            'status'     => $r->status,
            'resume_at'  => optional($r->resume_at)->toIso8601String(),
            'last_error' => $r->last_error,
            'log'        => $r->log ?: [],
            'started_at' => optional($r->created_at)->toIso8601String(),
        ])->values()->all()];
    }

    private function stopRun(User $admin, array $args): array
    {
        $run = BotRun::where('admin_id', $this->adminIdOf($admin))->find((int) ($args['run_id'] ?? 0))
            ?? throw new McpToolException('run_id ' . ($args['run_id'] ?? '') . ' was not found. Use walite_list_salesbot_runs.');
        $wasActive = in_array($run->status, BotRun::ACTIVE, true);
        $this->web($admin, fn () => app(BotController::class)->stopRun($run));

        return ['run_id' => $run->id, 'stopped' => $wasActive, 'status' => $run->fresh()->status,
            'message' => $wasActive ? 'Run stopped.' : 'The run had already finished; nothing changed.'];
    }

    /* ---------------- Broadcasts ---------------- */

    private function broadcast(User $admin, mixed $id): Broadcast
    {
        return Broadcast::with('account')->where('admin_id', $this->adminIdOf($admin))->find((int) $id)
            ?? throw new McpToolException("broadcast_id {$id} was not found. Use walite_list_broadcasts.");
    }

    private function presentBroadcast(Broadcast $b, bool $full = false): array
    {
        $out = [
            'id'           => $b->id,
            'name'         => $b->name,
            'status'       => $b->status,
            'account_id'   => $b->account_id,
            'account'      => $b->account ? $b->account->displayName() : null,
            'total'        => (int) $b->total,
            'sent'         => (int) $b->sent,
            'failed'       => (int) $b->failed,
            'replied'      => (int) $b->replied,
            'progress'     => $b->progress(),
            'scheduled_at' => optional($b->scheduled_at)->toIso8601String(),
            'started_at'   => optional($b->started_at)->toIso8601String(),
            'finished_at'  => optional($b->finished_at)->toIso8601String(),
            'last_error'   => $b->last_error,
        ];
        if ($full) {
            $out += [
                'template_id' => $b->template_id,
                'body'        => $b->body,
                'attachment'  => $b->media_path ? ['name' => $b->media_name, 'mime' => $b->media_mime] : null,
                'pipeline_id' => $b->pipeline_id,
                'filters'     => $b->filters,
                'per_minute'  => (int) $b->per_minute,
                'daily_cap'   => (int) $b->daily_cap,
            ];
        }

        return $out;
    }

    private function audienceParams(array $args): array
    {
        return array_filter([
            'lead_ids'    => array_values(array_filter(array_map('intval', (array) ($args['lead_ids'] ?? [])))),
            'pipeline_id' => $args['pipeline_id'] ?? null,
            'filters'     => is_array($args['filters'] ?? null) ? $args['filters'] : null,
        ], fn ($v) => $v !== null && $v !== []);
    }

    private function audience(User $admin, array $args): array
    {
        $params = $this->audienceParams($args);
        if (empty($params['lead_ids']) && empty($params['pipeline_id'])) {
            throw new McpToolException('Pass lead_ids, or pipeline_id (with optional filters).');
        }
        if (!empty($params['pipeline_id'])) {
            $this->ownedPipeline($this->adminIdOf($admin), $params['pipeline_id']);
            // A stage outside the pipeline would silently widen the audience to the whole pipeline.
            $stage = $params['filters']['stage'] ?? null;
            if ($stage && !DB::table('pipleline_stages')->where('id', (int) $stage)->where('pipeline_id', (int) $params['pipeline_id'])->exists()) {
                throw new McpToolException("filters.stage {$stage} is not a stage of pipeline {$params['pipeline_id']}. Use list_pipelines.");
            }
        }

        return $this->web($admin, fn () => app(BroadcastController::class)->audience($this->request('POST', $params)));
    }

    private function createBroadcast(User $admin, array $args): array
    {
        $account = WaLiteAccount::where('admin_id', $this->adminIdOf($admin))->find((int) ($args['account_id'] ?? 0))
            ?? throw new McpToolException('account_id ' . ($args['account_id'] ?? '') . ' is not a WhatsApp Lite number of this account. Use walite_list_accounts.');
        if (!empty($args['template_id'])) {
            $this->template($admin, $args['template_id']);
        }
        $audience = $this->audience($admin, $args);
        $later    = !empty($args['scheduled_at']);

        if (($args['confirm'] ?? false) !== true) {
            return [
                'created'  => false,
                'audience' => $audience,
                'from'     => ['account_id' => $account->id, 'name' => $account->name, 'connected' => $account->isConnected()],
                'when'     => $later ? $args['scheduled_at'] : 'now',
                'message'  => 'Nothing was sent. Call walite_create_broadcast again with confirm: true to create it (this also confirms the recipients agreed to hear from you on WhatsApp).',
            ];
        }

        $data = array_filter([
            'name'         => $args['name'] ?? null,
            'account_id'   => $account->id,
            'template_id'  => $args['template_id'] ?? null,
            'body'         => $args['body'] ?? null,
            'per_minute'   => (int) ($args['per_minute'] ?? 4),
            'daily_cap'    => (int) ($args['daily_cap'] ?? 150),
            'when'         => $later ? 'later' : 'now',
            'scheduled_at' => $later ? $args['scheduled_at'] : null,
            'confirm'      => 1,
        ] + $this->audienceParams($args), fn ($v) => $v !== null && $v !== '');

        $fileUrl = trim((string) ($args['file_url'] ?? ''));
        $file    = $fileUrl !== '' ? $this->fetchAsUpload($fileUrl, 'file_url', self::MAX_FILE_KB, $args['file_name'] ?? null) : null;
        try {
            $before = (int) Broadcast::where('admin_id', $this->adminIdOf($admin))->max('id');
            $res    = $this->web($admin, fn () => app(BroadcastController::class)->store($this->request('POST', $data, $file ? ['file' => $file] : [])));
        } finally {
            if ($file) {
                $this->discardUploads($file);
            }
        }
        $b = Broadcast::with('account')->where('admin_id', $this->adminIdOf($admin))->where('id', '>', $before)->latest('id')->first();

        return ['created' => true, 'stats' => $res['stats'] ?? null, 'broadcast' => $b ? $this->presentBroadcast($b, true) : null];
    }

    private function listBroadcasts(User $admin, array $args): array
    {
        $q = Broadcast::with('account')->where('admin_id', $this->adminIdOf($admin));
        if (!empty($args['status'])) {
            $q->where('status', $args['status']);
        }

        return ['broadcasts' => $q->latest('id')->limit(100)->get()->map(fn ($b) => $this->presentBroadcast($b))->values()->all()];
    }

    private function getBroadcast(User $admin, array $args): array
    {
        $b    = $this->broadcast($admin, $args['broadcast_id'] ?? 0);
        $page = max(1, (int) ($args['page'] ?? 1));
        $q    = BroadcastRecipient::where('broadcast_id', $b->id);
        if (!empty($args['recipient_status'])) {
            $q->where('status', (string) $args['recipient_status']);
        }
        $total  = (clone $q)->count();
        $rows   = $q->orderBy('id')->forPage($page, 100)->get();
        $titles = DB::table('leads')->whereIn('id', $rows->pluck('lead_id')->filter())->pluck('title', 'id');

        return [
            'broadcast'  => $this->presentBroadcast($b, true),
            'recipients' => $rows->map(fn ($r) => [
                'id'         => $r->id,
                'lead_id'    => $r->lead_id,
                'lead'       => $r->lead_id ? ($titles[$r->lead_id] ?? null) : null,
                'name'       => $r->name,
                'phone'      => $r->phone,
                'status'     => $r->status,
                'error'      => $r->error,
                'sent_at'    => optional($r->sent_at)->toIso8601String(),
                'replied_at' => optional($r->replied_at)->toIso8601String(),
            ])->values()->all(),
            'page'           => $page,
            'recipients_total' => $total,
            'has_more'       => $page * 100 < $total,
            'opt_out_tag'    => Broadcaster::optOutTag(),
        ];
    }

    private function broadcastAction(User $admin, array $args): array
    {
        $b      = $this->broadcast($admin, $args['broadcast_id'] ?? 0);
        $action = (string) ($args['action'] ?? '');
        if ($action === 'cancel' && ($args['confirm'] ?? false) !== true) {
            return ['changed' => false, 'broadcast' => $this->presentBroadcast($b),
                'message' => 'Nothing was changed. Call walite_broadcast_action again with confirm: true to cancel this broadcast (cannot be undone).'];
        }
        $before = $b->status;
        $res    = $this->web($admin, fn () => app(BroadcastController::class)->action($this->request('POST', ['action' => $action]), $b));
        $after  = $res['status'] ?? $b->fresh()->status;

        return ['broadcast_id' => $b->id, 'changed' => $before !== $after, 'status_before' => $before, 'status' => $after]
            + ($before === $after ? ['message' => "A {$before} broadcast cannot be " . ['pause' => 'paused', 'resume' => 'resumed', 'cancel' => 'cancelled'][$action] . '; nothing changed.'] : []);
    }

    /* ---------------- Shared ---------------- */

    /** @param array<string, UploadedFile> $files */
    private function request(string $method, array $data, array $files = []): Request
    {
        $request = Request::create('/', $method, $data, [], $files);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => auth()->user());

        return $request;
    }

    /**
     * Run web-controller code as the tenant admin and turn its answer into a
     * tool result: JSON bodies are returned, error statuses and aborts become
     * a readable tool error.
     */
    private function web(User $admin, \Closure $call, ?string $notFound = null): mixed
    {
        try {
            $result = $this->actingAs($admin, $call);
        } catch (HttpResponseException $e) {
            $result = $e->getResponse();
        } catch (ModelNotFoundException $e) {
            throw new McpToolException($notFound ?? 'That record was not found for this tenant.');
        } catch (HttpException $e) {
            $code = $e->getStatusCode();
            $msg  = $e->getMessage();
            if ($code === 403) {
                throw new McpToolException($msg && $msg !== 'Forbidden' ? $msg : 'The tenant admin account does not have permission to do this.');
            }
            if ($code === 404 && ($notFound || $msg === '' || $msg === 'Not Found')) {
                throw new McpToolException($notFound ?? 'That record was not found for this tenant.');
            }
            throw new McpToolException($msg ?: "Request failed with HTTP {$code}.");
        }

        if ($result instanceof JsonResponse) {
            $data = $result->getData(true);
            if ($result->getStatusCode() >= 400) {
                throw new McpToolException((string) ($data['error'] ?? $data['message'] ?? "Request failed with HTTP {$result->getStatusCode()}."));
            }

            return is_array($data) ? $data : ['result' => $data];
        }

        return $result;
    }
}
