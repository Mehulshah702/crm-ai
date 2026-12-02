<?php

namespace App\SetuSms;

use Illuminate\Database\Eloquent\Model;

/**
 * What the AI may do with SMS, per company (table setusms_ai_settings, edited under SMS Templates → "AI replies by SMS").
 * No row yet = the defaults below: the AI draft button is on (a person always reviews and sends), auto-reply is OFF.
 */
class SmsAiSettings extends Model
{
    protected $table = 'setusms_ai_settings';

    protected $fillable = ['admin_id', 'draft_enabled', 'auto_reply', 'auto_max_per_day', 'auto_delay_seconds', 'human_cooldown_minutes', 'instructions'];

    protected $casts = ['draft_enabled' => 'boolean', 'auto_reply' => 'boolean', 'auto_max_per_day' => 'integer', 'auto_delay_seconds' => 'integer', 'human_cooldown_minutes' => 'integer'];

    public const DEFAULTS = ['draft_enabled' => true, 'auto_reply' => false, 'auto_max_per_day' => 2, 'auto_delay_seconds' => 45, 'human_cooldown_minutes' => 30, 'instructions' => null];

    /** The company's settings, or an unsaved model carrying the defaults. */
    public static function forAdmin(int $adminId): self
    {
        return static::where('admin_id', $adminId)->first() ?? new static(self::DEFAULTS + ['admin_id' => $adminId]);
    }
}
