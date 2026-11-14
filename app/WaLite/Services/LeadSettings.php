<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteAccount;
use Illuminate\Support\Facades\DB;

/**
 * Company settings for leads made from new WhatsApp Lite chats
 * (WhatsApp Lite → Linked numbers → "Leads from new chats").
 * Saved per company in setu_settings as walite.leads.*.
 *
 * Where such a lead goes is decided by CrmBridge::newLeadRoute(): the number's
 * own pipeline first, then the company default saved here, then a pipeline
 * the number's employee is responsible for, then the master pipeline.
 */
class LeadSettings
{
    private const PREFIX = 'walite.leads.';

    public const DEFAULTS = [
        'enabled' => true,       // a new number that messages one of our numbers becomes a lead
        'outgoing' => false,     // ...and so does a new number one of our numbers messages first
        'pipeline_id' => null,   // company default pipeline (null = automatic)
        'stage_id' => null,      // stage in it (null = first stage)
        'assign_to' => null,     // responsible when the number has no employee (null = nobody, admins see it)
    ];

    /** @return array{enabled: bool, outgoing: bool, pipeline_id: ?int, stage_id: ?int, assign_to: ?int} */
    public static function get(int $adminId): array
    {
        try {
            $raw = DB::table('setu_settings')->where('admin_id', $adminId)
                ->where('key', 'like', self::PREFIX.'%')->pluck('value', 'key')->all();
        } catch (\Throwable $e) {
            $raw = [];   // settings table missing: defaults
        }
        $out = self::DEFAULTS;
        foreach ($out as $key => $default) {
            $v = $raw[self::PREFIX.$key] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            $out[$key] = is_bool($default) ? $v === '1' : ((int) $v ?: null);
        }

        return $out;
    }

    /** Save some of the settings (unknown keys are ignored). Returns the settings after the change. */
    public static function put(int $adminId, array $values, ?int $userId = null): array
    {
        $now = now();
        $rows = [];
        foreach ($values as $key => $v) {
            if (! array_key_exists($key, self::DEFAULTS)) {
                continue;
            }
            $v = is_bool(self::DEFAULTS[$key]) ? ($v ? '1' : '0') : ((int) $v > 0 ? (string) (int) $v : null);
            $rows[] = ['admin_id' => $adminId, 'key' => self::PREFIX.$key, 'value' => $v, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now];
        }
        if ($rows) {
            DB::table('setu_settings')->upsert($rows, ['admin_id', 'key'], ['value', 'updated_by', 'updated_at']);
        }

        return self::get($adminId);
    }

    /**
     * Whether a chat with no lead should get one now. History imports never
     * create leads; neither do the company's own linked numbers (a colleague
     * messaging from another linked phone, or "message yourself").
     */
    public static function shouldCreate(WaLiteAccount $account, bool $fromMe, ?string $phoneKey): bool
    {
        if (! config('walite.auto_create_leads') || ! $phoneKey) {
            return false;
        }
        $s = self::get((int) $account->admin_id);
        if (! $s['enabled'] || ($fromMe && ! $s['outgoing'])) {
            return false;
        }

        return ! self::isOwnNumber((int) $account->admin_id, $phoneKey);
    }

    /** A number linked in WhatsApp Lite by this company (any of its numbers, removed ones included). */
    public static function isOwnNumber(int $adminId, string $phoneKey): bool
    {
        foreach (WaLiteAccount::withTrashed()->where('admin_id', $adminId)->whereNotNull('phone')->pluck('phone') as $phone) {
            if (CrmBridge::phoneKey($phone) === $phoneKey) {
                return true;
            }
        }

        return false;
    }
}
