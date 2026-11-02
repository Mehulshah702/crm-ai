<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CallReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_history_id',
        'lead_id',
        'outcome_type',
        'notes',
        'created_by',
    ];

    public function leadHistory()
    {
        return $this->belongsTo(LeadHistory::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
