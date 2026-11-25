<?php

namespace App\CallFollowups\Services;

use App\CallFollowups\Models\CallFollowupSetting;
use Carbon\Carbon;

/** Moves a due time into the company's calling hours: before opening → opening, after closing or on a day off → the next opening. */
class BusinessHours
{
    public static function adjust(Carbon $due, CallFollowupSetting $settings): Carbon
    {
        $start = self::time($settings->hours_start, '09:00');
        $end = self::time($settings->hours_end, '19:00');
        if ($end <= $start) {
            return $due;   // misconfigured window: leave the time alone rather than loop
        }
        $days = array_map('intval', $settings->work_days ?: [1, 2, 3, 4, 5, 6]);

        $at = $due->copy()->timezone(config('app.timezone'));
        for ($i = 0; $i < 15; $i++) {
            $opens = $at->copy()->setTimeFromTimeString($start);
            $closes = $at->copy()->setTimeFromTimeString($end);

            if (! in_array($at->dayOfWeekIso, $days, true) || $at->gt($closes)) {
                $at = $at->copy()->addDay()->setTimeFromTimeString($start);
                continue;
            }

            return $at->lt($opens) ? $opens : $at;
        }

        return $due;
    }

    /** Is this moment inside calling hours? */
    public static function isOpen(Carbon $at, CallFollowupSetting $settings): bool
    {
        return self::adjust($at, $settings)->equalTo($at->copy()->timezone(config('app.timezone')));
    }

    private static function time(?string $value, string $default): string
    {
        return preg_match('/^\d{1,2}:\d{2}$/', (string) $value) ? str_pad((string) $value, 5, '0', STR_PAD_LEFT) : $default;
    }
}
