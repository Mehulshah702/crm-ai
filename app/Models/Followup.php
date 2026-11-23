<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Followup extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'stage_id',
        'type',
        'followup_date',
        'title',
        'description',
        'ai_notes',
        'link',
        'priority',
        'status',
        'is_manual',
        'parent_followup_id',
        'completed_at',
        'created_by',
    ];

    protected $casts = [
        'followup_date' => 'datetime',
        'is_manual' => 'boolean',
    ];

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function stage()
    {
        return $this->belongsTo(PiplelineStages::class, 'stage_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parentFollowup()
    {
        return $this->belongsTo(Followup::class, 'parent_followup_id');
    }
}
