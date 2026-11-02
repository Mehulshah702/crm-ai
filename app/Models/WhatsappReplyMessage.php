<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One reusable answer in a channel's shared message library.
 *
 * Reply rules reference these rather than carrying their own copy of the text,
 * so the same answer written once is used by every rule that needs it — and
 * editing it here updates all of them.
 *
 * Each channel has its own library and they never mix: a WhatsApp answer is
 * written for the 24-hour session window and sits beside MSG91's templates,
 * while an email answer will carry a subject line. Every query here is scoped
 * by channel for that reason.
 */
class WhatsappReplyMessage extends Model
{
    use HasFactory;

    public const CHANNEL_WHATSAPP = 'whatsapp';
    public const CHANNEL_EMAIL    = 'email';

    protected $fillable = [
        'admin_id', 'channel', 'name', 'body', 'ai_hint', 'is_default',
        'media_type', 'media_url', 'media_name',
    ];

    protected $casts = ['is_default' => 'boolean'];

    protected $attributes = ['channel' => self::CHANNEL_WHATSAPP];

    /** One channel's library. Defaults to WhatsApp — the only one live today. */
    public function scopeForChannel($query, string $channel = self::CHANNEL_WHATSAPP)
    {
        return $query->where('channel', $channel);
    }

    /** The tenant's fallback reply on a channel, or null when none is marked. */
    public static function defaultFor(?int $adminId, string $channel = self::CHANNEL_WHATSAPP): ?self
    {
        return $adminId
            ? static::where('admin_id', $adminId)->forChannel($channel)->where('is_default', true)->first()
            : null;
    }

    /**
     * Make this the tenant's default on its own channel, demoting whichever
     * held it before. A WhatsApp default has no bearing on the email one.
     */
    public function makeDefault(): void
    {
        static::where('admin_id', $this->admin_id)
            ->forChannel($this->channel)
            ->where('id', '!=', $this->id)
            ->where('is_default', true)
            ->update(['is_default' => false]);

        $this->update(['is_default' => true]);
    }

    /** Rule answers pointing at this message. */
    public function rules()
    {
        return $this->hasMany(WhatsappReplyRule::class, 'reply_message_id');
    }

    /** Follow-up steps pointing at this message. */
    public function steps()
    {
        return $this->hasMany(WhatsappReplyRuleStep::class, 'reply_message_id');
    }

    /** Automations using this message as their no-match fallback. */
    public function fallbackFor()
    {
        return $this->hasMany(WhatsappReplyAutomation::class, 'fallback_message_id');
    }

    /** How many rules or follow-up steps would change if this message were edited. */
    public function usageCount(): int
    {
        return $this->rules()->count() + $this->steps()->count() + $this->fallbackFor()->count();
    }

    /**
     * Where this message is used, named.
     *
     * A blocked delete is a dead end unless it says which rule to go and fix,
     * and the rule holding it is often an untouched draft the user has
     * forgotten, so the automation is named alongside its status. Reads the
     * loaded relations when the caller eager-loaded them.
     */
    public function usedBy(): array
    {
        $uses = [];

        foreach ($this->rules as $rule) {
            $uses[] = [
                'automation_id'   => $rule->whatsapp_reply_automation_id,
                'automation_name' => $rule->automation?->name ?: 'Untitled reply rule',
                'status'          => $rule->automation?->status,
                // An unlabelled branch is identified by its position instead.
                'via'             => $rule->label ?: 'answer ' . ($rule->sort_order + 1),
            ];
        }

        foreach ($this->steps as $step) {
            $uses[] = [
                'automation_id'   => $step->rule?->whatsapp_reply_automation_id,
                'automation_name' => $step->rule?->automation?->name ?: 'Untitled reply rule',
                'status'          => $step->rule?->automation?->status,
                'via'             => ($step->rule?->label ?: 'a branch') . ' — follow-up ' . ($step->sort_order + 1),
            ];
        }

        foreach ($this->fallbackFor as $automation) {
            $uses[] = [
                'automation_id'   => $automation->id,
                'automation_name' => $automation->name ?: 'Untitled reply rule',
                'status'          => $automation->status,
                'via'             => 'no-match fallback',
            ];
        }

        return $uses;
    }

    /** Whether this message has an image or PDF attached alongside its text. */
    public function hasMedia(): bool
    {
        return !empty($this->media_type) && !empty($this->media_url);
    }

    /** One-line version for dropdowns and cards. */
    public function preview(int $length = 70): string
    {
        return \Illuminate\Support\Str::limit(
            trim(preg_replace('/\s+/u', ' ', (string) $this->body) ?? ''),
            $length
        );
    }
}
