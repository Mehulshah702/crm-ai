<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConnectWebsite extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'url',
        'created_by',
        'admin_id',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function templates()
    {
        return $this->hasMany(EmailMarketingTemplate::class, 'connect_website_id');
    }
}
