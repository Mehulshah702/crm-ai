<?php

namespace App\Services;

use App\Events\FollowupCompleted;
use App\Models\Followup;
use App\Models\FollowupReport;
use App\Models\LeadHistory;
use Illuminate\Support\Carbon;

/**
 * Closes a follow-up with an outcome, and books the next one when a date is given. The "Complete"
 * button on a follow-up, the MCP report tool and the auto-follow-up planner (a "no answer" retry)
 * all go through here, so a follow-up ends the same way whoever ends it.
 */
class FollowupCompletion
{
    /**
     * Without $nextDate the follow-up is completed. With one it is rescheduled and a new follow-up
     * is booked for that date, linked back through parent_followup_id and carrying over who it is for.
     *
     * @param  array  $nextOverrides  attributes of the new follow-up that differ from the one it replaces (e.g. attempt_no)
     * @return Followup|null the follow-up booked for $nextDate, if any
     */
    public function complete(
        Followup $followup,
        ?string $outcome,
        ?string $result = null,
        ?Carbon $nextDate = null,
        ?int $userId = null,
        array $nextOverrides = [],
    ): ?Followup {
        // If a next date is supplied, the original followup is effectively
        // rescheduled (a new one will be created below). Otherwise, it is completed.
        $followup->update([
            'status'       => $nextDate ? 'rescheduled' : 'completed',
            'completed_at' => now(),
            'description'  => $result ?: $followup->description,
        ]);

        // Store the report outcome. channel/reported_at are denormalised off the
        // followup so this row reads the same as a manually logged report.
        FollowupReport::create([
            'followup_id'  => $followup->id,
            'lead_id'      => $followup->lead_id,
            'outcome_type' => $outcome, // The dynamic outcome selected in UI
            'channel'      => $followup->type,
            'source'       => FollowupReport::SOURCE_FOLLOWUP,
            'report_note'  => $result,
            'reported_at'  => now(),
            'created_by'   => $userId,
        ]);

        $next = $nextDate ? $this->bookNext($followup, $nextDate, $userId, $nextOverrides) : null;

        LeadHistory::create([
            'lead_id'     => $followup->lead_id,
            'user_id'     => $userId,
            'action'      => 'Follow-up Completed',
            'description' => 'Follow-up completed: '.($followup->title ?: $followup->type).' - Outcome: '.($outcome ?: 'None').' - Result: '.($result ?: 'No result added'),
        ]);

        event(new FollowupCompleted($followup, $outcome));

        return $next;
    }

    /** A new follow-up for $date that replaces $followup. */
    public function bookNext(Followup $followup, Carbon $date, ?int $userId = null, array $overrides = []): Followup
    {
        return Followup::create(array_merge([
            'lead_id'            => $followup->lead_id,
            'stage_id'           => $followup->stage_id,
            'type'               => $followup->type,
            'followup_date'      => $date,
            'title'              => $followup->title,
            'description'        => $followup->description,
            'ai_notes'           => $followup->ai_notes,
            'link'               => $followup->link,
            'priority'           => $followup->priority,
            'status'             => Followup::statusFor($date),
            'parent_followup_id' => $followup->id,
            'created_by'         => $userId,
        ], $followup->carriedOver(), $overrides));
    }
}
