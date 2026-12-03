<?php

namespace App\SetuSms\Sync;

use App\SetuPro\Services\Activity;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * `timeline`: Setu-SMS reports an SMS and SetuCRM writes its own timeline row (it never lets another application write into its tables).
 * Once per `key` (setusms_timeline_keys): the same key again changes nothing and answers duplicate:true, so a retry after a lost answer writes no second row.
 * The row is written with the query builder, as the shared database used to get it (no model events); the lead's last activity is raised to the time of the SMS.
 */
class Timeline
{
    /** @return array{0: int, 1: array} HTTP status and answer */
    public static function write(int $adminId, string $key, int $leadId, ?int $userId, string $action, string $description, ?array $meta, ?string $at): array
    {
        $lead = DB::table('leads')->where('id', $leadId)->where('admin_id', $adminId)->whereNull('deleted_at')->exists();
        if (! $lead) {
            return [404, ['message' => 'That lead does not exist in this company.', 'code' => 'no_lead']];
        }
        $when = self::time($at);

        $duplicate = DB::transaction(function () use ($adminId, $key, $leadId, $userId, $action, $description, $meta, $when) {
            if (! DB::table('setusms_timeline_keys')->insertOrIgnore(['admin_id' => $adminId, 'key' => $key, 'created_at' => now()])) {
                return true;
            }
            DB::table('lead_histories')->insert(['lead_id' => $leadId, 'user_id' => $userId, 'action' => mb_substr($action, 0, 60), 'description' => $description,
                'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, 'created_at' => $when, 'updated_at' => $when]);

            return false;
        });
        if (! $duplicate) {
            Activity::touch($leadId, $when);
        }

        return [200, ['ok' => true, 'duplicate' => $duplicate]];
    }

    private static function time(?string $at): Carbon
    {
        try {
            return $at ? Carbon::parse($at)->setTimezone(config('app.timezone')) : now();
        } catch (\Throwable $e) {
            return now();
        }
    }
}
