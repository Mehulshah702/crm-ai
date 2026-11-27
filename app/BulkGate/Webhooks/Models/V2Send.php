<?php

namespace App\BulkGate\Webhooks\Models;

use App\Models\WebhookEndpoint;
use Illuminate\Database\Eloquent\Model;

/** One v2 HTTP POST: a single event or a batch. */
class V2Send extends Model
{
    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const SUCCESS = 'success';

    public const RETRYING = 'retrying';

    public const FAILED = 'failed';

    /** Still the endpoint's business: counts against the company's in-flight cap. */
    public const OPEN = [self::PENDING, self::SENDING, self::RETRYING];

    protected $table = 'webhook_v2_sends';

    protected $guarded = ['id'];

    protected $casts = [
        'next_attempt_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    protected $hidden = ['body'];

    public function endpoint()
    {
        return $this->belongsTo(WebhookEndpoint::class, 'endpoint_id')->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(V2Item::class, 'send_id');
    }
}
