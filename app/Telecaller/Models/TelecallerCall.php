<?php

namespace App\Telecaller\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A Telecaller call as last received, with its transcript. The lead's history shows the call from
 * lead_histories; the transcript is read from here only when someone opens it.
 */
class TelecallerCall extends Model
{
    protected $fillable = ['telecaller_call_id', 'admin_id', 'lead_id', 'lead_history_id', 'call_report_id', 'customer_number', 'started_at', 'remote_updated_at', 'payload', 'answered_by'];

    protected $casts = ['payload' => 'array', 'started_at' => 'datetime', 'remote_updated_at' => 'datetime'];
}
