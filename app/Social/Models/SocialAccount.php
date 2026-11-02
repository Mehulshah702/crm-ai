<?php

namespace App\Social\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SocialAccount extends Model
{
    use SoftDeletes;   // disconnecting keeps conversations and lead history

    protected $table = 'social_accounts';

    protected $fillable = ['admin_id', 'provider', 'name', 'external_id', 'parent_external_id', 'username', 'avatar_url',
        'access_token', 'refresh_token', 'token_expires_at', 'settings', 'status', 'last_error', 'last_event_at', 'last_sync_at', 'created_by'];

    protected $casts = ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'settings' => 'array',
        'token_expires_at' => 'datetime', 'last_event_at' => 'datetime', 'last_sync_at' => 'datetime'];

    protected $hidden = ['access_token', 'refresh_token'];

    public const PROVIDERS = [
        'instagram' => 'Instagram',
        'facebook' => 'Facebook Messenger',
        'facebook_leads' => 'Facebook Lead Ads',
        'linkedin' => 'LinkedIn Lead Gen Forms',
        'indiamart' => 'IndiaMART',
    ];

    public function label(): string
    {
        return self::PROVIDERS[$this->provider] ?? ucfirst($this->provider);
    }

    public function setting(string $key, $default = null)
    {
        return ($this->settings ?? [])[$key] ?? $default;
    }

    public function isMessaging(): bool
    {
        return in_array($this->provider, ['instagram', 'facebook'], true);
    }
}
