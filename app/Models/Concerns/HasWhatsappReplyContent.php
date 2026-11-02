<?php

namespace App\Models\Concerns;

use App\Models\WhatsappApiTemplate;
use App\Models\WhatsappReplyMessage;

/**
 * The "what to send" half of a reply-automation answer: a template or a
 * library message, an optional delay, an optional media header. Shared by
 * WhatsappReplyRule (a branch's own answer) and WhatsappReplyRuleStep (one of
 * its scheduled follow-ups) — both are duck-typed identically wherever
 * SendWhatsappReplyJob resolves what to actually send.
 */
trait HasWhatsappReplyContent
{
    public function replyTemplate()
    {
        return $this->belongsTo(WhatsappApiTemplate::class, 'reply_template_id');
    }

    /** The shared library message this answer sends, when it is not a template. */
    public function replyMessage()
    {
        return $this->belongsTo(WhatsappReplyMessage::class, 'reply_message_id');
    }

    /**
     * The text this answer actually sends.
     *
     * The library is the source of truth; reply_text (WhatsappReplyRule only)
     * is the pre-library copy and survives only so a rule that was never
     * migrated still answers.
     */
    public function resolvedText(): string
    {
        return trim((string) ($this->replyMessage?->body ?? $this->reply_text ?? ''));
    }

    /** Delay before sending this answer, in minutes. */
    public function delayMinutes(): int
    {
        if ($this->delay_unit === 'instant' || $this->delay_value === null) {
            return 0;
        }

        return match ($this->delay_unit) {
            'minutes' => (int) $this->delay_value,
            'hours'   => (int) $this->delay_value * 60,
            'days'    => (int) $this->delay_value * 60 * 24,
            default   => 0,
        };
    }

    /**
     * Media-header payload for the MSG91 send call (becomes header_1), or an
     * empty array when this answer's template has no media header.
     */
    public function headerMedia(): array
    {
        if (empty($this->header_media_type) || empty($this->header_media_url)) {
            return [];
        }

        return array_filter([
            'type'     => $this->header_media_type,
            'value'    => $this->header_media_url,
            'filename' => $this->header_media_type === 'document' ? $this->header_media_name : null,
        ]);
    }
}
