<?php

namespace App\SetuSms;

use App\BulkGate\Changes\ChangeLog;
use App\Services\Webhooks\WebhookDispatcher;
use Illuminate\Support\Facades\Log;

/**
 * Webhook and change-log events for SMS conversations (Setu-SMS):
 *
 *   sms.received   a customer texted a lead          (live lane)
 *   sms.sent       SetuCRM handed an SMS to Setu-SMS (live lane)
 *   sms.failed     an SMS failed for good             (live lane)
 *   sms.delivered  the phone confirmed delivery       (normal lane: a tick, like walite.message.delivered)
 *
 * Fired from SmsEvents (Setu-SMS → POST api/setusms/events) and SetuSms::send. Never throws.
 */
class SmsWebhooks
{
    public const EVENTS = ['sms.received', 'sms.sent', 'sms.failed', 'sms.delivered'];

    /** @param array $sms message fields: id, phone, name, body, status, thread_id, ref, at… (nulls are dropped) */
    public static function fire(string $event, int $adminId, int $leadId, array $sms): void
    {
        if ($adminId <= 0) {
            return;
        }
        $sms = array_filter($sms, fn ($v) => $v !== null && $v !== '');
        $data = fn () => ['sms' => $sms + ['direction' => $event === 'sms.received' ? 'inbound' : 'outbound'], 'lead' => ['id' => $leadId]];

        try {
            app(WebhookDispatcher::class)->dispatchData($adminId, $event, $data);
        } catch (\Throwable $e) {
            Log::warning("SMS webhook {$event} skipped: ".$e->getMessage());
        }
        try {
            ChangeLog::record($adminId, $event, 'sms', (int) ($sms['id'] ?? 0), $leadId ?: null, $data);
        } catch (\Throwable $e) {
            Log::warning("SMS change event {$event} skipped: ".$e->getMessage());
        }
    }
}
