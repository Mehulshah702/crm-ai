<?php

namespace App\SetuSms;

use App\Jobs\SmsAutoReplyJob;
use App\Models\Lead;
use App\Models\User;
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

        // keyed by company + the sending database's own name + the SMS number: the numbers repeat if Setu-SMS's database is ever recreated (see the migration
        // setusms_instance_in_event_keys); a Setu-SMS that sends no instance keeps the old key (instance '')
        $event = SmsInboundEvent::createOrFirst(['admin_id' => $adminId, 'instance' => self::instance($p), 'sms_message_id' => (int) $p['message_id']],
            ['lead_id' => $lead->id, 'phone' => mb_substr((string) ($p['phone'] ?? ''), 0, 32)]);
        if (! $event->wasRecentlyCreated) {
            return [200, ['ok' => true, 'duplicate' => true]];
        }

        $who = trim((string) ($p['name'] ?? '')) ?: ($lead->contact?->name ?: (string) ($p['phone'] ?? 'a customer'));
        SmsWebhooks::fire('sms.received', $adminId, (int) $lead->id, [
            'id' => (int) $p['message_id'], 'phone' => $p['phone'] ?? null, 'name' => $p['name'] ?? null, 'body' => $p['body'] ?? null,
            'thread_id' => $p['thread_id'] ?? null, 'received_at' => $p['received_at'] ?? null, 'status' => 'received',
        ]);
        NotificationService::raise([
            'admin_id' => $adminId, 'channel' => 'sms', 'type' => 'sms_reply', 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id,
            'title' => 'New SMS reply from '.$who, 'body' => (string) ($p['body'] ?? ''),
            'meta' => ['customer_name' => $who, 'phone' => $p['phone'] ?? null, 'sms_message_id' => (int) $p['message_id'], 'thread_id' => $p['thread_id'] ?? null],
        ]);

        self::queueReply($event);

        return [202, ['ok' => true]];
    }

    /**
     * "sms.failed": an SMS failed for good (no signal after the last try, expired in the queue, the phone never confirmed it). The person who wrote it
     * gets a bell (addressed to them alone: meta.notify_user_ids); when the AI or a stage rule sent it nobody wrote it, so the lead's owner gets it.
     * Nobody to name (no author left in the company, the lead has no owner) = everyone who may see the lead, as for any other notification.
     * It opens the lead's Messenger tab, where the message shows with its red mark and the phone's reason.
     *
     * @return array{0: int, 1: array} HTTP status and answer
     */
    public static function failed(array $p): array
    {
        $adminId = (int) $p['admin_id'];
        $lead = Lead::where('admin_id', $adminId)->find((int) $p['lead_id']);
        if (! $lead) {
            return [404, ['message' => 'That lead does not exist in this company.', 'code' => 'no_lead']];
        }

        $recipient = self::recipient($lead, (string) ($p['source'] ?? ''), (int) ($p['author_user_id'] ?? 0));
        $event = SmsFailedEvent::createOrFirst(['admin_id' => $adminId, 'instance' => self::instance($p), 'sms_message_id' => (int) $p['message_id']],
            ['lead_id' => $lead->id, 'notified_user_id' => $recipient, 'source' => mb_substr((string) ($p['source'] ?? ''), 0, 20) ?: null]);
        if (! $event->wasRecentlyCreated) {
            return [200, ['ok' => true, 'duplicate' => true]];
        }

        $who = trim((string) ($p['name'] ?? '')) ?: ($lead->contact?->name ?: (string) ($p['phone'] ?? 'a customer'));
        $reason = trim((string) ($p['error'] ?? '')) ?: 'The phone could not send it.';
        SmsWebhooks::fire('sms.failed', $adminId, (int) $lead->id, [
            'id' => (int) $p['message_id'], 'phone' => $p['phone'] ?? null, 'name' => $p['name'] ?? null, 'body' => $p['body'] ?? null,
            'thread_id' => $p['thread_id'] ?? null, 'error' => $reason, 'source' => $p['source'] ?? null, 'failed_at' => $p['failed_at'] ?? null, 'status' => 'failed',
        ]);
        NotificationService::raise([
            'admin_id' => $adminId, 'channel' => 'sms', 'type' => 'sms_failed', 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id,
            'title' => 'SMS to '.$who.' failed',
            'body' => $reason.' — “'.mb_strimwidth(trim((string) ($p['body'] ?? '')), 0, 120, '…').'”',
            'meta' => array_filter(['customer_name' => $who, 'phone' => $p['phone'] ?? null, 'sms_message_id' => (int) $p['message_id'], 'thread_id' => $p['thread_id'] ?? null,
                'notify_user_ids' => $recipient ? [$recipient] : null], fn ($v) => $v !== null),
        ]);

        return [202, ['ok' => true]];
    }

    /**
     * "sms.delivered": the phone confirmed the customer received an SMS. Only a webhook / change event (a tick, normal
     * lane); sent once per message even if Setu-SMS repeats the call.
     *
     * @return array{0: int, 1: array}
     */
    public static function delivered(array $p): array
    {
        $adminId = (int) $p['admin_id'];
        $lead = Lead::where('admin_id', $adminId)->find((int) $p['lead_id']);
        if (! $lead) {
            return [404, ['message' => 'That lead does not exist in this company.', 'code' => 'no_lead']];
        }
        if (! \Illuminate\Support\Facades\Cache::add('setusms:delivered:'.$adminId.':'.(int) $p['message_id'], 1, now()->addDays(2))) {
            return [200, ['ok' => true, 'duplicate' => true]];
        }
        SmsWebhooks::fire('sms.delivered', $adminId, (int) $lead->id, [
            'id' => (int) $p['message_id'], 'phone' => $p['phone'] ?? null, 'thread_id' => $p['thread_id'] ?? null,
            'delivered_at' => $p['delivered_at'] ?? null, 'status' => 'delivered',
        ]);

        return [202, ['ok' => true]];
    }

    /**
     * "sms.read": someone read the chat in the Setu-SMS app or on its Chats page. Their bell items for this lead's SMS are read, so the board card stops
     * glowing for them (as if they had opened the Messenger tab). Idempotent; nothing to answer for but "ok".
     *
     * @return array{0: int, 1: array}
     */
    public static function read(array $p): array
    {
        $adminId = (int) $p['admin_id'];
        $lead = Lead::where('admin_id', $adminId)->find((int) $p['lead_id']);
        if (! $lead || ! self::inCompany((int) $p['user_id'], $adminId)) {
            return [200, ['ok' => true, 'ignored' => true]];
        }

        return [200, ['ok' => true, 'marked' => SmsUnread::markRead($lead, (int) $p['user_id'])]];
    }

    /** The random name of the Setu-SMS database that sent the event ('' from a Setu-SMS older than the separate database). */
    private static function instance(array $p): string
    {
        return mb_substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($p['instance'] ?? '')), 0, 32);
    }

    /** Who a failed SMS's bell is addressed to: its author when a person wrote it, else the lead's owner, else nobody in particular (null). */
    private static function recipient(Lead $lead, string $source, int $authorId): ?int
    {
        $adminId = (int) $lead->admin_id;
        if ($source === 'manual' && $authorId && self::inCompany($authorId, $adminId)) {
            return $authorId;
        }
        $owner = (int) $lead->assigned_to;

        return $owner && self::inCompany($owner, $adminId) ? $owner : null;
    }

    private static function inCompany(int $userId, int $adminId): bool
    {
        return $userId > 0 && User::where('id', $userId)->where(fn ($q) => $q->where('admin_id', $adminId)->orWhere('id', $adminId))->exists();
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
