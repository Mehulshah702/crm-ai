<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A single WhatsApp message tied to a lead/contact. Written by every outbound
 * send path (bulk, stage-change automation, datasource automation) so the lead
 * panel can show a full "what was sent, when" timeline. The direction/
 * provider_message_id columns leave room for inbound replies from the MSG91
 * webhook later.
 */
class WhatsappMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_id',
        'lead_id',
        'contact_id',
        'phone',
        'direction',
        'source',
        'whatsapp_api_template_id',
        'template_name',
        'body',
        'status',
        'error',
        'provider_message_id',
        'meta',
        'sent_at',
    ];

    protected $casts = [
        'meta'    => 'array',
        'sent_at' => 'datetime',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function template()
    {
        return $this->belongsTo(WhatsappApiTemplate::class, 'whatsapp_api_template_id');
    }

    /**
     * Record an outbound send. Never allowed to break the actual send flow —
     * any failure here is logged and swallowed.
     */
    public static function logOutbound(array $attributes): ?self
    {
        try {
            $attributes['direction'] = 'outbound';
            $attributes['sent_at']   = $attributes['sent_at'] ?? now();

            return static::create($attributes);
        } catch (Throwable $e) {
            Log::warning('WhatsappMessage::logOutbound failed: ' . $e->getMessage());
            return null;
        }
    }
}
