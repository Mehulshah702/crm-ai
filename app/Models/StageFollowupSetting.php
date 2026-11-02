<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StageFollowupSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'stage_id',
        'lead_limit',
        'call_followup_template_id',
        'whatsapp_followup_template_id',
        'created_by',
        'admin_id'
    ];

    public function stage()
    {
        return $this->belongsTo(PiplelineStages::class, 'stage_id');
    }

    public function callTemplate()
    {
        return $this->belongsTo(CallFollowupTemplate::class, 'call_followup_template_id');
    }

    public function whatsappTemplate()
    {
        return $this->belongsTo(WhatsappFollowupTemplate::class, 'whatsapp_followup_template_id');
    }
}
