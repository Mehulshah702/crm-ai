<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\LeadSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * WhatsApp Lite leads: where leads made from new chats go (company default
 * pipeline / stage, on-off switches), the leads that came in that way, moving
 * them to another pipeline or stage, and turning one chat into a lead by hand.
 *
 * The company default is the "Leads from new chats" card on WhatsApp Lite →
 * Linked numbers; a number's own pipeline (walite_update_account) wins over it.
 */
class WhatsappLiteLeadTools implements ToolModule
{
    use ActsAsAdmin;

    private const MOVE_LIMIT = 500;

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

        $filters = [
            'account_id'           => $int('Only leads that came in on this WhatsApp Lite number (walite_list_accounts).'),
            'pipeline_id'          => $int('Only leads now in this pipeline.'),
            'stage_id'             => $int('Only leads now in this stage.'),
            'still_in_entry_stage' => $bool('true: only leads still in the stage they were created in (nobody has moved them yet).'),
            'since'                => $str('Created on or after this date/time (e.g. 2026-11-01 or 2026-11-01 09:00).'),
            'until'                => $str('Created on or before this date/time.'),
        ];

        return [
            'walite_get_lead_settings' => [
                'description' => 'Where leads made from new WhatsApp Lite chats go: the on/off switches, the company default pipeline/stage, who gets them when a number has no employee, and the resolved pipeline › stage for each number (a number\'s own pipeline wins over the company default; with neither, the employee\'s pipeline, else the master pipeline). Also lists the pipelines with stages and the users to choose from.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->getSettings($admin),
            ],
            'walite_update_lead_settings' => [
                'description' => 'Change where leads from new WhatsApp Lite chats go and when they are made (Linked numbers → Leads from new chats). Only the fields you send change. To route one number differently, set its own pipeline with walite_update_account. Existing leads are not moved; use walite_move_whatsapp_leads for that.',
                'schema'      => $obj([
                    'enabled'     => $bool('Create a lead when a new number messages one of our numbers.'),
                    'outgoing'    => $bool('Also create one when one of our numbers messages a new number first (from the phone or the CRM).'),
                    'pipeline_id' => $int('Company default pipeline (list_pipelines). 0 = automatic (employee\'s pipeline, else the master pipeline).'),
                    'stage_id'    => $int('Stage of that pipeline for new leads. 0 = its first stage.'),
                    'assign_to'   => $int('User responsible for new leads from numbers that have no employee. 0 = nobody (admins see them).'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->updateSettings($admin, $args),
            ],
            'walite_list_whatsapp_leads' => [
                'description' => 'Leads that were created from new WhatsApp Lite chats (newest first), with the number they came in on, where they started and where they are now. Filter by number, current pipeline/stage, date, or only those nobody has moved yet.',
                'schema'      => $obj($filters + [
                    'search' => $str('Matches the lead title.'),
                    'limit'  => $int('Default 50, max 200.'),
                    'page'   => $int('1-based page. Default 1.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->listLeads($admin, $args),
            ],
            'walite_move_whatsapp_leads' => [
                'description' => 'Move leads that came in from WhatsApp Lite chats to another pipeline and stage (and optionally another user), e.g. after changing the default with walite_update_lead_settings. Pick them by lead_ids or with the same filters as walite_list_whatsapp_leads. Without confirm:true only previews which leads would move. Runs the same stage-change automation as the bulk "Change Pipeline" in the pipeline list. At most ' . self::MOVE_LIMIT . ' leads per call.',
                'schema'      => $obj($filters + [
                    'lead_ids'       => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Specific WhatsApp leads to move (from walite_list_whatsapp_leads). Leave out to use the filters.'],
                    'to_pipeline_id' => $int('Target pipeline (list_pipelines).'),
                    'to_stage_id'    => $int('Target stage; must be in to_pipeline_id. Default: its first stage.'),
                    'assigned_to'    => $int('Optional new responsible user. Leave out to keep each lead\'s user.'),
                    'keep_highlight' => $bool('Default true: the moved leads still count as new WhatsApp leads in their new stage (board colour).'),
                    'confirm'        => $bool('true to move; leave out to preview.'),
                ], ['to_pipeline_id']),
                'handler'     => fn (User $admin, array $args) => $this->moveLeads($admin, $args),
            ],
            'walite_create_lead_from_chat' => [
                'description' => 'Turn a WhatsApp Lite chat that has no lead into a lead (contact + phone + lead, or a lead on the contact that already has this number), and link the chat to it. Goes where new-chat leads go unless you pass pipeline_id / stage_id. If the number already has a lead the chat is linked to that one instead, unless always_new:true.',
                'schema'      => $obj([
                    'chat_id'     => $int('From walite_list_chats.'),
                    'pipeline_id' => $int('Optional pipeline (list_pipelines).'),
                    'stage_id'    => $int('Optional stage of that pipeline. Default: its first stage.'),
                    'assigned_to' => $int('Optional responsible user. Default: the number\'s employee.'),
                    'title'       => $str('Optional lead title. Default: "<contact name> Lead".'),
                    'name'        => $str('Optional contact name for a new contact. Default: the WhatsApp name, else the number.'),
                    'always_new'  => $bool('true creates a new lead even when the number already has one.'),
                ], ['chat_id']),
                'handler'     => fn (User $admin, array $args) => $this->leadFromChat($admin, $args),
            ],
        ];
    }

    /* ---------------- Settings ---------------- */

    private function getSettings(User $admin): array
    {
        $adminId = $this->adminIdOf($admin);
        $s = LeadSettings::get($adminId);
        $stages = CrmBridge::stagesByPipeline($adminId);

        return [
            'settings' => $this->presentSettings($adminId, $s),
            'numbers'  => $this->routes($adminId, $s),
            'options'  => [
                'pipelines' => collect(CrmBridge::pipelines($adminId))->map(fn ($name, $id) => [
                    'id' => $id, 'name' => $name,
                    'stages' => collect($stages[$id] ?? [])->map(fn ($n, $sid) => ['id' => $sid, 'name' => $n])->values()->all(),
                ])->values()->all(),
                'users' => collect(CrmBridge::users($adminId))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all(),
            ],
        ];
    }

    private function updateSettings(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $current = LeadSettings::get($adminId);
        $changes = [];
        foreach (['enabled', 'outgoing'] as $flag) {
            if (array_key_exists($flag, $args)) {
                $changes[$flag] = (bool) $args[$flag];
            }
        }
        $pipelineId = array_key_exists('pipeline_id', $args) ? (int) $args['pipeline_id'] : $current['pipeline_id'];
        if (array_key_exists('pipeline_id', $args)) {
            if ($pipelineId) {
                $this->ownedPipeline($adminId, $pipelineId);
            }
            $changes['pipeline_id'] = $pipelineId ?: null;
            if (! array_key_exists('stage_id', $args)) {
                // a stage of the old pipeline means nothing in the new one
                $changes['stage_id'] = CrmBridge::stageInPipeline($current['stage_id'], $pipelineId);
            }
        }
        if (array_key_exists('stage_id', $args)) {
            $stageId = (int) $args['stage_id'];
            if ($stageId) {
                if (! $pipelineId) {
                    throw new McpToolException('Choose pipeline_id first: a stage only applies to a default pipeline.');
                }
                if (! CrmBridge::stageInPipeline($stageId, $pipelineId)) {
                    throw new McpToolException("stage_id {$stageId} is not a stage of pipeline {$pipelineId}. Use walite_get_lead_settings for the stages.");
                }
            }
            $changes['stage_id'] = $stageId ?: null;
        }
        if (array_key_exists('assign_to', $args)) {
            if ((int) $args['assign_to']) {
                $this->assertTenantUser($adminId, $args['assign_to'], 'assign_to');
            }
            $changes['assign_to'] = (int) $args['assign_to'] ?: null;
        }
        if (! $changes) {
            throw new McpToolException('Send at least one of enabled, outgoing, pipeline_id, stage_id, assign_to.');
        }
        $s = LeadSettings::put($adminId, $changes, $admin->id);

        return ['updated' => array_keys($changes), 'settings' => $this->presentSettings($adminId, $s), 'numbers' => $this->routes($adminId, $s)];
    }

    private function presentSettings(int $adminId, array $s): array
    {
        $pipelines = CrmBridge::pipelines($adminId);
        $users = CrmBridge::users($adminId);

        return [
            'enabled'     => $s['enabled'],
            'outgoing'    => $s['outgoing'],
            'pipeline_id' => $s['pipeline_id'],
            'pipeline'    => $s['pipeline_id'] ? ($pipelines[$s['pipeline_id']] ?? null) : 'automatic (employee\'s pipeline, else the master pipeline)',
            'stage_id'    => $s['stage_id'],
            'stage'       => $s['stage_id'] ? DB::table('pipleline_stages')->where('id', $s['stage_id'])->value('name') : 'first stage',
            'assign_to'   => $s['assign_to'],
            'assign_to_name' => $s['assign_to'] ? ($users[$s['assign_to']] ?? null) : 'the number\'s employee; nobody for numbers without one',
            'auto_create_allowed_on_server' => (bool) config('walite.auto_create_leads'),
        ];
    }

    /** Where each number's new leads go right now. */
    private function routes(int $adminId, array $s): array
    {
        return WaLiteAccount::where('admin_id', $adminId)->orderBy('name')->get()->map(fn (WaLiteAccount $a) => [
            'account_id' => $a->id,
            'name'       => $a->name,
            'phone'      => $a->phone,
            'new_leads_go_to' => $s['enabled'] ? CrmBridge::describeRoute($a, $s) : 'no new leads (switched off)',
        ])->values()->all();
    }

    /* ---------------- WhatsApp leads ---------------- */

    /** walite_lead_origins joined to live leads of this company, with the filters applied. */
    private function leadsQuery(User $admin, array $args)
    {
        $adminId = $this->adminIdOf($admin);
        $q = DB::table('walite_lead_origins as o')
            ->join('leads as l', 'l.id', '=', 'o.lead_id')
            ->where('o.admin_id', $adminId)->where('l.admin_id', $adminId)->whereNull('l.deleted_at');
        if (! empty($args['lead_ids'])) {
            $q->whereIn('o.lead_id', array_map('intval', (array) $args['lead_ids']));
        }
        if (! empty($args['account_id'])) {
            $q->where('o.account_id', (int) $args['account_id']);
        }
        if (! empty($args['pipeline_id'])) {
            $q->where('l.pipeline_id', (int) $args['pipeline_id']);
        }
        if (! empty($args['stage_id'])) {
            $q->where('l.stage_id', (int) $args['stage_id']);
        }
        if (! empty($args['still_in_entry_stage'])) {
            $q->whereColumn('l.stage_id', 'o.stage_id');
        }
        foreach (['since' => '>=', 'until' => '<='] as $key => $op) {
            if (! empty($args[$key])) {
                $q->where('l.created_at', $op, $this->date($args[$key], $key, $key === 'until'));
            }
        }
        if ($term = trim((string) ($args['search'] ?? ''))) {
            $q->where('l.title', 'like', "%{$term}%");
        }

        return $q;
    }

    private function date(mixed $value, string $field, bool $endOfDay): Carbon
    {
        try {
            $d = Carbon::parse((string) $value);
        } catch (\Throwable $e) {
            throw new McpToolException("{$field} is not a date (use e.g. 2026-11-01 or 2026-11-01 09:00).");
        }

        return $endOfDay && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $value)) ? $d->endOfDay() : $d;
    }

    private function listLeads(User $admin, array $args): array
    {
        $limit = max(1, min(200, (int) ($args['limit'] ?? 50)));
        $page  = max(1, (int) ($args['page'] ?? 1));
        $q = $this->leadsQuery($admin, $args);
        $total = (clone $q)->count();
        $rows = $q->leftJoin('pipelines as p', 'p.id', '=', 'l.pipeline_id')
            ->leftJoin('pipleline_stages as s', 's.id', '=', 'l.stage_id')
            ->leftJoin('pipelines as op', 'op.id', '=', 'o.pipeline_id')
            ->leftJoin('pipleline_stages as os', 'os.id', '=', 'o.stage_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.assigned_to')
            ->leftJoin('walite_accounts as a', 'a.id', '=', 'o.account_id')
            ->orderByDesc('l.created_at')->orderByDesc('l.id')
            ->forPage($page, $limit)
            ->get(['l.id', 'l.title', 'l.status', 'l.created_at', 'l.pipeline_id', 'p.name as pipeline', 'l.stage_id', 's.name as stage',
                'o.pipeline_id as entry_pipeline_id', 'op.name as entry_pipeline', 'o.stage_id as entry_stage_id', 'os.name as entry_stage',
                'l.assigned_to', 'u.name as assigned_to_name', 'o.account_id', 'a.name as account']);
        $phones = WaLiteChat::whereIn('lead_id', $rows->pluck('id'))->whereNotNull('phone')->orderBy('last_message_at')->pluck('phone', 'lead_id');

        return [
            'total' => $total,
            'page'  => $page,
            'leads' => $rows->map(fn ($r) => [
                'lead_id'     => (int) $r->id,
                'title'       => $r->title,
                'phone'       => $phones[$r->id] ?? null,
                'status'      => $r->status,
                'pipeline'    => ['id' => (int) $r->pipeline_id, 'name' => $r->pipeline],
                'stage'       => ['id' => (int) $r->stage_id, 'name' => $r->stage],
                'entered'     => ['pipeline_id' => $r->entry_pipeline_id ? (int) $r->entry_pipeline_id : null, 'pipeline' => $r->entry_pipeline,
                    'stage_id' => $r->entry_stage_id ? (int) $r->entry_stage_id : null, 'stage' => $r->entry_stage],
                'untouched'   => (int) $r->stage_id === (int) $r->entry_stage_id,
                'assigned_to' => $r->assigned_to ? ['id' => (int) $r->assigned_to, 'name' => $r->assigned_to_name] : null,
                'number'      => $r->account_id ? ['account_id' => (int) $r->account_id, 'name' => $r->account] : null,
                'created_at'  => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null,
            ])->values()->all(),
        ];
    }

    private function moveLeads(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $pipeline = $this->ownedPipeline($adminId, $args['to_pipeline_id'] ?? 0, 'to_pipeline_id');
        $stageId = ! empty($args['to_stage_id'])
            ? (CrmBridge::stageInPipeline($args['to_stage_id'], $pipeline->id) ?? throw new McpToolException("to_stage_id {$args['to_stage_id']} is not a stage of pipeline {$pipeline->id}. Use list_pipelines."))
            : DB::table('pipleline_stages')->where('pipeline_id', $pipeline->id)->orderBy('position')->orderBy('id')->value('id');
        if (! $stageId) {
            throw new McpToolException("Pipeline \"{$pipeline->name}\" has no stages.");
        }
        $filtered = array_intersect_key($args, array_flip(['lead_ids', 'account_id', 'pipeline_id', 'stage_id', 'still_in_entry_stage', 'since', 'until']));
        if (! $filtered) {
            throw new McpToolException('Say which leads: lead_ids, or at least one filter (account_id, pipeline_id, stage_id, still_in_entry_stage, since, until). Use walite_list_whatsapp_leads to look first.');
        }

        $q = $this->leadsQuery($admin, $args)->where(fn ($w) => $w->where('l.stage_id', '!=', $stageId)
            ->when(! empty($args['assigned_to']), fn ($x) => $x->orWhere('l.assigned_to', '!=', (int) $args['assigned_to'])->orWhereNull('l.assigned_to')));
        $total = (clone $q)->count();
        $ids = $q->orderBy('l.id')->limit(self::MOVE_LIMIT)->pluck('l.id')->map(fn ($id) => (int) $id)->all();
        $target = ['pipeline' => ['id' => $pipeline->id, 'name' => $pipeline->name], 'stage' => ['id' => (int) $stageId, 'name' => DB::table('pipleline_stages')->where('id', $stageId)->value('name')]];

        if (! $ids) {
            return ['moved' => 0, 'message' => 'No WhatsApp leads match (or they are already there).'] + $target;
        }
        if (($args['confirm'] ?? false) !== true) {
            return $target + [
                'moved'   => 0,
                'would_move' => count($ids),
                'matching_total' => $total,
                'lead_ids' => array_slice($ids, 0, 50),
                'message' => 'Nothing was changed. Call walite_move_whatsapp_leads again with confirm: true to move these leads'.($total > count($ids) ? ' (the first '.count($ids).'; call again for the rest)' : '').'.',
            ];
        }

        $result = app(LeadTools::class)->changePipeline($admin, array_filter([
            'lead_ids' => $ids, 'pipeline_id' => $pipeline->id, 'stage_id' => (int) $stageId, 'assigned_to' => $args['assigned_to'] ?? null,
        ]));
        if ($args['keep_highlight'] ?? true) {
            DB::table('walite_lead_origins')->where('admin_id', $adminId)->whereIn('lead_id', $ids)
                ->update(['pipeline_id' => $pipeline->id, 'stage_id' => (int) $stageId, 'updated_at' => now()]);
        }

        return $result + ['remaining' => max(0, $total - count($ids))];
    }

    /* ---------------- One chat → lead ---------------- */

    private function leadFromChat(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $accountIds = WaLiteAccount::withTrashed()->where('admin_id', $adminId)->pluck('id')->all() ?: [0];
        $chat = WaLiteChat::with('account')->whereIn('account_id', $accountIds)->find((int) ($args['chat_id'] ?? 0))
            ?? throw new McpToolException('chat_id '.($args['chat_id'] ?? '').' was not found. Use walite_list_chats.');
        if ($chat->lead_id && CrmBridge::lead($chat->lead_id, $adminId)) {
            throw new McpToolException("This chat is already linked to lead {$chat->lead_id}. Use walite_link_chat_to_lead with unlink:true first to change it.");
        }
        if (! $chat->phone || ! $chat->phone_key) {
            throw new McpToolException('WhatsApp has not told us this contact\'s phone number yet (privacy id only), so no lead can be made from it.');
        }
        if (class_exists(\App\SetuGroups\Services\Office::class) && \App\SetuGroups\Services\Office::is($adminId, $chat->phone_key)) {
            throw new McpToolException('This number is an office / company number, which never becomes a lead. Remove it with groups_remove_office_number first.');
        }
        if (! empty($args['pipeline_id'])) {
            $this->ownedPipeline($adminId, $args['pipeline_id']);
            if (! empty($args['stage_id']) && ! CrmBridge::stageInPipeline($args['stage_id'], $args['pipeline_id'])) {
                throw new McpToolException("stage_id {$args['stage_id']} is not a stage of pipeline {$args['pipeline_id']}.");
            }
        } elseif (! empty($args['stage_id'])) {
            throw new McpToolException('Pass pipeline_id together with stage_id.');
        }
        if (! empty($args['assigned_to'])) {
            $this->assertTenantUser($adminId, $args['assigned_to'], 'assigned_to');
        }

        $existing = empty($args['always_new']) ? CrmBridge::findLeadForPhone($chat->phone_key, $chat->account) : null;
        $lead = $existing ?: CrmBridge::createLead($chat->account, $chat->phone, trim((string) ($args['name'] ?? '')) ?: $chat->name, array_filter([
            'direction'   => 'manual',
            'pipeline_id' => (int) ($args['pipeline_id'] ?? 0),
            'stage_id'    => (int) ($args['stage_id'] ?? 0),
            'assigned_to' => (int) ($args['assigned_to'] ?? 0),
            'title'       => $args['title'] ?? null,
            'user_id'     => $admin->id,
        ]));
        if (! $lead) {
            throw new McpToolException('The lead could not be created (the company needs a pipeline with at least one stage; see the server log).');
        }
        $chat->update(['lead_id' => $lead->id, 'contact_id' => $lead->contact_id ?? null]);

        return [
            ($existing ? 'linked_existing' : 'created') => true,
            'chat_id'  => $chat->id,
            'lead'     => [
                'id'       => (int) $lead->id,
                'title'    => $lead->title,
                'pipeline' => ['id' => (int) $lead->pipeline_id, 'name' => CrmBridge::pipelines($adminId)[$lead->pipeline_id] ?? null],
                'stage'    => ['id' => (int) $lead->stage_id, 'name' => DB::table('pipleline_stages')->where('id', $lead->stage_id)->value('name')],
                'assigned_to' => $lead->assigned_to ? (int) $lead->assigned_to : null,
                'url'      => CrmBridge::leadUrl($lead),
            ],
        ];
    }
}
