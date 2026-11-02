<?php

namespace App\SetuPro\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Numbers behind the Insights page, the daily nudges and the AI coach. */
class Insights
{
    private static function openLeads(int $adminId, ?int $userId)
    {
        return DB::table('leads')->where('leads.admin_id', $adminId)->whereNull('leads.deleted_at')->where('leads.status', 'open')
            ->when($userId, fn ($q) => $q->where('leads.assigned_to', $userId));
    }

    public static function forUser(int $adminId, int $userId): array
    {
        $staleDays = Pro::staleDays($adminId);
        $now = now();
        $leadIds = self::openLeads($adminId, $userId)->pluck('leads.id');
        $all = DB::table('leads')->where('admin_id', $adminId)->whereNull('deleted_at')->where('assigned_to', $userId);

        $overdue = DB::table('lead_reminders')->whereIn('lead_id', $leadIds)->where('status', 'pending')->where('remind_at', '<', $now)->count()
            + DB::table('followups')->whereIn('lead_id', $leadIds)->whereIn('status', ['pending', 'in_progress', 'rescheduled'])->where('followup_date', '<', $now->copy()->startOfDay())->count();
        $today = DB::table('lead_reminders')->whereIn('lead_id', $leadIds)->where('status', 'pending')->whereBetween('remind_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])->count()
            + DB::table('followups')->whereIn('lead_id', $leadIds)->whereIn('status', ['pending', 'in_progress', 'rescheduled'])->whereBetween('followup_date', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])->count();
        $unanswered = 0;
        if (Schema::hasTable('walite_chats')) {
            $unanswered = DB::table('walite_chats')->join('walite_accounts', 'walite_accounts.id', '=', 'walite_chats.account_id')
                ->where('walite_accounts.admin_id', $adminId)->where('walite_accounts.user_id', $userId)->where('walite_chats.unread_count', '>', 0)->count();
        }
        $calls = DB::table('setu_calls')->where('admin_id', $adminId)->where('user_id', $userId)->where('started_at', '>=', $now->copy()->subDays(7));

        return [
            'user_id' => $userId, 'name' => Pro::userName($userId),
            'open' => $leadIds->count(),
            'open_value' => (float) self::openLeads($adminId, $userId)->sum('leads.value'),
            'stale' => self::openLeads($adminId, $userId)->where('leads.last_activity_at', '<', $now->copy()->subDays($staleDays))->count(),
            'touched_7d' => self::openLeads($adminId, $userId)->where('leads.last_activity_at', '>=', $now->copy()->subDays(7))->count(),
            'new_7d' => (clone $all)->where('created_at', '>=', $now->copy()->subDays(7))->count(),
            'won_30d' => (clone $all)->where('status', 'won')->where('updated_at', '>=', $now->copy()->subDays(30))->count(),
            'lost_30d' => (clone $all)->where('status', 'lost')->where('updated_at', '>=', $now->copy()->subDays(30))->count(),
            'overdue_tasks' => $overdue, 'today_tasks' => $today, 'unanswered_chats' => $unanswered,
            'calls_7d' => (clone $calls)->count(), 'talk_min_7d' => (int) round((clone $calls)->sum('duration_sec') / 60),
            'missed_calls_7d' => (clone $calls)->where('status', 'missed')->count(),
        ];
    }

    public static function team(int $adminId): array
    {
        $users = DB::table('users')->where(fn ($q) => $q->where('admin_id', $adminId)->orWhere('id', $adminId))->orderBy('name')->pluck('id');

        return $users->map(fn ($id) => self::forUser($adminId, (int) $id))->all();
    }

    /** Open leads nobody touched for $days+ days, oldest first, with their last event. */
    public static function staleLeads(int $adminId, ?int $userId, int $limit = 15, ?int $days = null): array
    {
        $days = $days ?? Pro::staleDays($adminId);
        $rows = self::openLeads($adminId, $userId)->where('leads.last_activity_at', '<', now()->subDays($days))
            ->leftJoin('pipleline_stages as st', 'st.id', '=', 'leads.stage_id')
            ->orderByRaw("FIELD(leads.priority, 'urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low')")
            ->orderBy('leads.last_activity_at')->limit($limit)
            ->get(['leads.id', 'leads.title', 'leads.assigned_to', 'leads.last_activity_at', 'leads.value', 'leads.priority', 'st.name as stage']);
        $last = DB::table('lead_histories')->whereIn('lead_id', $rows->pluck('id'))
            ->whereIn('id', DB::table('lead_histories')->whereIn('lead_id', $rows->pluck('id'))->groupBy('lead_id')->selectRaw('MAX(id)'))
            ->pluck('description', 'lead_id');

        return $rows->map(fn ($r) => [
            'id' => $r->id, 'title' => $r->title, 'owner' => Pro::userName($r->assigned_to), 'owner_id' => $r->assigned_to, 'stage' => $r->stage,
            'priority' => $r->priority, 'value' => $r->value,
            'days' => (int) Carbon::parse($r->last_activity_at)->diffInDays(now()),
            'last' => mb_substr((string) ($last[$r->id] ?? ''), 0, 160), 'url' => Pro::leadUrl($r->id),
        ])->all();
    }

    /** Per-stage counts for one user's (or the company's) open leads. */
    public static function funnel(int $adminId, ?int $userId): array
    {
        return self::openLeads($adminId, $userId)->join('pipleline_stages as st', 'st.id', '=', 'leads.stage_id')
            ->join('pipelines', 'pipelines.id', '=', 'leads.pipeline_id')
            ->groupBy('pipelines.name', 'st.name', 'st.position')->orderBy('pipelines.name')->orderBy('st.position')
            ->selectRaw('pipelines.name as pipeline, st.name as stage, COUNT(*) as n, SUM(COALESCE(leads.value,0)) as value')->get()->map(fn ($r) => (array) $r)->all();
    }
}
