<?php

namespace App\WaLite\Models;

use Illuminate\Database\Eloquent\Model;

class WaLiteChat extends Model
{
    protected $table = 'walite_chats';

    protected $fillable = [
        'account_id', 'jid', 'phone', 'phone_key', 'name', 'lead_id', 'contact_id',
        'unread_count', 'last_message_at', 'last_message_preview',
    ];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    public function account()
    {
        return $this->belongsTo(WaLiteAccount::class, 'account_id')->withTrashed();
    }

    public function messages()
    {
        return $this->hasMany(WaLiteMessage::class, 'chat_id');
    }

    public function displayName(): string
    {
        return $this->name ?: ($this->phone ? '+'.$this->phone : 'Unknown');
    }
}
