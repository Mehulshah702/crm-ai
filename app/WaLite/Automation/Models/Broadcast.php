<?php

namespace App\WaLite\Automation\Models;

use Illuminate\Database\Eloquent\Model;

class Broadcast extends Model
{
    protected $table = 'walite_broadcasts';

    protected $fillable = ['admin_id', 'account_id', 'name', 'template_id', 'body', 'media_path', 'media_mime', 'media_name',
        'pipeline_id', 'filters', 'status', 'scheduled_at', 'per_minute', 'daily_cap', 'total', 'sent', 'failed', 'replied',
        'started_at', 'finished_at', 'created_by', 'last_error'];

    protected $casts = ['filters' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public const STATUS = [
        'draft' => ['Draft', 'secondary'], 'scheduled' => ['Scheduled', 'info'], 'sending' => ['Sending', 'primary'],
        'paused' => ['Paused', 'warning'], 'done' => ['Finished', 'success'], 'cancelled' => ['Cancelled', 'secondary'],
    ];

    /** Hard limits for linked-device numbers (WhatsApp may ban numbers that send in bulk). */
    public const MAX_PER_MINUTE = 8;
    public const MAX_PER_DAY = 300;

    public function recipients()
    {
        return $this->hasMany(BroadcastRecipient::class);
    }

    public function account()
    {
        return $this->belongsTo(\App\WaLite\Models\WaLiteAccount::class, 'account_id')->withTrashed();
    }

    public function media(): ?array
    {
        return $this->media_path ? ['path' => $this->media_path, 'mime' => $this->media_mime, 'name' => $this->media_name] : null;
    }

    public function progress(): int
    {
        return $this->total ? (int) floor(($this->sent + $this->failed) * 100 / $this->total) : 0;
    }
}
