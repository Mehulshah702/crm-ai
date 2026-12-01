<?php

namespace App\Services;

use App\Events\FollowupCompleted;
use App\Models\Followup;
use App\Models\FollowupReport;
use App\Models\LeadHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * When a call on a lead actually connects (answered, duration > 0), today's
 * open call follow-ups for that lead are done: they are completed so the card
 * leaves "Today's Call Follow-ups". A missed / not-answered call changes
 * nothing, so the card stays on the list.
 *
 * Called from:
 *  - LeadHistory (saved with action "call_answered") — Telecaller, Callyzer
 *    and any other source that files a call card on the lead;
 *  - the Setu Pro call log (App\SetuPro\Services\Calls::log).
 */
class CallFollowupAutoCloser
{
    public const OUTCOME = 'Call connected';

    /** Guard so the history row we write ourselves never re-enters. */
    private static bool $running = false;

    /**
     * @return int how many follow-ups were completed
     */
    public static function callConnected(int $leadId, ?Carbon $callAt = null, string $source = 'call', ?int $userId = null): int
    {
        // Follow-ups are managed by the AI only for now (config/features.php → FOLLOWUPS_AI_ONLY).
        if (self::$running || ! \App\Support\AiContext::followupChangesAllowed()) {
            return 0;
        }
        $callAt = $callAt ?: now();
        // Only a call made today closes today's card. An older call synced late
        // says nothing about the follow-up planned for today.
        if (! $callAt->copy()->timezone(config('app.timezone'))->isToday()) {
            return 0;
        }

        self::$running = true;
        try {
            $due = Followup::where('lead_id', $leadId)
                ->where('type', 'call')
                ->whereIn('status', ['pending', 'in_progress'])
                ->whereDate('followup_date', now()->toDateString())
                ->get();

            foreach ($due as $followup) {
                $followup->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);

                FollowupReport::create([
                    'followup_id' => $followup->id,
                    'lead_id' => $leadId,
                    'outcome_type' => self::OUTCOME,
                    'channel' => 'call',
                    'source' => FollowupReport::SOURCE_FOLLOWUP,
                    'report_note' => 'Completed automatically: a connected call was recorded ('.$source.') at '.$callAt->copy()->timezone(config('app.timezone'))->format('h:i A').'.',
                    'reported_at' => now(),
                    'created_by' => $userId,
                ]);

                LeadHistory::create([
                    'lead_id' => $leadId,
                    'user_id' => $userId,
                    'action' => 'Follow-up Completed',
                    'description' => 'Follow-up completed automatically: '.($followup->title ?: 'Call').' - Outcome: '.self::OUTCOME.' ('.$source.')',
                ]);

                event(new FollowupCompleted($followup, self::OUTCOME));
            }

            return $due->count();
        } catch (\Throwable $e) {
            // Never break the webhook that delivered the call.
            Log::warning('CallFollowupAutoCloser failed for lead '.$leadId.': '.$e->getMessage());

            return 0;
        } finally {
            self::$running = false;
        }
    }

    /** Hook for LeadHistory::saved. */
    public static function fromHistory(LeadHistory $history): void
    {
        if ($history->action !== 'call_answered' || ! $history->lead_id) {
            return;
        }
        // New call card, or an existing one that just turned into "answered".
        if (! $history->wasRecentlyCreated && ! $history->wasChanged('action')) {
            return;
        }
        $meta = $history->meta ?? [];
        $source = $meta['source'] ?? (isset($meta['callyzer_id']) ? 'callyzer' : 'call');

        self::callConnected((int) $history->lead_id, $history->created_at ? Carbon::parse($history->created_at) : now(), $source, $history->user_id);
    }
}
