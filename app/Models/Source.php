<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Source extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'admin_id', 'created_by', 'datasource_pipeline_id'];

    public function pipeline()
    {
        return $this->belongsTo(DataSourcePipeline::class, 'datasource_pipeline_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function contacts()
    {
        return $this->hasMany(Contact::class);
    }
}
