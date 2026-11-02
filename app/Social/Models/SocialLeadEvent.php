<?php

namespace App\Social\Models;

use Illuminate\Database\Eloquent\Model;

class SocialLeadEvent extends Model
{
    protected $table = 'social_lead_events';

    protected $fillable = ['account_id', 'admin_id', 'provider', 'external_id', 'form_id', 'form_name', 'fields', 'lead_id', 'status', 'error', 'is_test', 'received_at'];

    protected $casts = ['fields' => 'array', 'is_test' => 'boolean', 'received_at' => 'datetime'];
}
