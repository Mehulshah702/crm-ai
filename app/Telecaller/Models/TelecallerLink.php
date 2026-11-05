<?php

namespace App\Telecaller\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Which SetuCRM record a Telecaller record became: kind "lead" → lead, "task" (scheduled call) and
 * "lead_followup" (a lead's next follow-up date) → follow-up, "note" and "lead_note" → note.
 */
class TelecallerLink extends Model
{
    protected $fillable = ['kind', 'external_id', 'admin_id', 'lead_id', 'followup_id', 'note_id', 'remote_updated_at'];

    protected $casts = ['remote_updated_at' => 'datetime'];

    public static function lookup(string $kind, $externalId): ?self
    {
        return $externalId ? self::where('kind', $kind)->where('external_id', (int) $externalId)->first() : null;
    }
}
