<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmailMarketingTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'connect_website_id',
        'admin_id',
        'external_id',
        'name',
    ];

    public function connectWebsite()
    {
        return $this->belongsTo(ConnectWebsite::class, 'connect_website_id');
    }
}
