<?php

namespace App\SetuPro\Services;

use App\Models\Followup;
use App\Models\LeadHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Something happened on this lead": message in or out, call, note, task, stage move.
 * The board sorts each stage by last_activity_at, so the lead moves to the top of its stage.
 *
 * Only what a customer or a person did counts. Work the system does by itself (the follow-up engine booking
 * a follow-up, handing the lead an owner) is not activity, or every rule run would shove a column of old,
 * untouched leads to the top. `pro:rebuild-activity` recomputes the column by the same rule.
 */
class Activity
{
    /** The `meta.source` the follow-up engine puts on every timeline entry it writes itself. */
    public const AUTO_SOURCE = 'auto_call_followup';

    /** Follow-ups the engine books on its own (Followup::SOURCE_RULE / SOURCE_RETRY). */
    public const AUTO_FOLLOWUP_SOURCES = ['rule', 'rule_retry'];

    public static function touch($leadId, $at = null): void
    {
        if (! $leadId) {
            return;
        }
        $at = $at ?: now();
        try {
            DB::table('leads')->where('id', $leadId)
                ->where(fn ($q) => $q->whereNull('last_activity_at')->orWhere('last_activity_at', '<', $at))
                ->update(['last_activity_at' => $at]);
        } catch (\Throwable $e) {
            // the column is added by the Setu Pro migration; nothing to do before it runs
        }
    }

    /**
     * A row that belongs to a lead was just created (history entry, note, reminder, follow-up, message, ...).
     * The lead is bumped to when the row says it happened, not to when it was processed: a call synced
     * from the Telecaller app days late, or a backfill of old calls, must not jump the lead to the top.
     */
    public static function touchFrom($record): void
    {
        if (self::isAutomatic($record)) {
            return;
        }

        $at = null;
        if (! empty($record->created_at)) {
            // Never ahead of the clock: a bad timestamp would pin the lead on top.
            $at = Carbon::parse($record->created_at)->min(now());
        }

        self::touch($record->lead_id ?? null, $at);
    }

    /** True for rows the follow-up engine wrote by itself: not the customer's or a person's doing. */
    public static function isAutomatic($record): bool
    {
        if ($record instanceof Followup) {
            return in_array($record->source, self::AUTO_FOLLOWUP_SOURCES, true);
        }

        if ($record instanceof LeadHistory) {
            return ($record->meta['source'] ?? null) === self::AUTO_SOURCE;
        }

        return false;
    }
}
