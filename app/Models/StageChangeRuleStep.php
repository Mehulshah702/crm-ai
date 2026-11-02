<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StageChangeRuleStep extends Model
{
    use HasFactory;

    protected $table = 'stage_change_rule_steps';

    protected $fillable = [
        'stage_change_rule_id',
        'action_type',
        'sort_order',
        'delay_value',
        'delay_unit',
        'email_template_id',
        'whatsapp_template_id',
        'whatsapp_variable_mappings',
        'whatsapp_header_media_type',
        'whatsapp_header_media_url',
        'whatsapp_header_media_name',
        'sms_template_id',
    ];

    protected $casts = ['whatsapp_variable_mappings' => 'array'];

    /**
     * Media-header payload for the MSG91 send call (becomes header_1), or an
     * empty array when this step's template has no media header. Mirrors
     * BulkWhatsappBatch::headerMedia().
     */
    public function headerMedia(): array
    {
        if (empty($this->whatsapp_header_media_type) || empty($this->whatsapp_header_media_url)) {
            return [];
        }

        return array_filter([
            'type'     => $this->whatsapp_header_media_type,
            'value'    => $this->whatsapp_header_media_url,
            // MSG91 shows this as the document's display name; ignored for image/video.
            'filename' => $this->whatsapp_header_media_type === 'document' ? $this->whatsapp_header_media_name : null,
        ]);
    }

    public function rule()
    {
        return $this->belongsTo(StageChangeRule::class, 'stage_change_rule_id');
    }

    public function emailTemplate()
    {
        return $this->belongsTo(EmailMarketingTemplate::class, 'email_template_id');
    }

    public function smsTemplate()
    {
        return $this->belongsTo(SmsTemplate::class, 'sms_template_id');
    }
}
