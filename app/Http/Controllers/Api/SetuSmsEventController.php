<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\SetuSms\SmsEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/setusms/events: Setu-SMS announces what happened on its side. Signed (VerifySetuSmsSignature). Three events:
 *   sms.inbound  a customer texted a lead back (badge, bell, AI)      sms.failed  an SMS failed for good (bell for its writer)
 *   sms.read     someone read the chat in the app / on the Chats page (the lead's SMS bell items are read for them)
 * It answers 2xx when dealt with (or already dealt with), 404 when the lead is gone (final: Setu-SMS stops retrying), 5xx/other = try again.
 */
class SetuSmsEventController extends Controller
{
    public function receive(Request $request): JsonResponse
    {
        $event = $request->validate(['event' => 'required|in:sms.inbound,sms.failed,sms.read,sms.delivered'])['event'];
        // instance = the random name of the Setu-SMS database (its SMS numbers are only unique inside it); absent from a Setu-SMS older than the separate database
        $common = ['admin_id' => 'required|integer', 'lead_id' => 'required|integer', 'thread_id' => 'nullable|integer', 'instance' => 'nullable|string|max:64'];

        return match ($event) {
            'sms.failed' => $this->answer(SmsEvents::failed($request->validate($common + [
                'message_id' => 'required|integer', 'phone' => 'nullable|string|max:40', 'name' => 'nullable|string|max:190', 'body' => 'nullable|string|max:2000',
                'error' => 'nullable|string|max:300', 'source' => 'nullable|string|max:20', 'author_user_id' => 'nullable|integer', 'failed_at' => 'nullable|string|max:40',
            ]))),
            'sms.delivered' => $this->answer(SmsEvents::delivered($request->validate($common + [
                'message_id' => 'required|integer', 'phone' => 'nullable|string|max:40', 'delivered_at' => 'nullable|string|max:40',
            ]))),
            'sms.read' => $this->answer(SmsEvents::read($request->validate($common + ['user_id' => 'required|integer']))),
            default => $this->answer(SmsEvents::inbound($request->validate($common + [
                'message_id' => 'required|integer', 'phone' => 'nullable|string|max:40', 'name' => 'nullable|string|max:190', 'body' => 'nullable|string|max:2000',
                'received_at' => 'nullable|string|max:40', 'device_user_id' => 'nullable|integer',
            ]))),
        };
    }

    /** @param array{0: int, 1: array} $result */
    private function answer(array $result): JsonResponse
    {
        return response()->json($result[1], $result[0]);
    }
}
