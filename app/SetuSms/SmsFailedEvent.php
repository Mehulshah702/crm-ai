<?php

namespace App\SetuSms;

use Illuminate\Database\Eloquent\Model;

/** An SMS that failed for good, as Setu-SMS announced it (once per message), and who the bell was addressed to. See the migration setusms_failed_events. */
class SmsFailedEvent extends Model
{
    protected $table = 'setusms_failed_events';

    protected $guarded = [];
}
