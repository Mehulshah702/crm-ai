<?php

namespace App\LeadMail\Models;

use Illuminate\Database\Eloquent\Model;

class LeadEmail extends Model
{
    protected $table = 'lead_emails';

    protected $fillable = ['admin_id', 'lead_id', 'contact_id', 'user_id', 'account_id', 'template_id', 'from_email',
        'to', 'cc', 'subject', 'body', 'attachments', 'status', 'error', 'sent_at'];

    protected $casts = ['attachments' => 'array', 'sent_at' => 'datetime'];
}
