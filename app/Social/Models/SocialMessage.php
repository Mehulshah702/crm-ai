<?php

namespace App\Social\Models;

use Illuminate\Database\Eloquent\Model;

class SocialMessage extends Model
{
    protected $table = 'social_messages';

    protected $fillable = ['thread_id', 'account_id', 'external_id', 'from_me', 'body', 'attachments', 'status', 'sent_by_user_id', 'sent_at'];

    protected $casts = ['from_me' => 'boolean', 'attachments' => 'array', 'sent_at' => 'datetime'];

    public function thread()
    {
        return $this->belongsTo(SocialThread::class, 'thread_id');
    }
}
