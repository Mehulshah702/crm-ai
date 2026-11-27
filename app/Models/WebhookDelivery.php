<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookDelivery extends Model
{
    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const RETRYING = 'retrying';

    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    protected $fillable = [
        'webhook_endpoint_id',
        'admin_id',
        'event',
        'event_id',
        'delivery_id',
        'subject_type',
        'subject_id',
        'refresh_on_send',
        'origin',          // bulk gate: only picks the queue, never sent
        'bulk_batch_id',
        'payload',
        'status',
        'attempts',
        'next_attempt_at',
        'last_attempt_at',
        'delivered_at',
        'response_status',
        'response_body',
        'error',
        'duration_ms',
    ];

    protected $casts = [
        'payload' => 'array',
        'refresh_on_send' => 'boolean',
        'next_attempt_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function endpoint()
    {
        // withTrashed: the log of a deleted endpoint still shows its name.
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id')->withTrashed();
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function badgeClass(): string
    {
        return match ($this->status) {
            self::SUCCESS => 'bg-success',
            self::FAILED => 'bg-danger',
            self::RETRYING => 'bg-warning text-dark',
            default => 'bg-secondary',
        };
    }
}
