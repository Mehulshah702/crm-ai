<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DataSourcePipeline extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'admin_id', 'created_by'];

    public function stages()
    {
        return $this->hasMany(DataSourceStage::class, 'datasource_pipeline_id')->orderBy('position');
    }

    public function sources()
    {
        return $this->hasMany(Source::class, 'datasource_pipeline_id');
    }
}
