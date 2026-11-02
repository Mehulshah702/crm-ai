<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WhatsappApiTemplate extends Model
{
    use HasFactory;

    protected $fillable = ['admin_id', 'name', 'template_name', 'namespace', 'template_components', 'ai_hint'];

    protected $casts = ['template_components' => 'array'];
}
