<?php

namespace App\Telecaller\Services;

use App\Models\Followup;
use App\Services\NotificationService;
use App\Telecaller\Models\TelecallerSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The two bell alerts of Night AI. Both are written once: a row in telecaller_night_alerts (unique per workspace, kind
 * and key) is the ticket, so a command that runs every few minutes, or an event Telecaller sends twice, raises nothing new.
 *
 *  - morning():  "N night calls to answer first", when the company's morning time has come and night follow-ups are due today;
 *                addressed to the person each lead belongs to (the workspace admin for a lead nobody owns);
 *  - notReady(): "Night answering: 2 phones not ready", from Telecaller's 18:30 check (event night.not_ready).
 */
class NightAlerts
{
    public const CHANNEL = 'telecaller';

    /** @return int how many bell alerts were raised */
    public static function morning(?Carbon $now = null): int
    {
        $now ??= now();
        $today = $now->copy()->startOfDay();

        $rows = DB::table('followups')->join('leads', 'leads.id', '=', 'followups.lead_id')
            ->where('followups.source', Followup::SOURCE_NIGHT)->whereIn('followups.status', Followup::OPEN)
            ->whereDate('followups.followup_date', $today->toDateString())->whereNull('leads.deleted_at')
            ->get(['followups.id', 'followups.lead_id', 'followups.title', 'followups.assigned_to', 'leads.admin_id', 'leads.assigned_to as lead_owner']);

        $raised = 0;
        foreach ($rows->groupBy('admin_id') as $adminId => $group) {
            $adminId = (int) $adminId;
            if ($now->lt($now->copy()->setTimeFromTimeString(self::morningTime($adminId)))) {
                continue;   // the company's morning has not come yet
            }
            // One alert per person: the follow-up's owner, else the lead's, else the workspace admin (who sees every alert).
            foreach ($group->groupBy(fn ($r) => (int) ($r->assigned_to ?: $r->lead_owner ?: 0)) as $userId => $mine) {
                $userId = (int) $userId;
                if (! self::once($adminId, 'morning', $today->toDateString().':'.$userId)) {
                    continue;
                }
                $names = $mine->map(fn ($r) => trim(preg_replace('/^Call back\s+|\s*\(night call\)$/i', '', (string) $r->title)))->filter()->unique()->take(4)->implode(', ');
                $n = $mine->count();
                NotificationService::raise([
                    'admin_id' => $adminId, 'channel' => self::CHANNEL, 'type' => 'night_calls',
                    'lead_id' => $n === 1 ? (int) $mine->first()->lead_id : null,
                    'title' => $n === 1 ? '1 night call to answer first' : $n.' night calls to answer first',
                    'body' => ($names !== '' ? $names.($n > 4 ? ' and '.($n - 4).' more' : '').'. ' : '').'They called after hours and were promised a call first thing this morning.',
                    'meta' => array_filter([
                        'url' => route('telecaller.night.calls', ['from' => $today->toDateString()], false),
                        'night_follow_ups' => $mine->pluck('id')->map(fn ($i) => (int) $i)->all(),
                        'notify_user_ids' => $userId ? [$userId] : null,
                    ], fn ($v) => $v !== null),
                ]);
                $raised++;
            }
        }

        return $raised;
    }

    /**
     * Telecaller's 18:30 check found phones that are switched on for night answering but not ready.
     *
     * @param  list<array>  $devices  [{device_id, name, agent_phone, model, problems[], checked_at}]
     * @return string what was done, for the event log
     */
    public static function notReady(int $adminId, array $devices, ?Carbon $now = null): string
    {
        $now ??= now();
        $devices = array_values(array_filter($devices, 'is_array'));
        if (! $devices) {
            return 'No phone is reported as not ready.';
        }
        $ids = collect($devices)->map(fn ($d) => (string) ($d['device_id'] ?? $d['name'] ?? ''))->filter()->unique()->sort()->values();
        if (! self::once($adminId, 'not_ready', $now->toDateString().':'.substr(sha1($ids->implode(',')), 0, 12))) {
            return 'Not-ready alert for these phones was already raised today.';
        }

        $parts = collect($devices)->map(function ($d) {
            $name = trim((string) ($d['name'] ?? '')) ?: 'A phone';
            $problem = trim((string) (($d['problems'] ?? [])[0] ?? '')) ?: 'not ready';

            return $name.': '.$problem;
        });
        $n = $parts->count();
        NotificationService::raise([
            'admin_id' => $adminId, 'channel' => self::CHANNEL, 'type' => 'night_not_ready',
            'title' => 'Night answering: '.$n.($n === 1 ? ' phone is' : ' phones are').' not ready',
            'body' => $parts->take(4)->implode('; ').($n > 4 ? '; and '.($n - 4).' more' : '').'. Fix before 7 pm or calls will not be answered.',
            'meta' => ['url' => route('telecaller.night', [], false), 'devices' => $devices],
        ]);

        return 'Bell alert raised: '.$n.' phone'.($n === 1 ? '' : 's').' not ready.';
    }

    /** The morning time of a workspace (default 09:00), as saved on its Night AI settings. */
    public static function morningTime(int $adminId): string
    {
        $t = (string) (TelecallerSetting::where('admin_id', $adminId)->first()?->night_settings['followup_time'] ?? '');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : NightSettings::DEFAULTS['followup_time'];
    }

    /** True for the one call that takes the ticket. */
    private static function once(int $adminId, string $kind, string $key): bool
    {
        return DB::table('telecaller_night_alerts')->insertOrIgnore([
            'admin_id' => $adminId, 'kind' => $kind, 'alert_key' => mb_substr($key, 0, 120), 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
    }
}
