<?php

namespace App\WaLite\Models;

use Illuminate\Database\Eloquent\Model;

class WaLiteMessage extends Model
{
    protected $table = 'walite_messages';

    protected $fillable = [
        'account_id', 'chat_id', 'wa_message_id', 'from_me', 'type', 'body', 'media_path', 'media_mime',
        'media_name', 'media_size', 'status', 'sent_by_user_id', 'is_history', 'sent_at', 'edited_at', 'revoked_at',
        'quoted_wa_id', 'quoted_type', 'quoted_text', 'catchup',
    ];

    protected $casts = [
        'edited_at' => 'datetime',
        'revoked_at' => 'datetime',
        'from_me' => 'boolean',
        'is_history' => 'boolean',
        'catchup' => 'boolean',
        'sent_at' => 'datetime',
    ];

    public function chat()
    {
        return $this->belongsTo(WaLiteChat::class, 'chat_id');
    }

    public function account()
    {
        return $this->belongsTo(WaLiteAccount::class, 'account_id')->withTrashed();
    }

    public function preview(): string
    {
        $icons = ['image' => '📷 Photo', 'video' => '🎥 Video', 'audio' => '🎤 Audio', 'document' => '📄 Document', 'sticker' => 'Sticker'];
        $text = trim((string) $this->body);
        if ($text === '' && isset($icons[$this->type])) {
            $text = $this->media_name ?: $icons[$this->type];
        }

        return mb_substr($text, 0, 250);
    }
}
