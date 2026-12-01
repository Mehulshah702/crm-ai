<?php

namespace App\SetuSms;

use Illuminate\Database\Eloquent\Model;

/** A customer SMS that Setu-SMS announced (once per message) and what the AI did with it. See the migration setusms_messenger_ai. */
class SmsInboundEvent extends Model
{
    protected $table = 'setusms_inbound_events';

    protected $guarded = [];
}
