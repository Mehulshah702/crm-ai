<?php

namespace App\SetuGroups\Services;

use App\Models\Lead;
use App\SetuPro\Services\Pro;
use App\SetuPro\Services\Settings;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Shared leads. The owner keeps the lead in its real stage; everyone it is shared with sees it
 * in a stage of their own pipeline (for example "Group leads", or a sub-pipeline). Moving a shared
 * card moves only your copy of the place. All activity stays on the one lead, so everybody sees it.
 */
class Shares
{
    /** While true, Lead::visibleTo() ignores shares (to tell "shared only" leads apart). */
    public static bool $bypass = false;

    private static array $cache = [];

    public static function enabled(int $adminId): bool
    {
        return Groups::on($adminId, 'shares.enabled');
    }

    /** Lead ids shared with this user. */
    public static function sharedLeadIds($user): array
    {
        if (! $user) {
            return [];
        }
        $adminId = (int) ($user->admin_id ?? $user->id);
        $k = 'ids:'.$user->id;
        if (! isset(self::$cache[$k])) {
            try {
                self::$cache[$k] = self::enabled($adminId)
                    ? DB::table('setu_lead_shares')->where('admin_id', $adminId)->where('user_id', $user->id)->pluck('lead_id')->map(fn ($v) => (int) $v)->all()
                    : [];
            } catch (\Throwable $e) {
                self::$cache[$k] = [];   // table not migrated
            }
        }

        return self::$cache[$k];
    }

    /** Shared leads this user would not see without the share. */
    public static function sharedOnlyIds($user): array
    {
        $k = 'only:'.($user->id ?? 0);
        if (! isset(self::$cache[$k])) {
            $ids = self::sharedLeadIds($user);
            if (! $ids) {
                return self::$cache[$k] = [];
            }
            self::$bypass = true;
            try {
                $own = Lead::visibleTo($user)->whereIn('leads.id', $ids)->pluck('leads.id')->map(fn ($v) => (int) $v)->all();
            } finally {
                self::$bypass = false;
            }
            self::$cache[$k] = array_values(array_diff($ids, $own));
        }

        return self::$cache[$k];
    }

    public static function forget(): void
    {
        self::$cache = [];
    }

    public static function shareOf(int $leadId, int $userId): ?object
    {
        try {
            return DB::table('setu_lead_shares')->where('lead_id', $leadId)->where('user_id', $userId)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Called from LeadController::authorizeLeadAccess for people who are not owner / admin / pipeline responsible. */
    public static function authorize(Lead $lead, $user): bool
    {
        if (! in_array((int) $lead->id, self::sharedLeadIds($user), true)) {
            return false;
        }
        if (request()->routeIs('leads.update', 'leads.update_stage', 'leads.destroy', 'leads.bulk*', '*.leads.update', '*.leads.update_stage', '*.leads.destroy', '*.leads.bulk*') && ! Groups::on((int) $lead->admin_id, 'shares.allow_edit')) {
            abort(403, 'This lead is shared with you. Only its owner can change its fields, stage or owner — move it in your own pipeline instead.');
        }

        return true;
    }

    /** Where a person's shared leads land: [pipeline_id, stage_id]. */
    public static function destination($user): array
    {
        $adminId = (int) ($user->admin_id ?? $user->id);
        $pick = Settings::get($adminId, 'shares.dest.'.$user->id) ?: Groups::setting($adminId, 'shares.default_stage_id');
        if ($pick && ($st = self::stageFor($user, (int) $pick))) {
            return [(int) $st->pipeline_id, (int) $st->id];
        }
        // Default: the pipeline of their WhatsApp number, else the first pipeline they work in;
        // a stage called "Group…" or "Shared…" in it, else its first stage.
        try {
            $mine = \App\Models\Pipeline::visibleTo($user)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable $e) {
            $mine = [];
        }
        $pipelineId = DB::table('walite_accounts')->where('admin_id', $adminId)->where('user_id', $user->id)->whereNull('deleted_at')
            ->whereIn('pipeline_id', $mine ?: [0])->value('pipeline_id');
        if (! $pipelineId) {
            try {
                $pipelineId = \App\Models\Pipeline::visibleTo($user)->where('is_master', false)->orderBy('id')->value('id');
            } catch (\Throwable $e) {
                $pipelineId = null;
            }
        }
        $pipelineId = $pipelineId ?: DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $adminId)->orderBy('id')->value('id');
        if (! $pipelineId) {
            return [null, null];
        }
        $stages = DB::table('pipleline_stages')->where('pipeline_id', $pipelineId)->orderBy('position')->orderBy('id')->get(['id', 'name']);
        $stage = $stages->first(fn ($s) => preg_match('/\b(group|shared)/i', $s->name)) ?: $stages->first();

        return [(int) $pipelineId, $stage ? (int) $stage->id : null];
    }

    /**
     * A stage this person can actually see: the stage itself, or — when it sits on a pipeline they
     * cannot open (usually the main pipeline) — the same stage copied into one of their pipelines.
     */
    public static function stageFor($user, int $stageId): ?object
    {
        $st = DB::table('pipleline_stages')->where('id', $stageId)->first();
        if (! $st) {
            return null;
        }
        try {
            $mine = \App\Models\Pipeline::visibleTo($user)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable $e) {
            return $st;
        }
        if (in_array((int) $st->pipeline_id, $mine, true)) {
            return $st;
        }
        $masterId = $st->master_stage_id ?: $st->id;
        $copy = DB::table('pipleline_stages')->whereIn('pipeline_id', $mine ?: [0])
            ->where(fn ($w) => $w->where('master_stage_id', $masterId)->orWhere('id', $masterId))->orderBy('pipeline_id')->first();

        return $copy ?: $st;
    }

    /** The stage of a pipeline that matches a chosen stage (same stage, or its copy on that pipeline). */
    public static function stageInPipeline(int $pipelineId, ?int $stageId): ?int
    {
        if ($stageId) {
            $st = DB::table('pipleline_stages')->where('id', $stageId)->first();
            if ($st && (int) $st->pipeline_id === $pipelineId) {
                return (int) $st->id;
            }
            if ($st) {
                $masterId = $st->master_stage_id ?: $st->id;
                $copy = DB::table('pipleline_stages')->where('pipeline_id', $pipelineId)
                    ->where(fn ($w) => $w->where('master_stage_id', $masterId)->orWhere('id', $masterId))->value('id');
                if ($copy) {
                    return (int) $copy;
                }
            }
        }
        $stages = DB::table('pipleline_stages')->where('pipeline_id', $pipelineId)->orderBy('position')->orderBy('id')->get(['id', 'name']);
        $named = $stages->first(fn ($s) => preg_match('/\bgroups?\b/i', $s->name));

        return $named ? (int) $named->id : ($stages->first() ? (int) $stages->first()->id : null);
    }

    /**
     * Group lead: a shared group gets its own lead (title = group name) in a stage of the
     * sharing number's pipeline, owned by that number's person. Its CRM members share it.
     */
    public static function ensureGroupLead(object $group, ?\App\WaLite\Models\WaLiteAccount $account = null): ?int
    {
        $adminId = (int) $group->admin_id;
        if ($group->lead_id && DB::table('leads')->where('id', $group->lead_id)->whereNull('deleted_at')->exists()) {
            return (int) $group->lead_id;
        }
        if (! Groups::on($adminId, 'groups.create_leads') || ! Groups::isShared($group)) {
            return null;
        }
        $account = $account ?: \App\WaLite\Models\WaLiteAccount::whereIn('id',
            DB::table('walite_group_accounts')->where('group_id', $group->id)->where('is_member', 1)->orderByDesc('shared')->pluck('account_id'))->orderBy('id')->first();
        $owner = $account->user_id ?? null;
        $pipelineId = $account->pipeline_id ?? null;
        if (! $pipelineId && $owner && ($u = \App\Models\User::find($owner))) {
            [$pipelineId] = self::destination($u);
        }
        $pipelineId = $pipelineId ?: DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $adminId)->where('is_master', false)->orderBy('id')->value('id')
            ?: DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $adminId)->orderBy('id')->value('id');
        if (! $pipelineId) {
            return null;
        }
        $chosen = (int) Groups::setting($adminId, 'groups.lead_stage_id') ?: null;
        $stageId = self::stageInPipeline((int) $pipelineId, $chosen);
        if (! $stageId) {
            return null;
        }
        $now = now();
        $name = trim((string) $group->subject) !== '' ? trim($group->subject) : 'WhatsApp group';
        $leadId = DB::transaction(function () use ($group, $adminId, $owner, $pipelineId, $stageId, $now, $name) {
            $contactId = DB::table('contacts')->insertGetId(['name' => mb_substr($name, 0, 190), 'created_by' => $owner ?: $adminId, 'responsible_to' => $owner,
                'admin_id' => $adminId, 'created_at' => $now, 'updated_at' => $now]);
            $id = DB::table('leads')->insertGetId(['title' => mb_substr($name, 0, 250), 'contact_id' => $contactId, 'pipeline_id' => $pipelineId, 'stage_id' => $stageId,
                'assigned_to' => $owner, 'admin_id' => $adminId, 'last_activity_at' => $group->last_message_at ?: $now, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('lead_histories')->insert(['lead_id' => $id, 'user_id' => $owner ?: $adminId, 'action' => 'Lead Created',
                'description' => 'Lead created for the WhatsApp group "'.$name.'".', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('walite_groups')->where('id', $group->id)->update(['lead_id' => $id, 'updated_at' => $now]);
            \App\BulkGate\Changes\Raw::created(\App\Models\Contact::class, $contactId);
            \App\BulkGate\Changes\Raw::created(\App\Models\Lead::class, $id);

            return $id;
        });
        self::syncGroup(DB::table('walite_groups')->where('id', $group->id)->first());

        return $leadId;
    }

    /** Create the missing group leads for every shared group of a company. Returns how many were made. */
    public static function backfillGroupLeads(int $adminId): int
    {
        if (! Groups::on($adminId, 'groups.create_leads')) {
            return 0;
        }
        $n = 0;
        foreach (DB::table('walite_groups')->where('admin_id', $adminId)->get() as $g) {
            $had = $g->lead_id;
            $id = self::ensureGroupLead($g);
            if ($id && (int) $id !== (int) $had) {
                $n++;
            }
        }

        return $n;
    }

    /** Share a lead with a person. Returns the share row. */
    public static function share(Lead $lead, int $userId, string $source = 'manual', ?int $groupId = null, ?int $by = null): ?object
    {
        if ((int) $lead->assigned_to === $userId) {
            return null;   // it is already theirs
        }
        $user = \App\Models\User::find($userId);
        if (! $user || (int) ($user->admin_id ?? $user->id) !== (int) $lead->admin_id) {
            return null;
        }
        $existing = self::shareOf((int) $lead->id, $userId);
        if ($existing) {
            if ($source === 'manual' && $existing->source !== 'manual') {
                DB::table('setu_lead_shares')->where('id', $existing->id)->update(['source' => 'manual', 'group_id' => null, 'shared_by' => $by, 'updated_at' => now()]);
            }

            return DB::table('setu_lead_shares')->where('id', $existing->id)->first();
        }
        [$pipelineId, $stageId] = self::destination($user);
        $id = DB::table('setu_lead_shares')->insertGetId([
            'admin_id' => $lead->admin_id, 'lead_id' => $lead->id, 'user_id' => $userId,
            'pipeline_id' => $pipelineId, 'stage_id' => $stageId, 'source' => $source, 'group_id' => $groupId,
            'shared_by' => $by, 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::forget();
        \App\SetuSms\SetuSms::nudge((int) $lead->admin_id, ['directory']);   // Setu-SMS copies who a lead is shared with
        $byName = $by ? Pro::userName($by) : ($source === 'group' ? 'WhatsApp group' : 'Setu');
        try {
            Pro::history((int) $lead->id, $by, 'lead_shared', 'Shared with '.Pro::userName($userId).($source === 'group' ? ' (member of the linked WhatsApp group)' : ''), ['user_id' => $userId, 'source' => $source]);
            Pro::notify((int) $lead->admin_id, (int) $lead->id, 'lead_shared', 'A lead was shared with you', $byName.' shared "'.$lead->title.'" with you.', [$userId], Pro::leadUrl((int) $lead->id));
        } catch (\Throwable $e) {
            // history / notifications are best effort
        }

        return DB::table('setu_lead_shares')->where('id', $id)->first();
    }

    public static function unshare(int $shareId, ?int $by = null): void
    {
        $s = DB::table('setu_lead_shares')->where('id', $shareId)->first();
        if (! $s) {
            return;
        }
        DB::table('setu_lead_shares')->where('id', $shareId)->delete();
        self::forget();
        \App\SetuSms\SetuSms::nudge((int) $s->admin_id, ['directory']);
        try {
            Pro::history((int) $s->lead_id, $by, 'lead_unshared', 'No longer shared with '.Pro::userName($s->user_id), ['user_id' => $s->user_id]);
        } catch (\Throwable $e) {
        }
    }

    /** A group's lead is shared with the group's CRM members; people who left lose their group share. */
    public static function syncGroup(object $group): void
    {
        $adminId = (int) $group->admin_id;
        $existing = DB::table('setu_lead_shares')->where('group_id', $group->id)->where('source', 'group')->get();
        $lead = $group->lead_id ? Lead::where('id', $group->lead_id)->where('admin_id', $adminId)->first() : null;
        $want = ($lead && self::enabled($adminId) && Groups::on($adminId, 'shares.auto_from_groups')) ? Groups::userIds($group) : [];
        foreach ($existing as $s) {
            if ((int) $s->lead_id !== (int) ($lead->id ?? 0) || ! in_array((int) $s->user_id, $want, true)) {
                self::unshare((int) $s->id);
            }
        }
        foreach ($want as $uid) {
            self::share($lead, $uid, 'group', (int) $group->id);
        }
    }

    /**
     * Board: put shared-only leads into the column of the share's stage.
     * $columnOf maps every stage id drawn on this board to its column.
     */
    public static function inject(array &$leads, array &$totals, $pipeline, array $columnOf): array
    {
        $user = auth()->user();
        if (! $user || ! self::sharedLeadIds($user)) {
            return [];
        }
        $shares = DB::table('setu_lead_shares')->where('user_id', $user->id)->where('pipeline_id', $pipeline->id)->get()->keyBy('lead_id');
        if ($shares->isEmpty()) {
            return [];
        }
        $present = [];
        foreach ($leads as $col) {
            foreach ($col as $l) {
                $present[$l->id] = true;
            }
        }
        $ids = $shares->keys()->filter(fn ($id) => ! isset($present[$id]))->all();
        $added = [];
        foreach (Lead::whereIn('id', $ids)->whereNull('deleted_at')->orderByRaw('COALESCE(last_activity_at, created_at) DESC')->get() as $lead) {
            $share = $shares[$lead->id];
            $col = $columnOf[$share->stage_id] ?? null;
            if (! $col || ! isset($leads[$col])) {
                continue;
            }
            $lead->setRelation('setuShare', $share);
            $leads[$col]->push($lead);
            $totals[$col] = ($totals[$col] ?? 0) + 1;
            $touched[$col] = true;
            $added[] = $lead;
        }

        // A shared lead sits among the column's cards by its latest activity, like every other card
        // (same order as PipelineController::BOARD_ORDER) — not pinned above them.
        $activity = fn ($l) => strtotime((string) ($l->last_activity_at ?: $l->created_at));
        foreach (array_keys($touched ?? []) as $col) {
            $leads[$col] = $leads[$col]->sort(fn ($a, $b) => [$activity($b), $b->id] <=> [$activity($a), $a->id])->values();
        }

        return $added;
    }

    /** Lead panel: who has it, who it is shared with, the groups it is linked to. */
    public static function info(Lead $lead, $user): array
    {
        $shares = DB::table('setu_lead_shares as s')->leftJoin('pipleline_stages as st', 'st.id', '=', 's.stage_id')->leftJoin('pipelines as p', 'p.id', '=', 's.pipeline_id')
            ->where('s.lead_id', $lead->id)->orderBy('s.id')->get(['s.*', 'st.name as stage_name', 'p.name as pipeline_name']);
        $mine = $shares->firstWhere('user_id', $user->id);
        $groups = DB::table('walite_groups')->where('admin_id', $lead->admin_id)->where('lead_id', $lead->id)->get();
        $visibleGroups = Groups::visibleIds($user);
        $isOwner = (int) $lead->assigned_to === (int) $user->id;
        $sharedOnly = in_array((int) $lead->id, self::sharedOnlyIds($user), true);
        $stages = [];
        if ($mine && $mine->pipeline_id) {
            $stages = DB::table('pipleline_stages')->where('pipeline_id', $mine->pipeline_id)->orderBy('position')->orderBy('id')->get(['id', 'name'])->map(fn ($s) => ['id' => (int) $s->id, 'name' => $s->name])->all();
        }

        return [
            'shared' => $shares->isNotEmpty(),
            'owner' => $lead->assigned_to ? Pro::userName($lead->assigned_to) : null,
            'owner_id' => $lead->assigned_to ? (int) $lead->assigned_to : null,
            'is_owner' => $isOwner,
            'shared_only' => $sharedOnly,
            'can_edit' => ! $sharedOnly || Groups::on((int) $lead->admin_id, 'shares.allow_edit'),
            'can_share' => \App\SetuPro\Services\Perm::allows('lead_shares.manage', $user) && ! $sharedOnly,
            'mine' => $mine ? ['id' => (int) $mine->id, 'stage_id' => (int) $mine->stage_id, 'stage' => $mine->stage_name, 'pipeline' => $mine->pipeline_name, 'pipeline_id' => (int) $mine->pipeline_id] : null,
            'stages' => $stages,
            'people' => $shares->map(fn ($s) => [
                'id' => (int) $s->id, 'user_id' => (int) $s->user_id, 'name' => Pro::userName($s->user_id),
                'stage' => $s->stage_name, 'pipeline' => $s->pipeline_name, 'source' => $s->source,
            ])->values()->all(),
            'groups' => $groups->map(fn ($g) => [
                'id' => (int) $g->id, 'subject' => $g->subject, 'size' => (int) $g->size,
                'can_open' => in_array((int) $g->id, $visibleGroups, true),
                'members' => Groups::members($g),
            ])->values()->all(),
        ];
    }

    /** Small "shared" flags for board cards: lead id => [count, names]. */
    public static function flags(array $leadIds, int $adminId): array
    {
        if (! $leadIds || ! self::enabled($adminId)) {
            return [];
        }
        $out = [];
        foreach (DB::table('setu_lead_shares')->where('admin_id', $adminId)->whereIn('lead_id', $leadIds)->get(['lead_id', 'user_id']) as $s) {
            $out[$s->lead_id][] = Pro::userName($s->user_id);
        }
        $groups = [];
        foreach (DB::table('walite_groups')->where('admin_id', $adminId)->whereIn('lead_id', $leadIds)->get(['lead_id', 'subject', 'size']) as $g) {
            $out[$g->lead_id] = $out[$g->lead_id] ?? [];
            $groups[$g->lead_id] = (int) $g->size;
        }
        $res = [];
        foreach ($out as $lid => $names) {
            $res[$lid] = ['count' => count($names), 'names' => array_slice($names, 0, 6), 'group' => $groups[$lid] ?? null];
        }

        return $res;
    }
}
