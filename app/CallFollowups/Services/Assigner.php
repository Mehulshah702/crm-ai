<?php

namespace App\CallFollowups\Services;

use App\CallFollowups\Models\CallFollowupPin;
use App\CallFollowups\Models\CallFollowupSetting;
use App\Models\Followup;
use App\Models\FollowupReport;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who should make a call follow-up. The first step that finds an eligible person wins:
 *
 *   1. a manager's pin on this customer;
 *   2. the lead's owner;
 *   3. a person with history with this customer (calls that connected, follow-up reports,
 *      earlier leads of the same contact);
 *   4. for a new customer, the best score among the people responsible for the lead's pipeline,
 *      then people who have worked this stage, then everyone in the company.
 *
 * "Eligible" means in the company, not marked away and under the cap of open follow-ups. The
 * answer always comes with a plain reason, which is stored on the follow-up and shown in
 * SetuCRM and Telecaller. docs/call-followups.md.
 */
class Assigner
{
    public const WINDOW_DAYS = 90;

    public function pick(Lead $lead, CallFollowupSetting $s): Assignment
    {
        $adminId = (int) $lead->admin_id;
        $people = $this->people($adminId);
        if ($people->isEmpty()) {
            return Assignment::nobody('There is nobody in the company to assign to.');
        }
        $open = $this->openToday($people->keys()->all());
        $eligible = fn (int $id) => $people->has($id) && ! $s->isAway($id) && ($open[$id] ?? 0) < $s->rep_cap;

        // 1. A manager's pin wins, even over the cap.
        $pin = $lead->contact_id
            ? CallFollowupPin::where('admin_id', $adminId)->where('contact_id', $lead->contact_id)->value('user_id')
            : null;
        if ($pin && $people->has((int) $pin)) {
            return new Assignment((int) $pin, 'Pinned to '.$people[$pin]->name.' by a manager.', 'manager');
        }

        // Assignment switched off: the lead's owner, or nobody.
        if (! $s->assign_enabled) {
            $owner = (int) $lead->assigned_to;

            return $owner && $people->has($owner)
                ? new Assignment($owner, 'Lead owner.', 'owner')
                : Assignment::nobody('Automatic assignment is off and the lead has no owner.');
        }

        // 2. The lead's owner.
        $owner = (int) $lead->assigned_to;
        if ($owner && $eligible($owner)) {
            return new Assignment($owner, 'Lead owner, '.$people[$owner]->name.'.', 'owner');
        }
        $ownerNote = $owner && $people->has($owner)
            ? ($s->isAway($owner) ? $people[$owner]->name.' (owner) is away. ' : $people[$owner]->name.' (owner) has too many open follow-ups. ')
            : '';

        // 3. History with this customer.
        if ($s->use_history && ($history = $this->history($lead, $s, $eligible, $people))) {
            return new Assignment($history['user_id'], $ownerNote.$history['reason'], 'auto');
        }

        // 4. New customer: the best score.
        foreach ($this->pools($lead, $adminId) as $scope => $ids) {
            $ids = array_values(array_filter($ids, $eligible));
            if (! $ids) {
                continue;
            }
            $best = $this->best($lead, $s, $ids, $people, $open, $scope);
            if ($best) {
                return new Assignment($best['user_id'], $ownerNote.$best['reason'], 'auto');
            }
        }

        return Assignment::nobody($ownerNote.'Nobody is available: everyone is away or at their limit.');
    }

    /** The company's people who can take a call: its users, never the super admin. id => User */
    public function people(int $adminId): Collection
    {
        return User::where(fn ($q) => $q->where('admin_id', $adminId)->orWhere('id', $adminId))
            ->where(fn ($q) => $q->whereNull('is_super_admin')->orWhere('is_super_admin', false))
            ->orderBy('id')->get(['id', 'name', 'admin_id', 'phone'])
            ->keyBy('id')
            // The company owner takes calls only when they are the only person there is.
            ->pipe(fn (Collection $all) => $all->count() > 1 ? $all->reject(fn ($u) => (int) $u->id === $adminId) : $all);
    }

    /** Open follow-ups per person: due today or overdue. */
    public function openToday(array $userIds): array
    {
        if (! $userIds) {
            return [];
        }

        return Followup::whereIn('assigned_to', $userIds)->open()
            ->where('followup_date', '<=', now()->endOfDay())
            ->groupBy('assigned_to')
            ->selectRaw('assigned_to, COUNT(*) AS c')
            ->pluck('c', 'assigned_to')->map(fn ($c) => (int) $c)->all();
    }

    // --------------------------------------------------------------------------- customer history

    /**
     * @return array{user_id: int, reason: string}|null
     */
    private function history(Lead $lead, CallFollowupSetting $s, callable $eligible, Collection $people): ?array
    {
        $since = now()->subDays(max(1, (int) $s->history_days));
        $score = [];   // user id => [score, last activity, calls]

        $bump = function (int $uid, int $points, $at, int $calls = 0) use (&$score) {
            $at = $at ? \Illuminate\Support\Carbon::parse($at) : null;
            $row = $score[$uid] ?? ['score' => 0, 'last' => null, 'calls' => 0];
            $row['score'] += $points;
            $row['calls'] += $calls;
            if ($at && (! $row['last'] || $at > $row['last'])) {
                $row['last'] = $at;
            }
            $score[$uid] = $row;
        };

        // Calls that connected, by whoever made them.
        LeadHistory::where('lead_id', $lead->id)->where('action', 'call_answered')
            ->whereNotNull('user_id')->where('created_at', '>=', $since)
            ->get(['user_id', 'created_at'])
            ->each(fn ($h) => $bump((int) $h->user_id, 3, $h->created_at, 1));

        // Follow-up reports written about this lead.
        FollowupReport::where('lead_id', $lead->id)->whereNotNull('created_by')->whereNotNull('outcome_type')
            ->where('reported_at', '>=', $since)
            ->get(['created_by', 'reported_at'])
            ->each(fn ($r) => $bump((int) $r->created_by, 1, $r->reported_at));

        // Earlier leads of the same contact (closed, deleted or in another pipeline).
        if ($lead->contact_id) {
            Lead::withTrashed()->withoutGlobalScopes()
                ->where('contact_id', $lead->contact_id)->where('id', '!=', $lead->id)->whereNotNull('assigned_to')
                ->get(['assigned_to', 'updated_at'])
                ->each(fn ($l) => $bump((int) $l->assigned_to, 2, $l->updated_at));
        }

        $score = array_filter($score, fn ($row, $uid) => $eligible((int) $uid), ARRAY_FILTER_USE_BOTH);
        if (! $score) {
            return null;
        }
        uasort($score, fn ($a, $b) => [$b['score'], (string) $b['last']] <=> [$a['score'], (string) $a['last']]);
        $uid = (int) array_key_first($score);
        $top = $score[$uid];

        $reason = $top['calls'] > 0
            ? 'Spoke with this customer '.$top['calls'].' time'.($top['calls'] === 1 ? '' : 's').($top['last'] ? ', last on '.$top['last']->timezone(config('app.timezone'))->format('j M') : '').'.'
            : 'Handled this customer before'.($top['last'] ? ' (last on '.$top['last']->timezone(config('app.timezone'))->format('j M').')' : '').'.';

        return ['user_id' => $uid, 'reason' => $reason];
    }

    // ------------------------------------------------------------------------- new customer: score

    /** Candidate pools, narrowest first: the pipeline's people, people who worked the stage, the company. */
    private function pools(Lead $lead, int $adminId): array
    {
        $pools = [];
        if ($lead->pipeline_id) {
            $pools['pipeline'] = DB::table('pipeline_responsibles')->where('pipeline_id', $lead->pipeline_id)
                ->whereNotNull('responsible_id')->pluck('responsible_id')->map(fn ($i) => (int) $i)->all();
        }
        if ($lead->stage_id) {
            $stage = PiplelineStages::find($lead->stage_id);
            $stageIds = array_filter([(int) $lead->stage_id, (int) ($stage?->master_stage_id ?? 0)]);
            $pools['stage'] = Lead::withoutGlobalScopes()->where('admin_id', $adminId)->whereIn('stage_id', $stageIds)
                ->whereNotNull('assigned_to')->distinct()->pluck('assigned_to')->map(fn ($i) => (int) $i)->all();
        }
        $pools['company'] = $this->people($adminId)->keys()->map(fn ($i) => (int) $i)->all();

        return $pools;
    }

    /**
     * @param  int[]  $ids eligible people
     * @return array{user_id: int, reason: string}|null
     */
    private function best(Lead $lead, CallFollowupSetting $s, array $ids, Collection $people, array $open, string $scope): ?array
    {
        $since = now()->subDays(self::WINDOW_DAYS);
        $w = $s->normalisedWeights();

        // Calls that connected against calls that did not, per person.
        $calls = LeadHistory::whereIn('user_id', $ids)->whereIn('action', ['call_answered', 'call_missed'])
            ->where('created_at', '>=', $since)
            ->groupBy('user_id', 'action')->selectRaw('user_id, action, COUNT(*) AS c')->get();
        $answered = $calls->where('action', 'call_answered')->pluck('c', 'user_id');
        $missed = $calls->where('action', 'call_missed')->pluck('c', 'user_id');

        // Leads won against leads lost, per person, in the lead's pipeline.
        $closed = Lead::withoutGlobalScopes()->whereIn('assigned_to', $ids)->whereIn('status', ['won', 'lost'])
            ->where('updated_at', '>=', $since)
            ->when($lead->pipeline_id, fn ($q) => $q->where('pipeline_id', $lead->pipeline_id))
            ->groupBy('assigned_to', 'status')->selectRaw('assigned_to, status, COUNT(*) AS c')->get();
        $won = $closed->where('status', 'won')->pluck('c', 'assigned_to');
        $lost = $closed->where('status', 'lost')->pluck('c', 'assigned_to');

        // A person with a few calls must not top the list on luck: pull each rate towards the group's.
        $priorCall = $this->rate($answered->sum(), $missed->sum(), 0.5, 0);
        $priorWin = $this->rate($won->sum(), $lost->sum(), 0.5, 0);

        // Anyone who did anything in SetuCRM in the last day counts as around.
        $active = LeadHistory::whereIn('user_id', $ids)->where('created_at', '>=', now()->subDay())
            ->distinct()->pluck('user_id')->flip();

        // Hours since each person's last automatic assignment.
        $lastAuto = Followup::whereIn('assigned_to', $ids)->where('assigned_by', 'auto')
            ->groupBy('assigned_to')->selectRaw('assigned_to, MAX(created_at) AS at')->pluck('at', 'assigned_to');

        $best = null;
        foreach ($ids as $id) {
            $connect = $this->rate((int) ($answered[$id] ?? 0), (int) ($missed[$id] ?? 0), $priorCall, 10);
            $win = $this->rate((int) ($won[$id] ?? 0), (int) ($lost[$id] ?? 0), $priorWin, 5);
            $perf = 0.6 * $connect + 0.4 * $win;
            $load = 1 - min(1, ($open[$id] ?? 0) / max(1, (int) $s->rep_cap));
            $avail = isset($active[$id]) ? 1.0 : 0.4;
            $fair = isset($lastAuto[$id]) ? min(1, now()->diffInHours(\Illuminate\Support\Carbon::parse($lastAuto[$id])) / 24) : 1.0;

            $total = 100 * ($w['performance'] * $perf + $w['workload'] * $load + $w['availability'] * $avail + $w['fairness'] * $fair);
            if (! $best || $total > $best['score'] + 1e-9) {
                $best = ['user_id' => (int) $id, 'score' => $total, 'connect' => $connect, 'open' => (int) ($open[$id] ?? 0)];
            }
        }
        if (! $best) {
            return null;
        }

        $place = match ($scope) {
            'pipeline' => 'in '.($lead->pipeline?->name ?? 'this pipeline'),
            'stage' => 'among people who worked this stage',
            default => 'in the company',
        };

        return [
            'user_id' => $best['user_id'],
            'reason' => 'New customer. Best fit '.$place.': '.$people[$best['user_id']]->name.', score '.round($best['score'])
                .'/100 ('.round($best['connect'] * 100).'% of calls answered, '.$best['open'].' open today).',
        ];
    }

    /** successes / (successes + failures), pulled towards $prior by $strength imaginary results. */
    private function rate(int|float $success, int|float $failure, float $prior, int $strength): float
    {
        $n = $success + $failure;

        return $n + $strength > 0 ? ($success + $prior * $strength) / ($n + $strength) : $prior;
    }
}
