<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CallOutcomeType extends Model
{
    use HasFactory;

    protected $table = 'call_outcome_types';

    protected $fillable = [
        'name',
        'admin_id',
        'created_by',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
