<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SmsTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_id',
        'name',
        'provider',
        'template_id',
        'message',
        'ai_hint',   // "use this when…": what the Setu-SMS AI auto-reply reads to pick this template
    ];

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}
