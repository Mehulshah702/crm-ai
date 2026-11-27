<?php

namespace App\BulkGate\Bulk\Models;

use Illuminate\Database\Eloquent\Model;

/** One item of a bulk lane job. */
class BulkJobItem extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    public const CREATED_AT = null;

    protected $table = 'bulk_job_items';

    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array', 'result' => 'array'];
}
