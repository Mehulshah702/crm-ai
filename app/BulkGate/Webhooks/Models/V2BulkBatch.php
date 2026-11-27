<?php

namespace App\BulkGate\Webhooks\Models;

use Illuminate\Database\Eloquent\Model;

/** A bulk batch of a v2 company, waiting to be summed up as bulk.completed. */
class V2BulkBatch extends Model
{
    protected $table = 'webhook_v2_bulk_batches';

    protected $guarded = ['id'];

    protected $casts = [
        'started_at' => 'datetime',
        'last_event_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
