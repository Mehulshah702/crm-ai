<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'admin_id', 'created_by', 'product_api_source_id', 'external_id'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function apiSource()
    {
        return $this->belongsTo(ProductApiSource::class, 'product_api_source_id');
    }
}
