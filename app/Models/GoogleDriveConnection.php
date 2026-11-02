<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GoogleDriveConnection extends Model
{
    use HasFactory;

    /** Mirrors the migration's column default — see GoogleSheetImport for why. */
    protected $attributes = [
        'status' => 'connected',
    ];

    protected $fillable = [
        'admin_id',
        'created_by',
        'google_email',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'scopes',
        'status',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'token_expires_at' => 'datetime',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function sheetImports()
    {
        return $this->hasMany(GoogleSheetImport::class);
    }

    public function needsReauth(): bool
    {
        return $this->status === 'needs_reauth';
    }
}
