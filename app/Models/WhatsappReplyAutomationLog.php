<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The decision the reply engine made about one inbound message — answered,
 * skipped, or matched nothing.
 *
 * whatsapp_message_id is unique, so this row IS the dedupe key: a webhook retry
 * that reaches the engine a second time collides here instead of sending the
 * customer a duplicate answer.
 */
class WhatsappReplyAutomationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_id',
        'whatsapp_reply_automation_id',
        'whatsapp_reply_rule_id',
        'whatsapp_reply_rule_step_id',
        'reply_message_id',
        'reply_template_id',
        'whatsapp_message_id',
        'lead_id',
        'contact_id',
        'phone',
        'inbound_body',
        'matched_by',
        'action_type',
        'status',
        'reason',
        'error',
        'sent_at',
    ];

    protected $casts = ['sent_at' => 'datetime'];

    public function automation()
    {
        return $this->belongsTo(WhatsappReplyAutomation::class, 'whatsapp_reply_automation_id');
    }

    public function rule()
    {
        return $this->belongsTo(WhatsappReplyRule::class, 'whatsapp_reply_rule_id');
    }

    /** Set when this row is a follow-up step's send, not the branch's own primary answer. */
    public function step()
    {
        return $this->belongsTo(WhatsappReplyRuleStep::class, 'whatsapp_reply_rule_step_id');
    }

    /** The library message an AI decision chose, when it chose one. */
    public function replyMessage()
    {
        return $this->belongsTo(WhatsappReplyMessage::class, 'reply_message_id');
    }

    /** The approved template an AI decision chose, when it chose one. */
    public function replyTemplate()
    {
        return $this->belongsTo(WhatsappApiTemplate::class, 'reply_template_id');
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function inboundMessage()
    {
        return $this->belongsTo(WhatsappMessage::class, 'whatsapp_message_id');
    }

    /** Human-readable label for why nothing was sent. */
    public function reasonLabel(): string
    {
        return match ($this->reason) {
            'no_match'       => 'No branch matched',
            'no_automation'  => 'No automation for this template',
            'cooldown'       => 'Within cooldown window',
            'cap_reached'    => 'Daily reply cap reached',
            'session_closed' => '24-hour window closed',
            'no_phone'       => 'No usable phone number',
            'inactive'       => 'Automation is not active',
            default          => $this->reason ? ucfirst(str_replace('_', ' ', $this->reason)) : '—',
        };
    }
}
