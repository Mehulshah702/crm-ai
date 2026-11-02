<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StageChangeRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_id',
        'name',
        'status',
        'trigger_pipeline_type',
        'trigger_pipeline_id',
        'trigger_stage_id',
        'action_move_lead',
        'action_move_pipeline_id',
        'action_move_stage_id',
        'action_label_change',
        'action_label_id',
        'action_transfer_user',
        'action_user_id',
        'action_reminder',
        'action_priority_change',
        'action_priority',
        'action_priority_shift',
        'action_send_email',
        'action_courier',
        'action_whatsapp_followup',
        'action_whatsapp_api',
        'action_sms',
        'action_delete_contact',
        'action_false_type',
        'action_false_pipeline_id',
        'action_false_stage_id',
        'reminder_details',
    ];

    protected $casts = [
        'action_move_lead'        => 'boolean',
        'action_label_change'     => 'boolean',
        'action_transfer_user'    => 'boolean',
        'action_reminder'         => 'boolean',
        'action_priority_change'  => 'boolean',
        'action_send_email'       => 'boolean',
        'action_courier'          => 'boolean',
        'action_whatsapp_followup'=> 'boolean',
        'action_whatsapp_api'     => 'boolean',
        'action_sms'              => 'boolean',
        'action_delete_contact'   => 'boolean',
    ];

    public function steps()
    {
        return $this->hasMany(StageChangeRuleStep::class)->orderBy('sort_order');
    }

    public function emailSteps()
    {
        return $this->hasMany(StageChangeRuleStep::class)->where('action_type', 'email')->orderBy('sort_order');
    }

    public function whatsappSteps()
    {
        return $this->hasMany(StageChangeRuleStep::class)->where('action_type', 'whatsapp')->orderBy('sort_order');
    }

    public function smsSteps()
    {
        return $this->hasMany(StageChangeRuleStep::class)->where('action_type', 'sms')->orderBy('sort_order');
    }

    public function actionLabel()
    {
        return $this->belongsTo(Tag::class, 'action_label_id');
    }

    public function actionUser()
    {
        return $this->belongsTo(User::class, 'action_user_id');
    }
}
