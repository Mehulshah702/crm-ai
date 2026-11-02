<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CallFollowupType extends Model
{
    use HasFactory;

    protected $table = 'call_followup_types';

    protected $fillable = [
        'name',
        'created_by',
        'admin_id',
    ];
}
