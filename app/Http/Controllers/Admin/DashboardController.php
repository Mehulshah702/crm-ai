<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\TeamNote;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        if (! auth()->user()->can('dashboard.view')) {
            abort(403, 'Unauthorized access to dashboard.');
        }

        $user = auth()->user();
        $adminId = $user->admin_id ?? $user->id;
        $canViewTotalLeadCount = method_exists($user, 'hasAnyRole')
            && $user->hasAnyRole(['Admin', 'Manager']);
        $totalLeadCount = $canViewTotalLeadCount
            ? Lead::visibleTo($user)->count()
            : null;
        // New = came in during the last 7 days, today included. Not a stage
        // name: companies name and order their stages however they like.
        $newLeadCount = $canViewTotalLeadCount
            ? Lead::visibleTo($user)->where('created_at', '>=', now()->subDays(6)->startOfDay())->count()
            : null;
        $leadActivityChart = $canViewTotalLeadCount
            ? $this->getLeadActivityChartData($user)
            : [];
        $pipelineOverview = $canViewTotalLeadCount
            ? $this->getPipelineOverview($user)
            : [];
        $adminDashboard = $canViewTotalLeadCount
            ? $this->getAdminDashboard($user, $adminId)
            : null;
        $totalPipelineCount = $canViewTotalLeadCount
            ? Pipeline::visibleTo($user)->count()
            : null;
        $totalContactCount = $canViewTotalLeadCount
            ? Contact::where('admin_id', $adminId)->count()
            : null;

        $todayTeamNote = $user->can('team_notes.view')
            ? TeamNote::with('creator')
                ->where('admin_id', $adminId)
                ->whereDate('created_at', now()->toDateString())
                ->orderByDesc('created_at')
                ->first()
            : null;

        $teamNotesHistory = $user->can('team_notes.view')
            ? TeamNote::with('creator')
                ->where('admin_id', $adminId)
                ->whereDate('created_at', '<', now()->toDateString())
                ->orderByDesc('created_at')
                ->limit(50)
                ->get()
            : collect();

        $employeeDashboard = $canViewTotalLeadCount
            ? null
            : $this->getEmployeeDashboard($user);

        // Admins and managers see the whole company's calls; everyone else
        // only the calls Callyzer logged against their own number.
        $callUserId = $canViewTotalLeadCount ? null : $user->id;
        $callStats = [
            'today' => $this->getCallStats(now()->startOfDay(), now()->endOfDay(), $adminId, $callUserId),
            'yesterday' => $this->getCallStats(now()->subDay()->startOfDay(), now()->subDay()->endOfDay(), $adminId, $callUserId),
            'last_week' => $this->getCallStats(now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek(), $adminId, $callUserId),
        ];

        return view('admin.dashboard', compact('callStats', 'totalLeadCount', 'newLeadCount', 'leadActivityChart', 'pipelineOverview', 'totalPipelineCount', 'totalContactCount', 'canViewTotalLeadCount', 'todayTeamNote', 'teamNotesHistory', 'employeeDashboard', 'adminDashboard'));
    }

    /**
     * The admin / manager extras: live badges for the stat cards, today's
     * follow-ups per team member, the newest leads and the team's latest
     * activity. Admins and managers see every lead in the company.
     */
    private function getAdminDashboard($user, int $adminId): array
    {
        $now = now();
        $members = User::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name', 'profile_pic']);
        $teamFollowups = $this->getTeamFollowups($user, $members, $now);

        $recentLeads = Lead::visibleTo($user)
            ->with(['contact', 'pipeline', 'stage', 'assignee'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn ($lead) => [
                'title' => $lead->title,
                'contact' => $lead->contact?->name,
                'pipeline' => $lead->pipeline?->name,
                'stage' => $lead->stage?->name,
                'assignee' => $lead->assignee?->name,
                'priority' => $lead->priority,
                'status' => $lead->status,
                'created_at' => $lead->created_at,
                'url' => route('admin.pipelines.index', [
                    'pipeline_id' => $lead->pipeline_id,
                    'lead_id' => $lead->id,
                    'open_tab' => 'timeline',
                ]),
            ]);

        // Only entries someone on the team made; automations log with no user.
        $recentActivity = LeadHistory::with([
            'user:id,name',
            'lead' => fn ($query) => $query->withTrashed()->select('id', 'title'),
        ])
            ->whereIn('user_id', $members->modelKeys())
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(fn ($history) => [
                'user' => $history->user?->name,
                'action' => $history->action,
                'description' => $history->description,
                'lead' => $history->lead?->title,
                'at' => $history->created_at,
            ]);

        return [
            'leads_today' => Lead::visibleTo($user)->where('created_at', '>=', $now->copy()->startOfDay())->count(),
            'leads_this_month' => Lead::visibleTo($user)->where('created_at', '>=', $now->copy()->startOfMonth())->count(),
            'contacts_this_month' => Contact::where('admin_id', $adminId)->where('created_at', '>=', $now->copy()->startOfMonth())->count(),
            'paused_pipelines' => Pipeline::visibleTo($user)->where('is_paused', true)->count(),
            'team_followups' => $teamFollowups['members'],
            'followups_today' => $teamFollowups['totals'],
            'recent_leads' => $recentLeads,
            'recent_activity' => $recentActivity,
        ];
    }

    /**
     * Today's follow-ups per team member, credited to whoever the lead is
     * assigned to. Done + pending + overdue = assigned, where overdue means
     * still open with its time already gone by. Missed, rescheduled and
     * cancelled rows are left out, as on the employee dashboard: each has
     * been replaced by a fresh follow-up.
     */
    private function getTeamFollowups($user, $members, $now): array
    {
        $rows = Followup::query()
            ->joinSub(Lead::visibleTo($user)->select('id', 'assigned_to', 'pipeline_id'), 'visible_leads', 'visible_leads.id', '=', 'followups.lead_id')
            ->whereDate('followups.followup_date', $now->toDateString())
            ->whereIn('followups.status', ['pending', 'in_progress', 'completed'])
            ->groupBy('visible_leads.assigned_to', 'visible_leads.pipeline_id')
            ->selectRaw('visible_leads.assigned_to, visible_leads.pipeline_id, COUNT(*) as total')
            ->selectRaw("SUM(followups.status = 'completed') as done")
            ->selectRaw("SUM(followups.status <> 'completed' AND followups.followup_date < ?) as overdue", [$now])
            ->get();

        $pipelineNames = Pipeline::whereIn('id', $rows->pluck('pipeline_id')->filter()->unique())->pluck('name', 'id');
        $memberIds = $members->modelKeys();
        $byMember = $rows->groupBy(fn ($row) => in_array($row->assigned_to, $memberIds) ? $row->assigned_to : 'unassigned');

        $summarise = function (string $name, ?string $profilePic, $group) use ($pipelineNames) {
            $total = (int) $group->sum('total');
            $done = (int) $group->sum('done');
            $overdue = (int) $group->sum('overdue');

            return [
                'name' => $name,
                'profile_pic' => $profilePic,
                'pipelines' => $group->pluck('pipeline_id')->map(fn ($id) => $pipelineNames[$id] ?? null)->filter()->unique()->values()->all(),
                'total' => $total,
                'done' => $done,
                'pending' => $total - $done - $overdue,
                'overdue' => $overdue,
                'percent' => $total > 0 ? (int) round($done / $total * 100) : null,
            ];
        };

        $list = $members->map(fn ($member) => $summarise($member->name, $member->profile_pic, $byMember->get($member->id, collect())));
        if ($byMember->has('unassigned')) {
            $list->push($summarise('Unassigned leads', null, $byMember['unassigned']));
        }
        $list = $list->sortByDesc('total')->values();

        return [
            'members' => $list,
            'totals' => [
                'total' => $list->sum('total'),
                'done' => $list->sum('done'),
                'pending' => $list->sum('pending'),
                'overdue' => $list->sum('overdue'),
            ],
        ];
    }

    /**
     * Everything on the employee ("My Dashboard") view. It is all scoped
     * through Lead::visibleTo, so the numbers cover exactly the leads the
     * employee sees on the pipeline board.
     *
     * Missed, rescheduled and cancelled follow-ups are left out: each one has
     * been replaced by a fresh follow-up (the nightly job carries a missed one
     * over to the next day), so counting them would count the same work twice.
     */
    private function getEmployeeDashboard($user): array
    {
        $now = now();
        $open = ['pending', 'in_progress'];
        $live = ['pending', 'in_progress', 'completed'];
        $followups = fn () => Followup::whereHas('lead', fn ($query) => $query->visibleTo($user));

        $today = $followups()
            ->whereDate('followup_date', $now->toDateString())
            ->whereIn('status', $live)
            ->selectRaw("COUNT(*) as total, COALESCE(SUM(status IN ('pending', 'in_progress')), 0) as remaining")
            ->first();

        // A paused pipeline freezes its follow-ups on their old dates; they
        // are on hold, not overdue.
        $pausedPipelineIds = Pipeline::pausedIds();
        $overdue = Followup::whereHas('lead', fn ($query) => $query->visibleTo($user)
            ->whereNotIn('pipeline_id', $pausedPipelineIds))
            ->whereIn('status', $open)
            ->where('followup_date', '<', $now)
            ->count();

        // Month to date against the same stretch of last month, so the
        // comparison is fair on the 5th as much as on the 28th.
        $completedThisMonth = $followups()
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$now->copy()->startOfMonth(), $now])
            ->count();
        $lastMonthNow = $now->copy()->subMonthNoOverflow();
        $completedLastMonth = $followups()
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$lastMonthNow->copy()->startOfMonth(), $lastMonthNow])
            ->count();

        $todayFollowups = $followups()
            ->with(['lead.contact', 'lead.pipeline'])
            ->whereDate('followup_date', $now->toDateString())
            ->whereIn('status', $live)
            ->orderBy('followup_date')
            ->limit(50)
            ->get()
            ->map(fn ($followup) => $this->followupRow($followup, $now));

        $upcomingFollowups = $followups()
            ->with(['lead.contact', 'lead.pipeline'])
            ->whereBetween('followup_date', [$now->copy()->addDay()->startOfDay(), $now->copy()->addDays(7)->endOfDay()])
            ->whereIn('status', $open)
            ->orderBy('followup_date')
            ->limit(30)
            ->get()
            ->map(fn ($followup) => $this->followupRow($followup, $now))
            ->groupBy('date');

        return [
            'open_leads' => Lead::visibleTo($user)->where('status', 'open')->count(),
            'today_total' => (int) ($today->total ?? 0),
            'today_remaining' => (int) ($today->remaining ?? 0),
            'overdue' => $overdue,
            'completed_this_month' => $completedThisMonth,
            'completed_change' => $completedLastMonth > 0
                ? round(($completedThisMonth - $completedLastMonth) / $completedLastMonth * 100, 1)
                : null,
            'today_followups' => $todayFollowups,
            'upcoming_followups' => $upcomingFollowups,
            'week' => $this->getEmployeeWeek($followups, $live),
            'recent_leads' => $this->getRecentLeads($user, $open),
        ];
    }

    private function followupRow(Followup $followup, $now): array
    {
        $lead = $followup->lead;
        $date = $followup->followup_date;
        $state = match (true) {
            $followup->status === 'completed' => 'done',
            $date->lt($now) => 'overdue',
            default => 'pending',
        };

        return [
            'title' => $followup->title ?: 'Follow-up',
            'lead_title' => $lead->title,
            'contact' => $lead->contact?->name,
            'pipeline' => $lead->pipeline?->name,
            'type' => $followup->type,
            'time' => $date->format('h:i A'),
            'date' => $date->toDateString(),
            'state' => $state,
            'url' => route('admin.pipelines.index', [
                'pipeline_id' => $lead->pipeline_id,
                'lead_id' => $lead->id,
                'open_tab' => 'upcoming',
            ]),
        ];
    }

    /**
     * Follow-ups scheduled for each day of this week, and how many of them
     * are done. Scheduled = done + still open, so the totals add up.
     */
    private function getEmployeeWeek(callable $followups, array $live): array
    {
        $start = now()->startOfWeek();
        $counts = $followups()
            ->whereBetween('followup_date', [$start, $start->copy()->endOfWeek()])
            ->whereIn('status', $live)
            ->selectRaw("DATE(followup_date) as day, COUNT(*) as total, SUM(status = 'completed') as done")
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $days = collect(range(0, 6))->map(fn ($offset) => $start->copy()->addDays($offset));
        $scheduled = $days->map(fn ($day) => (int) ($counts[$day->toDateString()]->total ?? 0));
        $completed = $days->map(fn ($day) => (int) ($counts[$day->toDateString()]->done ?? 0));

        return [
            'labels' => $days->map(fn ($day) => $day->format('D'))->all(),
            'scheduled' => $scheduled->all(),
            'completed' => $completed->all(),
            'total_scheduled' => $scheduled->sum(),
            'total_completed' => $completed->sum(),
        ];
    }

    /**
     * The employee's most recently touched open leads, each with its next
     * open follow-up. The next follow-up is looked up for just these few
     * leads afterwards, rather than computed for every lead to sort on.
     */
    private function getRecentLeads($user, array $open)
    {
        $leads = Lead::visibleTo($user)
            ->where('status', 'open')
            ->with(['contact', 'pipeline', 'stage'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $nextFollowups = Followup::whereIn('lead_id', $leads->modelKeys())
            ->whereIn('status', $open)
            ->selectRaw('lead_id, MIN(followup_date) as next_at')
            ->groupBy('lead_id')
            ->pluck('next_at', 'lead_id');

        return $leads->map(function ($lead) use ($nextFollowups) {
            $nextAt = isset($nextFollowups[$lead->id]) ? Carbon::parse($nextFollowups[$lead->id]) : null;

            return [
                'title' => $lead->title,
                'contact' => $lead->contact?->name,
                'pipeline' => $lead->pipeline?->name,
                'stage' => $lead->stage?->name,
                'priority' => $lead->priority,
                'next_at' => $nextAt,
                'url' => route('admin.pipelines.index', [
                    'pipeline_id' => $lead->pipeline_id,
                    'lead_id' => $lead->id,
                    'open_tab' => 'timeline',
                ]),
            ];
        });
    }

    /**
     * Lead counts per stage for the overview donut, built from the company's
     * own stages: one view across every pipeline (stages matched by name, in
     * the master pipeline's order) and one per pipeline in its stage order.
     * A master pipeline's stage also counts the leads in the sub-pipeline
     * stages linked to it, the same as its board column does.
     */
    private function getPipelineOverview($user): array
    {
        $pipelines = Pipeline::visibleTo($user)
            ->with(['stages' => fn ($query) => $query->orderBy('position')->orderBy('id')])
            ->orderByDesc('is_master')
            ->orderBy('id')
            ->get();
        $leadCounts = Lead::visibleTo($user)
            ->whereNotNull('stage_id')
            ->groupBy('stage_id')
            ->selectRaw('stage_id, COUNT(*) as total')
            ->pluck('total', 'stage_id');
        $stages = $pipelines->pluck('stages')->flatten();
        $childStageIds = $stages->whereNotNull('master_stage_id')->groupBy('master_stage_id')->map->pluck('id');
        $countFor = fn ($stageIds) => (int) collect($stageIds)->sum(fn ($id) => $leadCounts[$id] ?? 0);

        $byName = [];
        foreach ($stages as $stage) {
            $key = mb_strtoupper(trim($stage->name));
            $byName[$key] ??= ['name' => $stage->name, 'count' => 0];
            $byName[$key]['count'] += $countFor([$stage->id]);
        }

        $options = [['key' => 'all', 'label' => 'All pipelines'] + $this->overviewSlices(array_values($byName))];
        foreach ($pipelines as $pipeline) {
            $options[] = ['key' => (string) $pipeline->id, 'label' => $pipeline->name] + $this->overviewSlices(
                $pipeline->stages->map(fn ($stage) => [
                    'name' => $stage->name,
                    'count' => $countFor($pipeline->is_master
                        ? collect([$stage->id])->merge($childStageIds->get($stage->id, []))
                        : [$stage->id]),
                ])->all()
            );
        }

        return $options;
    }

    /**
     * Colours and percentages for one donut. Past twelve stages the smallest
     * are folded into "Other stages" so the legend stays readable; the rest
     * keep their stage order.
     */
    private function overviewSlices(array $rows): array
    {
        $maxSlices = 12;
        if (count($rows) > $maxSlices) {
            $keep = collect($rows)->sortByDesc('count')->keys()->take($maxSlices - 1)->all();
            $rest = collect($rows)->except($keep);
            $rows = collect($rows)->only($keep)->values()
                ->push(['name' => 'Other stages', 'count' => $rest->sum('count')])
                ->all();
        }

        $colors = [
            '#5955D1',
            '#22C55E',
            '#F59E0B',
            '#EF4444',
            '#14B8A6',
            '#8B5CF6',
            '#06B6D4',
            '#84CC16',
            '#F97316',
            '#EC4899',
            '#64748B',
            '#0EA5E9',
        ];

        $total = (int) array_sum(array_column($rows, 'count'));
        $stages = collect($rows)->values()->map(fn ($row, $index) => [
            'name' => $row['name'],
            'count' => (int) $row['count'],
            'percentage' => $total > 0 ? round(($row['count'] / $total) * 100) : 0,
            'color' => $colors[$index % count($colors)],
        ])->all();

        return [
            'total' => $total,
            'stages' => $stages,
        ];
    }

    private function getLeadActivityChartData($user): array
    {
        $ranges = [
            'day' => [
                'labels' => collect(range(0, 23))->map(fn ($hour) => sprintf('%02d:00', $hour))->all(),
                'keys' => range(0, 23),
                'start' => now()->startOfDay(),
                'end' => now()->endOfDay(),
                'lead_bucket' => 'HOUR(created_at)',
                'followup_bucket' => 'HOUR(completed_at)',
            ],
            'week' => [
                'labels' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                'keys' => range(1, 7),
                'start' => now()->startOfWeek(),
                'end' => now()->endOfWeek(),
                'lead_bucket' => 'DAYOFWEEK(created_at)',
                'followup_bucket' => 'DAYOFWEEK(completed_at)',
                'key_map' => [2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5, 7 => 6, 1 => 7],
            ],
            'month' => [
                'labels' => collect(range(1, now()->daysInMonth))->map(fn ($day) => (string) $day)->all(),
                'keys' => range(1, now()->daysInMonth),
                'start' => now()->startOfMonth(),
                'end' => now()->endOfMonth(),
                'lead_bucket' => 'DAY(created_at)',
                'followup_bucket' => 'DAY(completed_at)',
            ],
            'year' => [
                'labels' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                'keys' => range(1, 12),
                'start' => now()->startOfYear(),
                'end' => now()->endOfYear(),
                'lead_bucket' => 'MONTH(created_at)',
                'followup_bucket' => 'MONTH(completed_at)',
            ],
        ];

        return collect($ranges)->map(function (array $range) use ($user) {
            $leadCounts = $this->bucketedLeadCounts($user, $range);
            $callFollowupCounts = $this->bucketedFollowupCounts($user, $range, 'call');
            $whatsappFollowupCounts = $this->bucketedFollowupCounts($user, $range, 'whatsapp');

            return [
                'labels' => $range['labels'],
                'series' => [
                    'totalLeads' => $this->seriesForKeys($range['keys'], $leadCounts),
                    'callFollowups' => $this->seriesForKeys($range['keys'], $callFollowupCounts),
                    'whatsappFollowups' => $this->seriesForKeys($range['keys'], $whatsappFollowupCounts),
                ],
            ];
        })->all();
    }

    private function bucketedLeadCounts($user, array $range)
    {
        return Lead::visibleTo($user)
            ->whereBetween('created_at', [$range['start'], $range['end']])
            ->selectRaw($range['lead_bucket'].' as bucket, COUNT(*) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket')
            ->mapWithKeys(function ($total, $bucket) use ($range) {
                $key = $range['key_map'][$bucket] ?? (int) $bucket;

                return [$key => (int) $total];
            });
    }

    private function bucketedFollowupCounts($user, array $range, string $type)
    {
        return Followup::where('type', $type)
            ->where('status', 'completed')
            ->whereBetween('completed_at', [$range['start'], $range['end']])
            ->whereHas('lead', fn ($query) => $query->visibleTo($user))
            ->selectRaw($range['followup_bucket'].' as bucket, COUNT(*) as total')
            ->groupBy('bucket')
            ->pluck('total', 'bucket')
            ->mapWithKeys(function ($total, $bucket) use ($range) {
                $key = $range['key_map'][$bucket] ?? (int) $bucket;

                return [$key => (int) $total];
            });
    }

    private function seriesForKeys(array $keys, $counts): array
    {
        return collect($keys)->map(fn ($key) => (int) ($counts[$key] ?? 0))->all();
    }

    private function getCallStats($start, $end, int $adminId, ?int $userId = null): array
    {
        $rows = DB::table('lead_histories')
            ->join('leads', 'leads.id', '=', 'lead_histories.lead_id')
            ->whereIn('lead_histories.action', ['call_answered', 'call_missed', 'incoming_missed'])
            ->where('leads.admin_id', $adminId)
            ->when($userId, fn ($query) => $query->where('lead_histories.user_id', $userId))
            ->whereBetween('lead_histories.created_at', [$start, $end])
            ->select([
                'lead_histories.action',
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(lead_histories.meta, '$.call_type')) as call_type"),
                DB::raw("CAST(COALESCE(JSON_EXTRACT(lead_histories.meta, '$.call_duration'), 0) AS UNSIGNED) as duration"),
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(lead_histories.meta, '$.customer_number')) as customer_number"),
            ])
            ->get();

        $incoming = $rows->filter(fn ($r) => $r->call_type === 'incoming');
        $outgoing = $rows->filter(fn ($r) => $r->call_type === 'outgoing');
        $totalDuration = $rows->sum('duration');

        return [
            'total_calls' => $rows->count(),
            'call_duration' => (int) $totalDuration,
            'incoming' => $incoming->count(),
            'incoming_duration' => (int) $incoming->sum('duration'),
            'outgoing' => $outgoing->count(),
            'outgoing_duration' => (int) $outgoing->sum('duration'),
            'missed' => $rows->filter(fn ($r) => $r->action === 'call_missed')->count(),
            'incoming_missed' => $rows->filter(fn ($r) => $r->action === 'incoming_missed')->count(),
            'connected' => $rows->where('action', 'call_answered')->count(),
            'unique_clients' => $rows->pluck('customer_number')->filter()->unique()->count(),
        ];
    }
}
