<?php

namespace App\WaLite\Automation\Models;

use Illuminate\Database\Eloquent\Model;

class BroadcastRecipient extends Model
{
    protected $table = 'walite_broadcast_recipients';

    protected $fillable = ['broadcast_id', 'lead_id', 'phone', 'name', 'status', 'message_id', 'error', 'sent_at', 'replied_at'];

    protected $casts = ['sent_at' => 'datetime', 'replied_at' => 'datetime'];
}
