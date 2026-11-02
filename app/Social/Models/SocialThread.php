<?php

namespace App\Social\Models;

use Illuminate\Database\Eloquent\Model;

class SocialThread extends Model
{
    protected $table = 'social_threads';

    protected $fillable = ['account_id', 'admin_id', 'provider', 'external_user_id', 'name', 'username', 'avatar_url', 'lead_id',
        'contact_id', 'last_message_at', 'last_inbound_at', 'last_preview', 'unread_count'];

    protected $casts = ['last_message_at' => 'datetime', 'last_inbound_at' => 'datetime'];

    public function account()
    {
        return $this->belongsTo(SocialAccount::class, 'account_id')->withTrashed();
    }

    public function messages()
    {
        return $this->hasMany(SocialMessage::class, 'thread_id');
    }

    /** Meta lets a business reply for 24 hours after the customer's last message. */
    public function canReply(): bool
    {
        return $this->last_inbound_at && $this->last_inbound_at->gt(now()->subHours(24));
    }

    public function displayName(): string
    {
        return $this->name ?: ($this->username ? '@'.$this->username : 'Customer');
    }
}
