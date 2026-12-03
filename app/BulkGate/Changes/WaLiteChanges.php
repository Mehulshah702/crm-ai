<?php

namespace App\BulkGate\Changes;

use App\Models\Lead;
use App\Services\Webhooks\WebhookPayload;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Support\Carbon;

/**
 * WhatsApp Lite (QR-linked numbers) in the change log:
 *
 *   walite.message.received / .sent            a new chat message (observer: created)
 *   walite.message.delivered / .read / .failed  the ticks of our own message (observer: updated;
 *                                               MessageIngestor only ever moves ticks forward,
 *                                               so each fires at most once)
 *   walite.group.message.received              a new message from someone in a shared group
 *                                               (WaLiteWebhooks::groupMessage calls groupMessage())
 *
 * History imports (is_history) are old messages, not news: never logged.
 */
class WaLiteChanges
{
    private const TICKS = ['delivered' => 'walite.message.delivered', 'read' => 'walite.message.read', 'failed' => 'walite.message.failed'];

    public function created(WaLiteMessage $message): void
    {
        if (Observers::off() || $message->is_history) {
            return;
        }
        $this->record($message, $message->from_me ? 'walite.message.sent' : 'walite.message.received');
    }

    public function updated(WaLiteMessage $message): void
    {
        if (Observers::off() || $message->is_history || ! $message->wasChanged('status')) {
            return;
        }
        $type = self::TICKS[(string) $message->status] ?? null;
        if ($type) {
            $this->record($message, $type, ['previous' => ['status' => $message->getOriginal('status')]]);
        }
    }

    /** A row just inserted into walite_group_messages (with its group row). */
    public static function groupMessage(object $row, object $group): void
    {
        if (Observers::off() || ! empty($row->is_history) || ! empty($row->from_me)) {
            return;
        }
        $leadId = $group->lead_id ? (int) $group->lead_id : null;

        ChangeLog::record((int) $group->admin_id, 'walite.group.message.received', 'walite_group_message', (int) $row->id, $leadId, fn () => [
            'message' => [
                'id' => (int) $row->id,
                'group_id' => (int) $group->id,
                'lead_id' => $leadId,
                'wa_message_id' => $row->wa_message_id,
                'direction' => 'inbound',
                'type' => $row->type,
                'body' => $row->body,
                'text' => $row->body,
                'media_url' => (! empty($row->media_path) || ! empty($row->media_pending)) ? self::url('groups.media', (int) $row->id) : null,
                'media_name' => $row->media_name,
                'media_mime' => $row->media_mime,
                'status' => $row->status,
                'sender' => ['phone' => $row->sender_phone, 'name' => $row->sender_name],
                'created_at' => $row->sent_at ? Carbon::parse($row->sent_at)->toIso8601String() : null,
            ],
            'group' => ['id' => (int) $group->id, 'jid' => $group->jid, 'name' => $group->subject],
            'lead' => self::lead($leadId),
        ]);
    }

    private function record(WaLiteMessage $m, string $type, array $extra = []): void
    {
        $account = WaLiteAccount::withTrashed()->find($m->account_id);
        if (! $account) {
            return;
        }
        $chat = WaLiteChat::find($m->chat_id);
        $leadId = $chat?->lead_id ? (int) $chat->lead_id : null;

        ChangeLog::record((int) $account->admin_id, $type, 'walite_message', (int) $m->id, $leadId, fn () => [
            'message' => [
                'id' => (int) $m->id,
                'chat_id' => (int) $m->chat_id,
                'lead_id' => $leadId,
                'wa_message_id' => $m->wa_message_id,
                'direction' => $m->from_me ? 'outbound' : 'inbound',
                'type' => $m->type,
                'body' => $m->revoked_at ? null : $m->body,
                'text' => $m->revoked_at ? null : $m->body,
                'media_url' => $m->media_path ? self::url('walite.media', (int) $m->id) : null,
                'media_name' => $m->media_name,
                'media_mime' => $m->media_mime,
                'status' => $m->status,
                'sent_by' => $m->sent_by_user_id ? WebhookPayload::userRef((int) $m->sent_by_user_id) : null,
                'catchup' => (bool) ($m->catchup ?? false),
                'created_in_setu_at' => $m->created_at ? $m->created_at->toIso8601String() : null,
                'created_at' => optional($m->sent_at ?? $m->created_at)->toIso8601String(),
            ],
            'chat' => $chat ? ['id' => $chat->id, 'jid' => $chat->jid, 'phone' => $chat->phone, 'name' => $chat->name] : null,
            'number' => ['id' => $account->id, 'name' => $account->name, 'phone' => $account->phone],
            'lead' => self::lead($leadId),
        ] + $extra);
    }

    private static function lead(?int $leadId): ?array
    {
        $lead = $leadId ? Lead::withoutGlobalScopes()->with('contact')->find($leadId) : null;

        return $lead ? WebhookPayload::leadSummary($lead) : null;
    }

    private static function url(string $route, int $id): ?string
    {
        try {
            return route($route, $id);
        } catch (\Throwable) {
            return null;
        }
    }
}
