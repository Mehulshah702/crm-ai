<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\FollowUpController;
use App\Models\CallFollowupType;
use App\Models\Followup;
use App\Models\FollowupReport;
use App\Models\Lead;
use App\Models\User;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Traits\FollowupAutomation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Day-to-day follow-up work: today's active list (the navbar popup), the
 * upcoming calendar, reporting on an active follow-up, and scheduling
 * one-off follow-ups on a lead.
 *
 * "Active" means status in_progress. A follow-up turns in_progress on its due
 * day (ProcessFollowupStatuses, 00:01) and only then can be reported on — the
 * same gate the lead panel applies before it shows the report form.
 */
class FollowupTools
{
    use ActsAsAdmin, FollowupAutomation;

    private const TYPES = ['call', 'whatsapp'];

    public function listToday(User $admin, array $args): array
    {
        $type     = $this->typeFilter($args);
        $statuses = !empty($args['include_completed']) ? ['in_progress', 'completed'] : ['in_progress'];
        $rank     = array_flip(Lead::PRIORITIES);

        $followups = $this->scoped($admin, $args)
            ->whereDate('followup_date', now()->toDateString())
            ->whereIn('status', $statuses)
            ->when($type, fn ($q) => $q->where('type', $type))
            ->orderBy('followup_date')
            ->get()
            // Open work first, most urgent first — the order the popup uses.
            ->sortBy(fn (Followup $f) => ($f->status === 'completed' ? 10 : 0) + ($rank[$f->priority] ?? 6))
            ->values();

        return [
            'date'      => now()->toDateString(),
            'count'     => $followups->count(),
            'followups' => $followups->map(fn (Followup $f) => $this->row($f))->values(),
        ];
    }

    /**
     * Open follow-ups over a date range, grouped by day like the Calendar page.
     * Each day carries its full total even when the follow-up list is capped.
     */
    public function listUpcoming(User $admin, array $args): array
    {
        $from  = ($this->parseDate($args['from'] ?? null, 'from') ?? now())->startOfDay();
        $days  = max(1, min(62, (int) ($args['days'] ?? 7)));
        $to    = $from->copy()->addDays($days - 1)->endOfDay();
        $limit = max(1, min(500, (int) ($args['limit'] ?? 200)));
        $type  = $this->typeFilter($args);

        $query = $this->scoped($admin, $args)
            ->whereIn('status', ['pending', 'in_progress'])
            ->whereBetween('followup_date', [$from, $to])
            ->when($type, fn ($q) => $q->where('type', $type));

        $perDay = (clone $query)
            ->selectRaw('DATE(followup_date) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day');

        $rows = $query->orderBy('followup_date')->orderBy('id')->limit($limit)->get()
            ->groupBy(fn (Followup $f) => $f->followup_date->toDateString());

        return [
            'from'      => $from->toDateString(),
            'to'        => $to->toDateString(),
            'total'     => (int) $perDay->sum(),
            'truncated' => $perDay->sum() > $limit,
            'days'      => $perDay->map(fn ($total, $day) => [
                'date'      => $day,
                'weekday'   => Carbon::parse($day)->format('l'),
                'total'     => (int) $total,
                'followups' => ($rows[$day] ?? collect())->map(fn (Followup $f) => $this->row($f))->values(),
            ])->values(),
        ];
    }

    /** What each status filter of list_followups covers. */
    private const STATUS_SETS = [
        'open'        => ['pending', 'in_progress'],
        'active'      => ['in_progress'],
        'pending'     => ['pending'],
        'missed'      => ['missed'],
        'completed'   => ['completed'],
        'rescheduled' => ['rescheduled'],
        'cancelled'   => ['cancelled'],
        'all'         => null,
    ];

    /**
     * Follow-ups across leads, by status, due date, user, pipeline, stage or
     * lead — open work, what was missed, what got done (with its report). A
     * follow-up belongs to the user its lead is assigned to, as on the website.
     */
    public function listFollowups(User $admin, array $args): array
    {
        $status = $args['status'] ?? 'open';
        if (!array_key_exists($status, self::STATUS_SETS)) {
            throw new McpToolException('status must be one of: ' . implode(', ', array_keys(self::STATUS_SETS)) . '.');
        }
        if (!empty($args['assigned_to'])) {
            $this->assertTenantUser($this->adminIdOf($admin), $args['assigned_to'], 'assigned_to');
        }

        $type  = $this->typeFilter($args);
        $from  = $this->parseDate($args['from'] ?? null, 'from')?->startOfDay();
        $to    = $this->parseDate($args['to'] ?? null, 'to')?->endOfDay();
        $limit = max(1, min(200, (int) ($args['limit'] ?? 50)));
        $page  = max(1, (int) ($args['page'] ?? 1));

        $query = $this->scoped($admin, $args)
            ->when(self::STATUS_SETS[$status], fn ($q, $set) => $q->whereIn('status', $set))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($from, fn ($q) => $q->where('followup_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('followup_date', '<=', $to));

        $total = (clone $query)->count();

        // Work still to do reads soonest first; history reads latest first.
        $rows = $query->orderBy('followup_date', in_array($status, ['open', 'active', 'pending'], true) ? 'asc' : 'desc')
            ->orderBy('id')->forPage($page, $limit)->get();

        $reports = FollowupReport::with('creator:id,name')->whereIn('followup_id', $rows->modelKeys())->get()->keyBy('followup_id');

        return [
            'status'    => $status,
            'total'     => $total,
            'page'      => $page,
            'followups' => $rows->map(fn (Followup $f) => $this->row($f) + [
                'closed_at' => $f->completed_at ? Carbon::parse($f->completed_at)->format('Y-m-d H:i') : null,
                'report'    => ($r = $reports[$f->id] ?? null) ? [
                    'outcome_type' => $r->outcome_type,
                    'note'         => $r->report_note,
                    'reported_at'  => ($r->reported_at ?: $r->created_at)?->format('Y-m-d H:i'),
                    'reported_by'  => $r->creator?->name,
                ] : null,
            ])->values(),
        ];
    }

    /**
     * Follow-up work per team member over a date range: what is open, what was
     * missed, what was reported on (for the leads they are assigned), and how
     * many reports each person filed themselves.
     */
    public function summaryByUser(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $from    = ($this->parseDate($args['from'] ?? null, 'from') ?? now())->startOfDay();
        $to      = ($this->parseDate($args['to'] ?? null, 'to') ?? $from->copy())->endOfDay();
        if ($to->lt($from)) {
            throw new McpToolException('to must be on or after from.');
        }
        if ($from->diffInDays($to) > 366) {
            throw new McpToolException('The range can be at most a year.');
        }

        $type       = $this->typeFilter($args);
        $pipelineId = (int) ($args['pipeline_id'] ?? 0);
        if ($pipelineId) {
            $this->ownedPipeline($adminId, $pipelineId);
        }

        $leads = fn ($q, string $alias) => $q->join('leads as l', 'l.id', '=', "{$alias}.lead_id")
            ->where('l.admin_id', $adminId)->whereNull('l.deleted_at')
            ->when($pipelineId, fn ($q) => $q->where('l.pipeline_id', $pipelineId));

        $followups = fn () => $leads(DB::table('followups as f'), 'f')
            ->when($type, fn ($q) => $q->where('f.type', $type))
            ->whereBetween('f.followup_date', [$from, $to]);

        $reports = fn () => $leads(DB::table('followup_reports as r'), 'r')
            ->when($type, fn ($q) => $q->where('r.channel', $type))
            ->whereRaw('COALESCE(r.reported_at, r.created_at) BETWEEN ? AND ?', [$from, $to]);

        $open = $followups()->whereIn('f.status', ['pending', 'in_progress'])
            ->selectRaw('l.assigned_to as uid, f.type, COUNT(*) as n')->groupBy('l.assigned_to', 'f.type')->get();
        $missed = $followups()->where('f.status', 'missed')
            ->selectRaw('l.assigned_to as uid, COUNT(*) as n')->groupBy('l.assigned_to')->pluck('n', 'uid');
        $completed = $reports()->where('r.source', FollowupReport::SOURCE_FOLLOWUP)
            ->selectRaw('l.assigned_to as uid, COUNT(*) as n')->groupBy('l.assigned_to')->pluck('n', 'uid');
        $submitted = $reports()
            ->selectRaw('r.created_by as uid, COUNT(*) as n')->groupBy('r.created_by')->pluck('n', 'uid');

        $bucket = function (?int $uid) use ($open, $missed, $completed, $submitted) {
            $mine = $open->filter(fn ($r) => ($r->uid === null ? null : (int) $r->uid) === $uid);
            $call = (int) $mine->where('type', 'call')->sum('n');
            $wa   = (int) $mine->where('type', 'whatsapp')->sum('n');
            $key  = $uid ?? '';

            return [
                'open'              => ['call' => $call, 'whatsapp' => $wa, 'total' => $call + $wa],
                'missed'            => (int) ($missed[$key] ?? 0),
                'completed'         => (int) ($completed[$key] ?? 0),
                'reports_submitted' => $uid === null ? 0 : (int) ($submitted[$key] ?? 0),
            ];
        };

        $users = User::where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))
            ->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $u) => ['user' => ['id' => $u->id, 'name' => $u->name]] + $bucket($u->id))
            ->sortByDesc(fn ($row) => $row['open']['total'])->values();

        $unassigned = $bucket(null);
        $hasUnassigned = $unassigned['open']['total'] + $unassigned['missed'] + $unassigned['completed'] > 0;

        $rows = $hasUnassigned ? $users->concat([$unassigned]) : $users;

        return [
            'from'        => $from->toDateString(),
            'to'          => $to->toDateString(),
            'type'        => $type ?? 'all',
            'users'       => $users,
            'unassigned'  => $hasUnassigned ? $unassigned : null,
            'totals'      => [
                'open'              => $rows->sum(fn ($r) => $r['open']['total']),
                'missed'            => $rows->sum('missed'),
                'completed'         => $rows->sum('completed'),
                'reports_submitted' => $users->sum('reports_submitted'),
            ],
        ];
    }

    /**
     * Report on an active follow-up: the lead panel's "Complete task". Runs the
     * web controller's own complete() as the admin, so the follow-up closes (or
     * rolls to next_followup_date), the report lands in followup_reports, the
     * lead timeline is written and Submission Rules are evaluated — all exactly
     * as when the form is submitted in the browser.
     */
    public function submitReport(User $admin, array $args): array
    {
        $followup = $this->ownedFollowup($admin, $args);

        if ($followup->status !== 'in_progress') {
            throw new McpToolException($this->notActiveReason($followup));
        }

        $result = trim((string) ($args['result'] ?? ''));
        if ($result === '') {
            throw new McpToolException('result is required: what happened on this follow-up.');
        }
        if (mb_strlen($result) > 2000) {
            throw new McpToolException('result must be 2000 characters or fewer.');
        }

        $outcome = $this->outcomeType($admin, $args['outcome_type'] ?? null);

        $next = $this->parseDate($args['next_followup_date'] ?? null, 'next_followup_date');
        if ($next && $next->lt(today())) {
            throw new McpToolException('next_followup_date cannot be in the past.');
        }

        // Filed as the team member who did the follow-up, when named: the
        // report, the next follow-up and the timeline entry all carry their name,
        // just as if they had submitted the form themselves.
        $reporter = $admin;
        if (!empty($args['reported_by'])) {
            $this->assertTenantUser($this->adminIdOf($admin), $args['reported_by'], 'reported_by');
            $reporter = User::find((int) $args['reported_by']);
        }

        $response = $this->actingAs($reporter, fn () => app(FollowUpController::class)->complete(
            Request::create('/internal/mcp-followup-report', 'POST', [
                'result'             => $result,
                'followup_type'      => $outcome,
                'next_followup_date' => $next?->format('Y-m-d H:i:s'),
            ]),
            $followup
        ));

        if ($response->getStatusCode() >= 400) {
            throw new McpToolException(json_decode($response->getContent(), true)['message'] ?? 'Could not submit the report.');
        }

        $followup->refresh();
        $nextFollowup = $next ? Followup::where('parent_followup_id', $followup->id)->latest('id')->first() : null;

        return [
            'followup_id'   => $followup->id,
            'status'        => $followup->status,
            'report_id'     => FollowupReport::where('followup_id', $followup->id)->latest('id')->value('id'),
            'outcome_type'  => $outcome,
            'reported_by'   => ['id' => $reporter->id, 'name' => $reporter->name],
            'next_followup' => $nextFollowup ? [
                'id'     => $nextFollowup->id,
                'due_at' => $nextFollowup->followup_date->format('Y-m-d H:i'),
                'status' => $nextFollowup->status,
            ] : null,
        ];
    }

    /**
     * Schedule one-off follow-ups on a lead at exact dates/times, alongside
     * whatever its stage's ladder created. Like every open follow-up, they are
     * cancelled if the lead later changes stage.
     */
    public function createForLead(User $admin, array $args): array
    {
        $leadId = (int) ($args['lead_id'] ?? 0);
        $lead   = Lead::where('admin_id', $this->adminIdOf($admin))->find($leadId)
            ?? throw new McpToolException("Lead {$leadId} was not found for this tenant.");

        if (in_array($lead->status, ['won', 'lost'], true)) {
            throw new McpToolException("Lead {$lead->id} is {$lead->status}; reopen it (update_lead status \"open\") before scheduling follow-ups.");
        }
        if (!$lead->stage_id) {
            throw new McpToolException("Lead {$lead->id} has no stage; move it into one with transfer_lead_stage first.");
        }

        $items = $args['followups'] ?? null;
        if (!is_array($items) || !$items) {
            throw new McpToolException('followups is required: one or more {type, due_at, title}.');
        }
        if (count($items) > 50) {
            throw new McpToolException('At most 50 follow-ups can be scheduled in one call.');
        }

        $rows = [];
        foreach (array_values($items) as $i => $item) {
            $rows[] = $this->validFollowup((array) $item, $i + 1);
        }

        $created = DB::transaction(fn () => collect($rows)->map(fn (array $r) => Followup::create([
            'lead_id'       => $lead->id,
            'stage_id'      => $lead->stage_id,
            'type'          => $r['type'],
            'followup_date' => $r['due_at'],
            'title'         => $this->resolveFollowupVariables($lead, $r['title']),
            'description'   => $this->resolveFollowupVariables($lead, $r['description']),
            'ai_notes'      => $this->resolveFollowupVariables($lead, $r['ai_notes']),
            'link'          => $r['link'],
            'priority'      => $r['priority'],
            'status'        => $r['due_at']->isToday() ? 'in_progress' : 'pending',
            'created_by'    => $admin->id,
        ])));

        $result = [
            'lead_id'   => $lead->id,
            'created'   => $created->count(),
            'followups' => $created->map(fn (Followup $f) => [
                'id'     => $f->id,
                'type'   => $f->type,
                'title'  => $f->title,
                'due_at' => $f->followup_date->format('Y-m-d H:i'),
                'status' => $f->status,
            ])->values(),
        ];

        if ($this->pipelineIsPaused($lead)) {
            $result['warning'] = "The lead's pipeline is in vacation mode, so these follow-ups stay frozen until it resumes.";
        }

        return $result;
    }

    private function validFollowup(array $item, int $n): array
    {
        $type = $item['type'] ?? null;
        if (!in_array($type, self::TYPES, true)) {
            throw new McpToolException("followups[{$n}].type must be call or whatsapp.");
        }

        $title = trim((string) ($item['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 255) {
            throw new McpToolException("followups[{$n}].title is required (255 characters max).");
        }

        $dueAt = $this->parseDate($item['due_at'] ?? null, "followups[{$n}].due_at")
            ?? throw new McpToolException("followups[{$n}].due_at is required, e.g. 2026-10-30 11:00.");
        if ($dueAt->lt(today())) {
            throw new McpToolException("followups[{$n}].due_at cannot be in the past.");
        }

        $priority = $item['priority'] ?? 'medium';
        if (!in_array($priority, Lead::PRIORITIES, true)) {
            throw new McpToolException("followups[{$n}].priority must be one of: " . implode(', ', Lead::PRIORITIES) . '.');
        }

        $link = $type === 'whatsapp' ? (trim((string) ($item['link'] ?? '')) ?: null) : null;
        if ($link !== null && mb_strlen($link) > 255) {
            throw new McpToolException("followups[{$n}].link must be 255 characters or fewer.");
        }

        $description = trim((string) ($item['description'] ?? '')) ?: null;
        $aiNotes     = trim((string) ($item['ai_notes'] ?? '')) ?: null;

        return ['type' => $type, 'title' => $title, 'due_at' => $dueAt, 'priority' => $priority, 'link' => $link, 'description' => $description, 'ai_notes' => $aiNotes];
    }

    /**
     * Edit several open follow-ups in one call. Each item changes only the
     * fields it carries; all of them are checked before any is saved, so a
     * bad item leaves every follow-up as it was. Moving a follow-up to another
     * day stays with reschedule_followup, which keeps the history the lead
     * panel shows.
     */
    public function updateMany(User $admin, array $args): array
    {
        $items = $args['followups'] ?? null;
        if (!is_array($items) || !$items) {
            throw new McpToolException('followups is required: one or more {followup_id, …fields to change}.');
        }
        if (count($items) > 100) {
            throw new McpToolException('At most 100 follow-ups can be edited in one call.');
        }

        $items = array_values(array_map(fn ($i) => (array) $i, $items));
        $ids   = array_map(fn ($i) => (int) ($i['followup_id'] ?? 0), $items);
        if (in_array(0, $ids, true)) {
            throw new McpToolException('Every item needs a followup_id (from list_lead_followups or list_today_followups).');
        }
        if (count($ids) !== count(array_unique($ids))) {
            throw new McpToolException('A followup_id appears more than once; combine its changes into one item.');
        }

        $adminId   = $this->adminIdOf($admin);
        $followups = Followup::with('lead.contact')->whereHas('lead', fn ($q) => $q->where('admin_id', $adminId))
            ->whereIn('id', $ids)->get()->keyBy('id');

        $changes = [];
        foreach ($items as $i => $item) {
            $n = $i + 1;
            $f = $followups[$ids[$i]] ?? throw new McpToolException("followups[{$n}]: follow-up {$ids[$i]} was not found for this tenant.");

            if (!in_array($f->status, ['pending', 'in_progress'], true)) {
                throw new McpToolException("followups[{$n}]: follow-up {$f->id} is {$f->status}; only open (pending or today's) follow-ups can be edited.");
            }

            $changes[$f->id] = $this->validEdit($f, $item, $n);
        }

        DB::transaction(function () use ($followups, $changes) {
            foreach ($changes as $id => $data) {
                $followups[$id]->update($data);
            }
        });

        return [
            'updated'   => count($changes),
            'followups' => $this->scoped($admin, [])->whereIn('id', array_keys($changes))->orderBy('followup_date')->get()
                ->map(fn (Followup $f) => $this->row($f))->values(),
        ];
    }

    private function validEdit(Followup $f, array $item, int $n): array
    {
        $data = [];

        if (array_key_exists('title', $item)) {
            $title = trim((string) $item['title']);
            if ($title === '' || mb_strlen($title) > 255) {
                throw new McpToolException("followups[{$n}].title cannot be empty (255 characters max).");
            }
            $data['title'] = $this->resolveFollowupVariables($f->lead, $title);
        }
        foreach (['description', 'ai_notes'] as $field) {
            if (array_key_exists($field, $item)) {
                $data[$field] = $this->resolveFollowupVariables($f->lead, trim((string) $item[$field]) ?: null);
            }
        }
        if (array_key_exists('priority', $item)) {
            if (!in_array($item['priority'], Lead::PRIORITIES, true)) {
                throw new McpToolException("followups[{$n}].priority must be one of: " . implode(', ', Lead::PRIORITIES) . '.');
            }
            $data['priority'] = $item['priority'];
        }
        if (array_key_exists('type', $item)) {
            if (!in_array($item['type'], self::TYPES, true)) {
                throw new McpToolException("followups[{$n}].type must be call or whatsapp.");
            }
            $data['type'] = $item['type'];
        }

        // A link only belongs on a WhatsApp follow-up.
        $type = $data['type'] ?? $f->type;
        if (array_key_exists('link', $item)) {
            if ($type !== 'whatsapp') {
                throw new McpToolException("followups[{$n}].link is only for WhatsApp follow-ups.");
            }
            $link = trim((string) $item['link']) ?: null;
            if ($link !== null && mb_strlen($link) > 255) {
                throw new McpToolException("followups[{$n}].link must be 255 characters or fewer.");
            }
            $data['link'] = $link;
        } elseif (($data['type'] ?? null) === 'call') {
            $data['link'] = null;
        }

        if (!$data) {
            throw new McpToolException("followups[{$n}] has nothing to change: send title, description, ai_notes, priority, type or link.");
        }

        return $data;
    }

    /** Follow-ups whose lead belongs to this tenant, narrowed by the common filters. */
    private function scoped(User $admin, array $args)
    {
        $adminId = $this->adminIdOf($admin);

        return Followup::with(['lead.contact.phones', 'lead.pipeline', 'lead.assignee', 'stage'])
            ->whereHas('lead', function ($q) use ($adminId, $args) {
                $q->where('admin_id', $adminId);
                foreach (['pipeline_id', 'assigned_to', 'stage_id'] as $col) {
                    if (!empty($args[$col])) {
                        $q->where($col, (int) $args[$col]);
                    }
                }
                if (($args['unassigned'] ?? false) === true) {
                    $q->whereNull('assigned_to');
                }
            })
            ->when(!empty($args['lead_id']), fn ($q) => $q->where('lead_id', (int) $args['lead_id']));
    }

    private function ownedFollowup(User $admin, array $args): Followup
    {
        $id = (int) ($args['followup_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('followup_id is required. Use list_today_followups.');
        }

        $adminId = $this->adminIdOf($admin);

        return Followup::whereHas('lead', fn ($q) => $q->where('admin_id', $adminId))->find($id)
            ?? throw new McpToolException("Follow-up {$id} was not found for this tenant.");
    }

    private function notActiveReason(Followup $f): string
    {
        $due = $f->followup_date?->format('Y-m-d H:i');

        // A missed or rescheduled follow-up hands its work to a successor.
        $successor = Followup::where('parent_followup_id', $f->id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->latest('id')->value('id');
        $handoff = $successor ? " Its replacement is follow-up {$successor}." : '';

        return match ($f->status) {
            'pending'     => "Follow-up {$f->id} is not active yet: it is due {$due} and can be reported on from that day.",
            'missed'      => "Follow-up {$f->id} was missed.{$handoff}",
            'rescheduled' => "Follow-up {$f->id} was already rescheduled.{$handoff}",
            'completed'   => "Follow-up {$f->id} already has a report.",
            'cancelled'   => "Follow-up {$f->id} was cancelled (its lead changed stage or was closed).",
            default       => "Follow-up {$f->id} is not active (status {$f->status}).",
        };
    }

    /**
     * The report's outcome must be one of the tenant's follow-up types; the
     * stored name is the canonical one so Submission Rules count it correctly.
     */
    private function outcomeType(User $admin, mixed $name): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            throw new McpToolException('outcome_type is required: a follow-up type name, from list_followup_types.');
        }

        return CallFollowupType::where('admin_id', $this->adminIdOf($admin))->where('name', $name)->value('name')
            ?? throw new McpToolException("outcome_type \"{$name}\" is not a follow-up type on this tenant. Use list_followup_types, or create_followup_type to add it.");
    }

    private function typeFilter(array $args): ?string
    {
        $type = $args['type'] ?? null;
        if ($type !== null && !in_array($type, self::TYPES, true)) {
            throw new McpToolException('type must be call or whatsapp.');
        }

        return $type;
    }

    private function parseDate(mixed $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            throw new McpToolException("{$field} must be a date or date-time, e.g. 2026-10-30 or 2026-10-30 15:00.");
        }
    }

    private function row(Followup $f): array
    {
        $lead = $f->lead;

        return [
            'id'          => $f->id,
            'type'        => $f->type,
            'status'      => $f->status,
            'priority'    => $f->priority,
            'due_at'      => $f->followup_date?->format('Y-m-d H:i'),
            'title'       => $f->title,
            'description' => $f->description,
            'ai_notes'    => $f->ai_notes,
            'link'        => $f->link,
            'lead'        => $lead ? ['id' => $lead->id, 'title' => $lead->title, 'value' => $lead->value] : null,
            'contact'     => $lead?->contact ? [
                'name'   => $lead->contact->name,
                'phones' => $lead->contact->phones->pluck('phone')->values(),
            ] : null,
            'pipeline'    => ['id' => $lead?->pipeline_id, 'name' => $lead?->pipeline?->name],
            'stage'       => ['id' => $f->stage_id, 'name' => $f->stage?->name],
            'assigned_to' => $lead?->assignee?->name,
        ];
    }
}
