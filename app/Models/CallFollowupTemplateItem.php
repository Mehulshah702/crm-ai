<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CallFollowupTemplateItem extends Model
{
    use HasFactory;

    const PRIORITIES = [
        'urgent_high' => 'Urgent High',
        'very_high' => 'Very High',
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
        'very_low' => 'Very Low',
    ];

    protected $fillable = [
        'call_followup_template_id',
        'day_offset',
        'title',
        'description',
        'ai_notes',
        'priority',
    ];

    public function template()
    {
        return $this->belongsTo(CallFollowupTemplate::class, 'call_followup_template_id');
    }
}
