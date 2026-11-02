<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WebsiteEventLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_integration_id',
        'admin_id',
        'event',
        'event_id',
        'customer_id',
        'payload',
        'payload_hash',
        'contact_id',
        'lead_id',
        'status',
        'attempts',
        'claimed_at',
        'outcome',
    ];

    protected $casts = [
        'payload'    => 'array',
        'claimed_at' => 'datetime',
    ];

    public function integration()
    {
        return $this->belongsTo(WebsiteIntegration::class, 'website_integration_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    /**
     * Identifies "the same event about the same person", which is what a retry
     * actually is.
     *
     * Only the fields that decide who this is are included. Volatile extras a
     * site might attach — a timestamp, a page url, a cart total that ticked up
     * between attempts — are deliberately excluded, because a retry carrying
     * one of those is still the same occurrence and must still deduplicate.
     */
    public static function fingerprint(string $event, ?string $customerId, array $data): string
    {
        $phone = substr(preg_replace('/\D/', '', (string) ($data['phone'] ?? '')), -10);
        $email = strtolower(trim((string) ($data['email'] ?? '')));

        return sha1(implode('|', [$event, (string) $customerId, $phone, $email]));
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'processed' => 'success',
            'ignored'   => 'warning',
            'failed'    => 'danger',
            default     => 'secondary',
        };
    }
}
