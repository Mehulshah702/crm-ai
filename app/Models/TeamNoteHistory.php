<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TeamNoteHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'team_note_id',
        'admin_id',
        'changed_by',
        'action',
        'content',
        'attachments',
    ];

    protected $casts = [
        'attachments' => 'array',
    ];

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function teamNote()
    {
        return $this->belongsTo(TeamNote::class, 'team_note_id');
    }
}
