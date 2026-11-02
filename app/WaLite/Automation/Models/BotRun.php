<?php

namespace App\WaLite\Automation\Models;

use Illuminate\Database\Eloquent\Model;

class BotRun extends Model
{
    protected $table = 'walite_bot_runs';

    protected $fillable = ['bot_id', 'admin_id', 'account_id', 'chat_id', 'lead_id', 'phone', 'step', 'status', 'resume_at', 'log', 'last_error'];

    protected $casts = ['resume_at' => 'datetime', 'log' => 'array'];

    public const ACTIVE = ['running', 'waiting_reply', 'waiting_time'];

    public function bot()
    {
        return $this->belongsTo(Bot::class);
    }

    public function note(string $line): void
    {
        $log = $this->log ?: [];
        $log[] = now()->format('d M H:i').' — '.$line;
        $this->log = array_slice($log, -40);
    }
}
