<?php

namespace App\LeadMail\Models;

use Illuminate\Database\Eloquent\Model;

class MailAccount extends Model
{
    protected $table = 'lead_mail_accounts';

    protected $fillable = ['admin_id', 'name', 'from_email', 'from_name', 'driver', 'host', 'port', 'encryption',
        'username', 'password', 'signature', 'is_default', 'created_by',
        'oauth_refresh_token', 'oauth_access_token', 'oauth_expires_at', 'oauth_status'];

    protected $casts = [
        'password' => 'encrypted',
        'oauth_refresh_token' => 'encrypted',
        'oauth_access_token' => 'encrypted',
        'oauth_expires_at' => 'datetime',
        'is_default' => 'boolean',
        'port' => 'integer',
    ];

    protected $hidden = ['password', 'oauth_refresh_token', 'oauth_access_token'];

    public function isTest(): bool
    {
        return $this->driver === 'test';
    }

    public function isGoogle(): bool
    {
        return $this->driver === 'google';
    }

    public function needsReconnect(): bool
    {
        return $this->isGoogle() && $this->oauth_status === 'reconnect';
    }

    public function label(): string
    {
        return $this->name.' <'.$this->from_email.'>'.($this->isTest() ? ' — test mode' : '').($this->needsReconnect() ? ' — reconnect needed' : '');
    }
}
