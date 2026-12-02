<?php

namespace App\Services;

use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadReminder;
use App\Models\Pipeline;
use App\Models\PipelineVacation;
use App\Models\PiplelineStages;
use App\Models\StageFollowupSetting;
use App\Traits\FollowupAutomation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Vacation mode: freezing and thawing a pipeline's follow-up work.
 *
 * While a pipeline is paused two things stop happening to it — the nightly
 * sweep skips its follow-ups (so nothing rolls into `missed` and nothing is
 * re-cloned each night), and leads entering a stage get no follow-up ladder
 * built. Both of those are guards elsewhere reading `pipelines.is_paused`;
 * this service owns turning that flag on and off, and owns the one genuinely
 * intricate part of the feature: putting the pipeline back on its feet.
 *
 * Resuming does three things, in one transaction:
 *
 *   1. Moves every live follow-up (and pending reminder) forward by however
 *      many whole days the vacation ran, so the spacing a template author
 *      designed — call today, WhatsApp in three days, call in six — survives
 *      the break instead of collapsing into one overdue pile on day one.
 *   2. Builds ladders for the leads that arrived while the pipeline was
 *      paused and were deliberately left bare.
 *   3. Closes the vacation row, stamping how far things moved.
 *
 * Step 3 is what makes the whole thing safe to submit twice: the shift is
 * driven off the open vacation row, and a resume that finds no open row does
 * nothing at all.
 */
class PipelineVacationService
{
    use FollowupAutomation;

    /** Follow-up statuses that represent outstanding work, and so move with a vacation. */
    private const LIVE_STATUSES = ['pending', 'in_progress'];

    /**
     * Put a pipeline into vacation mode.
     *
     * @throws \RuntimeException when the pipeline may not take a vacation.
     */
    public function pause(Pipeline $pipeline, ?int $userId = null, ?string $note = null): PipelineVacation
    {
        if (! $pipeline->canTakeVacation()) {
            throw new \RuntimeException('The master pipeline cannot be put into vacation mode.');
        }

        return DB::transaction(function () use ($pipeline, $userId, $note) {
            $pipeline = Pipeline::whereKey($pipeline->id)->lockForUpdate()->firstOrFail();

            // Already paused — hand back the open row rather than opening a
            // second one, which would make the resume shift ambiguous.
            if ($existing = $pipeline->currentVacation()) {
                return $existing;
            }

            $vacation = PipelineVacation::create([
                'pipeline_id' => $pipeline->id,
                'paused_at'   => now(),
                'paused_by'   => $userId,
                'note'        => $note,
            ]);

            $pipeline->update(['is_paused' => true]);

            Log::info("PipelineVacation: pipeline #{$pipeline->id} paused", [
                'vacation_id' => $vacation->id,
                'paused_by'   => $userId,
            ]);

            return $vacation;
        });
    }

    /**
     * End vacation mode and put the pipeline's follow-up work back in motion.
     *
     * @return array{days:int, followups_shifted:int, reminders_shifted:int, leads_backfilled:int}
     */
    public function resume(Pipeline $pipeline, ?int $userId = null): array
    {
        return DB::transaction(function () use ($pipeline, $userId) {
            $pipeline = Pipeline::whereKey($pipeline->id)->lockForUpdate()->firstOrFail();

            $vacation = $pipeline->vacations()->open()->lockForUpdate()->first();

            // No open row means someone else's resume already ran. Clear the
            // flag in case it was left set on its own, but shift nothing —
            // this is the guard that stops a double submit moving every
            // follow-up forward twice.
            if (! $vacation) {
                $pipeline->update(['is_paused' => false]);

                return ['days' => 0, 'followups_shifted' => 0, 'reminders_shifted' => 0, 'leads_backfilled' => 0];
            }

            $days = $vacation->daysElapsed();

            // Lift the flag first so the ladder-building below is not caught by
            // the very guards this service exists to control.
            $pipeline->update(['is_paused' => false]);

            $followupsShifted = $days > 0 ? $this->shiftFollowups($pipeline, $days) : 0;
            $remindersShifted = $days > 0 ? $this->shiftReminders($pipeline, $days) : 0;
            $leadsBackfilled  = $this->backfillLeadsArrivedDuringVacation($pipeline, $vacation);

            $vacation->update([
                'resumed_at'   => now(),
                'resumed_by'   => $userId,
                'shifted_days' => $days,
            ]);

            $summary = [
                'days'              => $days,
                'followups_shifted' => $followupsShifted,
                'reminders_shifted' => $remindersShifted,
                'leads_backfilled'  => $leadsBackfilled,
            ];

            Log::info("PipelineVacation: pipeline #{$pipeline->id} resumed", $summary + [
                'vacation_id' => $vacation->id,
                'resumed_by'  => $userId,
            ]);

            return $summary;
        });
    }

    /**
     * What resuming right now would do, without doing it. Feeds the confirm
     * dialog so the admin sees the size of the move before committing to it.
     *
     * @return array{days:int, followups:int, reminders:int, leads_awaiting_followups:int}
     */
    public function previewResume(Pipeline $pipeline): array
    {
        $vacation = $pipeline->currentVacation();

        if (! $vacation) {
            return ['days' => 0, 'followups' => 0, 'reminders' => 0, 'leads_awaiting_followups' => 0];
        }

        return [
            'days'                     => $vacation->daysElapsed(),
            'followups'                => $this->liveFollowupsQuery($pipeline)->count(),
            'reminders'                => $this->pendingRemindersQuery($pipeline)->count(),
            'leads_awaiting_followups' => $this->leadsArrivedDuringVacationQuery($pipeline, $vacation)->count(),
        ];
    }

    /**
     * What pausing right now would freeze. Feeds the confirm dialog.
     *
     * @return array{followups:int, reminders:int}
     */
    public function previewPause(Pipeline $pipeline): array
    {
        return [
            'followups' => $this->liveFollowupsQuery($pipeline)->count(),
            'reminders' => $this->pendingRemindersQuery($pipeline)->count(),
        ];
    }

    /* ── internals ──────────────────────────────────────────────────────── */

    /**
     * Outstanding follow-ups belonging to this pipeline's leads.
     *
     * Trashed leads are included deliberately: the nightly sweep does not join
     * leads at all and so has always processed their follow-ups, and a lead
     * that gets restored after the vacation should come back with dates that
     * moved along with everything else.
     */
    private function liveFollowupsQuery(Pipeline $pipeline)
    {
        return Followup::whereIn('status', self::LIVE_STATUSES)
            ->whereIn('lead_id', Lead::withTrashed()
                ->where('pipeline_id', $pipeline->id)
                ->select('id'));
    }

    private function pendingRemindersQuery(Pipeline $pipeline)
    {
        return LeadReminder::where('pipeline_id', $pipeline->id)
            ->where('status', 'pending');
    }

    /**
     * Push follow-up dates forward, preserving the time of day and the gaps
     * between steps. One statement — a pipeline can hold tens of thousands of
     * follow-ups and walking them in PHP would be pointless.
     */
    private function shiftFollowups(Pipeline $pipeline, int $days): int
    {
        return $this->liveFollowupsQuery($pipeline)->update([
            'followup_date' => DB::raw('DATE_ADD(`followup_date`, INTERVAL ' . (int) $days . ' DAY)'),
        ]);
    }

    /**
     * Reminders move with the follow-ups. Leaving them behind would fire a
     * pile of "remind me about this lead" pop-ups on the morning someone gets
     * back, for work whose follow-up is now a week out.
     */
    private function shiftReminders(Pipeline $pipeline, int $days): int
    {
        return $this->pendingRemindersQuery($pipeline)->update([
            'remind_at' => DB::raw('DATE_ADD(`remind_at`, INTERVAL ' . (int) $days . ' DAY)'),
        ]);
    }

    /**
     * Leads that landed in the pipeline mid-vacation and were left without a
     * ladder on purpose.
     *
     * Identified by arrival time rather than by tracking state: a lead created
     * after the pause began which still has no outstanding follow-up is, by
     * construction, one the guard skipped. Scoping to arrival time is what
     * keeps this from also re-laddering a long-standing lead whose follow-ups
     * were all legitimately completed before the vacation started.
     */
    private function leadsArrivedDuringVacationQuery(Pipeline $pipeline, PipelineVacation $vacation)
    {
        return Lead::where('pipeline_id', $pipeline->id)
            ->where('created_at', '>=', $vacation->paused_at)
            ->whereDoesntHave('followups', function ($q) {
                $q->whereIn('status', self::LIVE_STATUSES);
            });
    }

    /**
     * Build the ladder those leads should have had, dated from today — the
     * template's day offsets are relative to when work actually starts, and
     * for these leads that is the moment the pipeline came back.
     */
    private function backfillLeadsArrivedDuringVacation(Pipeline $pipeline, PipelineVacation $vacation): int
    {
        $count = 0;

        $this->leadsArrivedDuringVacationQuery($pipeline, $vacation)
            ->chunkById(200, function ($leads) use (&$count) {
                foreach ($leads as $lead) {
                    if ($this->buildLadderForLead($lead)) {
                        $count++;
                    }
                }
            });

        return $count;
    }

    /**
     * Apply a lead's current stage settings to it. Mirrors the lookup in
     * HandleLeadStageChange, including the fall back to the master stage's
     * settings for a child stage in a sub-pipeline.
     */
    private function buildLadderForLead(Lead $lead): bool
    {
        $stage = PiplelineStages::find($lead->stage_id);
        if (! $stage) {
            return false;
        }

        $lookupStageId = $stage->master_stage_id ?: $stage->id;
        $setting = StageFollowupSetting::where('stage_id', $lookupStageId)->first();

        if (! $setting) {
            return false;
        }

        $built = false;

        // Automatic follow-ups are off for now (config/features.php → AUTO_FOLLOWUPS).
        if (! config('features.auto_followups')) {
            return false;
        }

        if ($setting->call_followup_template_id) {
            $this->createFollowupsFromTemplate($lead, 'call', $setting->call_followup_template_id);
            $built = true;
        }

        if ($setting->whatsapp_followup_template_id) {
            $this->createFollowupsFromTemplate($lead, 'whatsapp', $setting->whatsapp_followup_template_id);
            $built = true;
        }

        return $built;
    }
}
