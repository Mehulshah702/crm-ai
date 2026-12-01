<?php

namespace App\SetuSms;

use App\Jobs\SmsAutoReplyJob;
use App\Models\Lead;
use App\Services\AiReplyResolver;
use App\Services\NotificationService;
use Illuminate\Support\Facades\Log;

/**
 * What SetuCRM does when Setu-SMS announces that a customer texted a lead (POST api/setusms/events, event "sms.inbound"; see SmsCrmEvents on the other side).
 *  1. remember the message (once: Setu-SMS retries a call it did not hear back from, the second time changes nothing),
 *  2. raise the lead's bell notification, which is also what lights the pipeline card and the Messenger tab's badge,
 *  3. when the company has switched AI auto-reply on, queue the (delayed) reply job.
 * The conversation itself stays in Setu-SMS; nothing is copied here.
 */
class SmsEvents
{
    /** @return array{0: int, 1: array} HTTP status and answer */
    public static function inbound(array $p): array
    {
        $adminId = (int) $p['admin_id'];
        $lead = Lead::where('admin_id', $adminId)->find((int) $p['lead_id']);
        if (! $lead) {
            return [404, ['message' => 'That lead does not exist in this company.', 'code' => 'no_lead']];
        }

        $event = SmsInboundEvent::createOrFirst(['admin_id' => $adminId, 'sms_message_id' => (int) $p['message_id']],
            ['lead_id' => $lead->id, 'phone' => mb_substr((string) ($p['phone'] ?? ''), 0, 32)]);
        if (! $event->wasRecentlyCreated) {
            return [200, ['ok' => true, 'duplicate' => true]];
        }

        $who = trim((string) ($p['name'] ?? '')) ?: ($lead->contact?->name ?: (string) ($p['phone'] ?? 'a customer'));
        NotificationService::raise([
            'admin_id' => $adminId, 'channel' => 'sms', 'type' => 'sms_reply', 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id,
            'title' => 'New SMS reply from '.$who, 'body' => (string) ($p['body'] ?? ''),
            'meta' => ['customer_name' => $who, 'phone' => $p['phone'] ?? null, 'sms_message_id' => (int) $p['message_id'], 'thread_id' => $p['thread_id'] ?? null],
        ]);

        self::queueReply($event);

        return [202, ['ok' => true]];
    }

    /** Auto-reply is a company choice, off until someone turns it on (SMS Templates → AI replies by SMS). */
    private static function queueReply(SmsInboundEvent $event): void
    {
        try {
            $settings = SmsAiSettings::forAdmin((int) $event->admin_id);
            if (! $settings->auto_reply) {
                $event->update(['ai_outcome' => 'skipped:auto_off']);

                return;
            }
            if (! AiReplyResolver::isConfigured()) {
                $event->update(['ai_outcome' => 'skipped:ai_not_configured', 'ai_detail' => 'AI_REPLY_ENABLED is off on this server']);

                return;
            }
            $event->update(['ai_outcome' => 'pending']);
            SmsAutoReplyJob::dispatch((int) $event->id)->delay(now()->addSeconds(max(0, (int) $settings->auto_delay_seconds)));
        } catch (\Throwable $e) {
            // announcing must never fail because of the AI: the notification is already raised
            Log::warning('SetuSms: could not queue the auto-reply for event #'.$event->id.': '.$e->getMessage());
        }
    }
}
