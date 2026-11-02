<?php

namespace App\LeadMail\Models;

use Illuminate\Database\Eloquent\Model;

class EmailTemplate extends Model
{
    protected $table = 'lead_email_templates';

    protected $fillable = ['admin_id', 'name', 'subject', 'body', 'created_by'];
}
