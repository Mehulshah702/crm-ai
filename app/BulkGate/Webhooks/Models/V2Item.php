<?php

namespace App\BulkGate\Webhooks\Models;

use Illuminate\Database\Eloquent\Model;

/** One change event waiting for (or sent to) one v2 endpoint. */
class V2Item extends Model
{
    public const PENDING = 'pending';

    public const IN_FLIGHT = 'in_flight';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    protected $table = 'webhook_v2_items';

    protected $guarded = ['id'];
}
