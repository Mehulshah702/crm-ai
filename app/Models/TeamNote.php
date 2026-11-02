<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TeamNote extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'admin_id',
        'created_by',
        'content',
        'attachments',
        'pinned',
    ];

    protected $casts = [
        'attachments' => 'array',
        'pinned' => 'boolean',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function histories()
    {
        return $this->hasMany(TeamNoteHistory::class)->orderByDesc('created_at');
    }
}
