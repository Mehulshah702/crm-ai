<?php

namespace App\Http\Middleware;

use App\SetuSms\SetuSms;
use Closure;
use Illuminate\Http\Request;

/**
 * Server-to-server calls FROM Setu-SMS (api/setusms/*): the body is signed with the secret both .env files share (SETU_SMS_SECRET here,
 * SETUCRM_SHARED_SECRET there).
 *   X-SetuSms-Timestamp  unix seconds (within 5 minutes)
 *   X-SetuSms-Signature  hex hmac-sha256 of "setusms-event.{timestamp}.{raw body}"
 * The "setusms-event." prefix keeps this signature apart from the ones SetuCRM makes towards Setu-SMS, so neither direction can be replayed as the other.
 */
class VerifySetuSmsSignature
{
    public function handle(Request $request, Closure $next)
    {
        $secret = (string) config('services.setu_sms.secret');
        if ($secret === '') {
            return response()->json(['message' => 'The link with Setu-SMS is switched off here (SETU_SMS_SECRET is empty).', 'code' => 'disabled'], 503);
        }
        $ts = (string) $request->header('X-SetuSms-Timestamp');
        $sig = (string) $request->header('X-SetuSms-Signature');
        if (! ctype_digit($ts) || abs(now()->timestamp - (int) $ts) > 300 || ! hash_equals(SetuSms::signEvent($ts, $request->getContent(), $secret), $sig)) {
            return response()->json(['message' => 'Bad signature.', 'code' => 'bad_signature'], 401);
        }

        return $next($request);
    }
}
