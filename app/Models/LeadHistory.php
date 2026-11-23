<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeadHistory extends Model
{
    protected $fillable = ['lead_id', 'user_id', 'action', 'description', 'meta'];

    protected $casts = ['meta' => 'array'];

    protected static function booted(): void
    {
        // A connected call closes today's call follow-up card for the lead.
        static::saved(function (LeadHistory $history) {
            \App\Services\CallFollowupAutoCloser::fromHistory($history);
        });
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
