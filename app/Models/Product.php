<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'sku',
        'name',
        'admin_id',
        'description',
        'mrp',
        'sale_price',
        'created_by',
        'product_api_source_id',
        'external_id',
        'synced_at',
    ];

    protected $casts = [
        'synced_at' => 'datetime',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function apiSource()
    {
        return $this->belongsTo(ProductApiSource::class, 'product_api_source_id');
    }

    /** True for rows a sync owns — edits to these are overwritten on the next run. */
    public function isSynced(): bool
    {
        return $this->product_api_source_id !== null && $this->external_id !== null;
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
