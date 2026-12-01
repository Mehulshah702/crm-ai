<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DataSourceStage extends Model
{
    use HasFactory;

    protected $fillable = [
        'datasource_pipeline_id', 
        'name', 
        'position',
        'connection_type',
        'source_id',
        'target_pipeline_id',
        'target_stage_id',
        'google_spreadsheet_id',
        'google_sheet_name',
        'google_service_account_json',
        'google_column_mapping',
        'webhook_url',
        'webhook_secret',
        'webhook_column_mapping',
        'meta_detail_key',
        'last_processed_row'
    ];

    protected $casts = [
        'google_column_mapping' => 'array',
        'webhook_column_mapping' => 'array',
    ];

    public function pipeline()
    {
        return $this->belongsTo(DataSourcePipeline::class, 'datasource_pipeline_id');
    }

    public function source()
    {
        return $this->belongsTo(Source::class);
    }

    /** The sales pipeline its incoming contacts are sent to, if connected. */
    public function targetPipeline()
    {
        return $this->belongsTo(Pipeline::class, 'target_pipeline_id');
    }

    /** The sales pipeline stage its incoming contacts are sent to, if connected. */
    public function targetStage()
    {
        return $this->belongsTo(PiplelineStages::class, 'target_stage_id');
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class, 'datasource_stage_id');
    }
}
