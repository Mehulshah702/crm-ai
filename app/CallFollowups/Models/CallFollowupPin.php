<?php

namespace App\CallFollowups\Models;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** A customer a manager has pinned to one representative: their follow-ups always go to that person. */
class CallFollowupPin extends Model
{
    protected $table = 'call_followup_pins';

    protected $fillable = ['admin_id', 'contact_id', 'user_id', 'created_by'];

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
