<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FormulaRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'admin_id',
        'status',
        'trigger_pipeline_id',
        'trigger_stage_id',
        'condition_followup_type',
        'condition_count',
        'action_true_pipeline_id',
        'action_true_stage_id',
        'action_true_label_id',
        'action_true_user_id',
        'action_true_priority',
        'action_true_priority_shift',
        'action_false_type',
        'action_false_pipeline_id',
        'action_false_stage_id',
        'action_true_email_marketing_template_id',
    ];

    public function triggerPipeline()
    {
        return $this->belongsTo(Pipeline::class, 'trigger_pipeline_id');
    }

    public function triggerStage()
    {
        return $this->belongsTo(PiplelineStages::class, 'trigger_stage_id');
    }

    public function actionTruePipeline()
    {
        return $this->belongsTo(Pipeline::class, 'action_true_pipeline_id');
    }

    public function actionTrueStage()
    {
        return $this->belongsTo(PiplelineStages::class, 'action_true_stage_id');
    }

    public function actionFalsePipeline()
    {
        return $this->belongsTo(Pipeline::class, 'action_false_pipeline_id');
    }

    public function actionFalseStage()
    {
        return $this->belongsTo(PiplelineStages::class, 'action_false_stage_id');
    }

    public function actionTrueEmailTemplate()
    {
        return $this->belongsTo(EmailMarketingTemplate::class, 'action_true_email_marketing_template_id');
    }

    public function actionTrueLabel()
    {
        return $this->belongsTo(Tag::class, 'action_true_label_id');
    }

    public function actionTrueUser()
    {
        return $this->belongsTo(User::class, 'action_true_user_id');
    }
}
