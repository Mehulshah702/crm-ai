<?php

namespace App\Telecaller\Models;

use Illuminate\Database\Eloquent\Model;

/** One event Telecaller posted, and what SetuCRM did with it. A repeated event_id is not filed twice. */
class TelecallerEvent extends Model
{
    public const PROCESSED = 'processed';
    public const IGNORED = 'ignored';
    public const FAILED = 'failed';

    protected $fillable = ['event_id', 'event', 'company_code', 'company_name', 'admin_id', 'lead_id', 'status', 'message', 'attempt', 'changes', 'received_at'];

    protected $casts = ['changes' => 'array', 'received_at' => 'datetime'];
}
