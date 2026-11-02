<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WhatsappFollowupTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'is_default',
        'created_by',
        'admin_id'
    ];

    public function items()
    {
        return $this->hasMany(WhatsappFollowupTemplateItem::class, 'whatsapp_followup_template_id');
    }
}
