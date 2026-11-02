<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A product catalogue endpoint an admin syncs from.
 *
 * @see \App\Services\ProductApiSyncService for the pull itself.
 */
class ProductApiSource extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'url',
        'admin_id',
        'created_by',
        'last_synced_at',
        'last_sync_result',
    ];

    protected $casts = [
        'last_synced_at' => 'datetime',
    ];

    public function products()
    {
        return $this->hasMany(Product::class, 'product_api_source_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Host only — the full URL carries an API key and should not be on screen. */
    public function getHostAttribute(): string
    {
        return parse_url($this->url, PHP_URL_HOST) ?: $this->url;
    }
}
