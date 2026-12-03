<?php

namespace App\WaLite\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class WaLiteAccount extends Model
{
    use SoftDeletes;   // removed numbers are archived: their chats stay on the leads' timelines

    protected $table = 'walite_accounts';

    protected $fillable = [
        'admin_id', 'name', 'user_id', 'pipeline_id', 'new_lead_stage_id', 'session_key', 'phone', 'wa_name',
        'status', 'is_active', 'connected_at', 'status_changed_at', 'created_by', 'last_disconnected_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'connected_at' => 'datetime',
        'last_disconnected_at' => 'datetime',
        'status_changed_at' => 'datetime',
    ];

    public const STATUS_LABELS = [
        'idle' => ['Not connected', 'secondary'],
        'connecting' => ['Connecting…', 'info'],
        'qr' => ['Waiting for QR scan', 'warning'],
        'qr_timeout' => ['QR expired', 'secondary'],
        'connected' => ['Connected', 'success'],
        'reconnecting' => ['Reconnecting…', 'warning'],
        'logged_out' => ['Logged out', 'danger'],
    ];

    protected static function booted()
    {
        static::created(function (self $account) {
            if (! $account->session_key) {
                $account->session_key = 'acc-'.$account->id;
                $account->saveQuietly();
            }
        });
    }

    public function chats()
    {
        return $this->hasMany(WaLiteChat::class, 'account_id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status][0] ?? ucfirst((string) $this->status);
    }

    public function statusColor(): string
    {
        return self::STATUS_LABELS[$this->status][1] ?? 'secondary';
    }

    /** Label for history from a removed (archived) number. */
    public function displayName(): string
    {
        return $this->name.($this->trashed() ? ' (removed)' : '');
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }
}
