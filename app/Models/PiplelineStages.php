<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PiplelineStages extends Model
{
    protected $fillable = [
        'pipeline_id',
        'master_stage_id',
        'datasource_stage_id',
        'name',
        'position',
    ];

    public function masterStage()
    {
        return $this->belongsTo(self::class, 'master_stage_id');
    }

    public function childStages()
    {
        return $this->hasMany(self::class, 'master_stage_id');
    }

    public function pipeline()
    {
        return $this->belongsTo(Pipeline::class, 'pipeline_id')->withoutGlobalScope(Pipeline::DATASOURCE_SCOPE);
    }

    public function leads()
    {
        return $this->hasMany(Lead::class, 'stage_id')->orderByRaw("FIELD(priority, 'urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low')");
    }

    public function followupSetting()
    {
        return $this->hasOne(StageFollowupSetting::class, 'stage_id');
    }

    public function formulaRules()
    {
        return $this->hasMany(FormulaRule::class, 'trigger_stage_id');
    }
}
