<?php

namespace App\Models;

use App\Models\Concerns\HasWhatsappReplyContent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One scheduled follow-up message queued after a branch's own answer — see
 * WhatsappReplyRule::steps(). Content resolution (replyTemplate/replyMessage/
 * resolvedText/delayMinutes/headerMedia) lives in HasWhatsappReplyContent,
 * shared with WhatsappReplyRule so SendWhatsappReplyJob can treat either as
 * the same "thing to send" without knowing which one it has.
 */
class WhatsappReplyRuleStep extends Model
{
    use HasFactory, HasWhatsappReplyContent;

    protected $fillable = [
        'whatsapp_reply_rule_id',
        'sort_order',
        'action_type',
        'reply_template_id',
        'reply_message_id',
        'variable_mappings',
        'header_media_type',
        'header_media_url',
        'header_media_name',
        'delay_value',
        'delay_unit',
    ];

    protected $casts = [
        'variable_mappings' => 'array',
    ];

    public function rule()
    {
        return $this->belongsTo(WhatsappReplyRule::class, 'whatsapp_reply_rule_id');
    }
}
