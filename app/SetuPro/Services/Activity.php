<?php

namespace App\SetuPro\Services;

use Illuminate\Support\Facades\DB;

/**
 * "Something happened on this lead": message in or out, call, note, task, stage move.
 * The board sorts each stage by last_activity_at, so the lead moves to the top of its stage.
 */
class Activity
{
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
}
