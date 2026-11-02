<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notes extends Model
{
    use HasFactory;
    protected $fillable = ['lead_id', 'contact_id', 'pipeline_id', 'created_by', 'note'];

    public function contact()
    {
        return $this->belongsTo(\App\Models\Contact::class);
    }
}
