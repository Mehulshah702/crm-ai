<?php

namespace App\Jobs;

use App\BulkGate\Origin;
use App\Models\Followup;
use App\Observers\FollowupWebhookObserver;
use App\Models\Lead;
use App\Models\Pipeline;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Nightly follow-up status maintenance.
 *
 * Rules (executed in order):
 *   1. Any open follow-up whose date has already passed (i.e. was due
 *      yesterday or earlier and never completed) becomes `missed`, and a
 *      fresh `pending` follow-up is created for the next day with
 *      parent_followup_id pointing back at the missed one. "Open" is
 *      `in_progress` and also `pending`: a pending follow-up with a past date
 *      is one whose day came while this job did not run (or that was booked
 *      for a past time). Left alone it would sit in `pending` for ever, in no
 *      list, because every list looks at today or at `in_progress`.
 *   2. Any `pending` follow-up whose date is today becomes `in_progress`.
 *
 * Order matters: step 1 runs first so that today's `pending` rows are not
 * prematurely shifted to in_progress and then immediately to missed.
 *
 * Follow-ups belonging to a paused pipeline are exempt from both rules. That
 * is the whole of vacation mode as far as this job is concerned: a frozen
 * follow-up keeps its date and its status, so it neither accumulates `missed`
 * rows nor spawns a replacement every single night of someone's holiday.
 *
 * Webhooks: step 1 can mark thousands of follow-ups missed in one go (18,000 on 1 Dec 2026). It runs as
 * one bulk batch ("followups-nightly-YYYY-MM-DD"), so every webhook it causes goes to the bulk lane and
 * never delays live WhatsApp events (App\Services\Webhooks\WebhookLanes), and follow-ups booked by the
 * built-in auto rules get no followup.missed webhook of their own at all (FollowupWebhookObserver).
 */
class ProcessFollowupStatuses implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): array
    {
        $today = Carbon::today();

        $missedCount      = 0;
        $newFollowupCount = 0;
        $inProgressCount  = 0;

        $pausedPipelineIds = Pipeline::pausedIds();

        // 1. Past-due open (in_progress or stuck pending) follow-ups → missed (+ create today's pending child)
        //
        // chunkById, not chunk: the callback moves rows out of the open statuses,
        // which are the statuses this very query filters on. Paging by offset over
        // a result set that shrinks underneath you skips a chunk's worth of
        // rows on every page boundary, so with plain chunk() some past-due
        // follow-ups were silently left behind each night. Keying off the id
        // makes the walk independent of the rows already handled.
        FollowupWebhookObserver::quietBuiltInMissed(true);
        try {
            Origin::run(Origin::SYSTEM, 'followups-nightly-'.$today->toDateString(), function () use ($today, $pausedPipelineIds, &$missedCount, &$newFollowupCount) {
                $this->markMissed($today, $pausedPipelineIds, $missedCount, $newFollowupCount);
            });
        } finally {
            FollowupWebhookObserver::quietBuiltInMissed(false);
        }

        // 2. Today's pending follow-ups → in_progress
        // This will include the newly created ones from step 1
        $inProgressCount = $this->exemptPaused(
            Followup::where('status', 'pending')->whereDate('followup_date', $today),
            $pausedPipelineIds
        )->update(['status' => 'in_progress']);

        $summary = [
            'missed'              => $missedCount,
            'new_followups'       => $newFollowupCount,
            'promoted_to_active'  => $inProgressCount,
            'paused_pipelines'    => count($pausedPipelineIds),
        ];

        Log::info('ProcessFollowupStatuses ran', $summary);

        return $summary;
    }

    /** Step 1 (see the class comment). */
    private function markMissed(Carbon $today, array $pausedPipelineIds, int &$missedCount, int &$newFollowupCount): void
    {
        $this->exemptPaused(
            Followup::whereIn('status', Followup::OPEN)->whereDate('followup_date', '<', $today),
            $pausedPipelineIds
        )->chunkById(100, function ($followups) use ($today, &$missedCount, &$newFollowupCount) {
            DB::transaction(function () use ($followups, $today, &$missedCount, &$newFollowupCount) {
                foreach ($followups as $followup) {
                    $followup->update(['status' => 'missed']);
                    $missedCount++;

                    // Follow-ups are added by the AI only for now: a missed one is not re-booked
                    // for today (config/features.php → FOLLOWUPS_AI_ONLY).
                    if (! \App\Support\AiContext::followupChangesAllowed()) {
                        continue;
                    }

                    // Reschedule for "today" (the current day processing) instead of tomorrow
                    $nextDate = $today->copy()->setTimeFromTimeString(
                        Carbon::parse($followup->followup_date)->format('H:i:s')
                    );

                    Followup::create([
                        'lead_id'            => $followup->lead_id,
                        'stage_id'           => $followup->stage_id,
                        'type'               => $followup->type,
                        'followup_date'      => $nextDate,
                        'title'              => $followup->title,
                        'description'        => $followup->description,
                        'ai_notes'           => $followup->ai_notes,
                        'link'               => $followup->link,
                        'priority'           => $followup->priority,
                        'status'             => 'pending',
                        'parent_followup_id' => $followup->id,
                        'created_by'         => $followup->created_by,
                    ] + $followup->carriedOver());   // same person, same source, same attempt
                    $newFollowupCount++;
                }
            });
        });
    }

    /**
     * Exclude follow-ups whose lead sits in a paused pipeline.
     *
     * A subquery over the paused pipelines' leads rather than whereHas('lead'):
     * whereHas would join `leads` and so quietly start honouring the soft-delete
     * scope, dropping the follow-ups of trashed leads from a sweep that has
     * always processed them. Narrowing by pipeline id keeps this job's reach
     * exactly what it was, minus the pipelines actually on holiday — and when
     * nothing is paused, which is the normal case, it adds no clause at all.
     */
    private function exemptPaused($query, array $pausedPipelineIds)
    {
        if (empty($pausedPipelineIds)) {
            return $query;
        }

        return $query->whereNotIn('lead_id', Lead::withTrashed()
            ->whereIn('pipeline_id', $pausedPipelineIds)
            ->select('id'));
    }
}
