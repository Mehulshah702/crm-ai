<?php

namespace App\CallFollowups\Models;

use Illuminate\Database\Eloquent\Model;

/** A company's business hours and assignment settings for auto call follow-ups (one row per admin). */
class CallFollowupSetting extends Model
{
    public const DEFAULT_WEIGHTS = ['performance' => 40, 'workload' => 35, 'availability' => 15, 'fairness' => 10];

    protected $table = 'call_followup_settings';

    protected $fillable = [
        'admin_id', 'hours_start', 'hours_end', 'work_days',
        'assign_enabled', 'use_history', 'history_days', 'move_lead', 'rep_cap',
        'weights', 'away_user_ids', 'per_run_cap',
        'builtin_new_lead_call', 'builtin_new_lead_whatsapp', 'builtin_call_not_answered_retry',
    ];

    protected $casts = [
        'work_days' => 'array',
        'assign_enabled' => 'boolean',
        'use_history' => 'boolean',
        'move_lead' => 'boolean',
        'weights' => 'array',
        'away_user_ids' => 'array',
        'builtin_new_lead_call' => 'boolean',
        'builtin_new_lead_whatsapp' => 'boolean',
        'builtin_call_not_answered_retry' => 'boolean',
    ];

    /** The company's settings, created with the defaults on first use. */
    public static function forAdmin(int $adminId): self
    {
        $row = static::firstOrCreate(['admin_id' => $adminId], [
            'work_days' => [1, 2, 3, 4, 5, 6],
            'weights' => self::DEFAULT_WEIGHTS,
            'away_user_ids' => [],
        ]);

        // A row created just now only holds what was inserted, not the database's column defaults (per_run_cap, rep_cap, hours…).
        // Reload it, or the very first caller sees nulls: a sweep limit of 1 and every person "at their cap".
        return $row->wasRecentlyCreated ? $row->fresh() : $row;
    }

    /** @return array{performance: float, workload: float, availability: float, fairness: float} summing to 1 */
    public function normalisedWeights(): array
    {
        $w = array_merge(self::DEFAULT_WEIGHTS, array_map('floatval', (array) $this->weights));
        $total = array_sum($w) ?: 1;

        return array_map(fn ($v) => max(0, $v) / $total, $w);
    }

    public function isAway(int $userId): bool
    {
        return in_array($userId, array_map('intval', (array) $this->away_user_ids), true);
    }
}
