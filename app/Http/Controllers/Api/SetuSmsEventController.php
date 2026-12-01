<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\SetuSms\SmsEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/setusms/events: Setu-SMS announces what happened on its side. Signed (VerifySetuSmsSignature). Today one event: sms.inbound.
 * It answers 2xx when dealt with (or already dealt with), 404 when the lead is gone (final: Setu-SMS stops retrying), 5xx/other = try again.
 */
class SetuSmsEventController extends Controller
{
    public function receive(Request $request): JsonResponse
    {
        $v = $request->validate([
            'event' => 'required|in:sms.inbound',
            'admin_id' => 'required|integer', 'lead_id' => 'required|integer', 'message_id' => 'required|integer',
            'thread_id' => 'nullable|integer', 'phone' => 'nullable|string|max:40', 'name' => 'nullable|string|max:190', 'body' => 'nullable|string|max:2000',
            'received_at' => 'nullable|string|max:40', 'device_user_id' => 'nullable|integer',
        ]);
        [$status, $answer] = SmsEvents::inbound($v);

        return response()->json($answer, $status);
    }
}
