<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WhatsappFollowupTemplateItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'whatsapp_followup_template_id',
        'day_offset',
        'title',
        'link',
        'description',
        'ai_notes',
        'priority',
    ];

    public function template()
    {
        return $this->belongsTo(WhatsappFollowupTemplate::class, 'whatsapp_followup_template_id');
    }
}
