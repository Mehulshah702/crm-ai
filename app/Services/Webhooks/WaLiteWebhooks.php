<?php

namespace App\Services\Webhooks;

use App\Models\Lead;
use App\Models\User;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Webhook events for WhatsApp Lite (QR-linked numbers):
 *
 *   walite.message.received / walite.message.sent              one-to-one chats
 *   walite.group.message.received / walite.group.message.sent  shared WhatsApp groups
 *
 * Chat messages are Eloquent models, so WaLiteMessageWebhookObserver calls
 * chatMessage(). Group messages are written with the query builder (no model
 * events), so each place that inserts one calls groupMessage() with the new id.
 *
 * History imports (is_history) are never sent: they are old messages, not news.
 * Neither method ever throws.
 */
class WaLiteWebhooks
{
    public static function chatMessage(WaLiteMessage $message): void
    {
        try {
            if ($message->is_history) {
                return;
            }

            $account = WaLiteAccount::withTrashed()->find($message->account_id);
            if (! $account) {
                return;
            }

            app(WebhookDispatcher::class)->dispatchData(
                (int) $account->admin_id,
                $message->from_me ? 'walite.message.sent' : 'walite.message.received',
                fn () => self::chatPayload($message, $account)
            );
        } catch (\Throwable $e) {
            Log::warning('WALite chat webhook skipped: '.$e->getMessage());
        }
    }

    /** Call right after a row is inserted into walite_group_messages. */
    public static function groupMessage(int $messageId): void
    {
        try {
            $row = DB::table('walite_group_messages')->where('id', $messageId)->first();
            if (! $row || $row->is_history) {
                return;
            }

            $group = DB::table('walite_groups')->where('id', $row->group_id)->first();
            if (! $group) {
                return;
            }

            app(WebhookDispatcher::class)->dispatchData(
                (int) $group->admin_id,
                $row->from_me ? 'walite.group.message.sent' : 'walite.group.message.received',
                fn () => self::groupPayload($row, $group)
            );
        } catch (\Throwable $e) {
            Log::warning('WALite group webhook skipped: '.$e->getMessage());
        }
    }

    private static function chatPayload(WaLiteMessage $message, WaLiteAccount $account): array
    {
        $chat = WaLiteChat::find($message->chat_id);

        return [
            'message' => [
                'id' => $message->id,
                'wa_message_id' => $message->wa_message_id,
                'direction' => $message->from_me ? 'outbound' : 'inbound',
                'type' => $message->type,
                'body' => $message->body,
                'media_name' => $message->media_name,
                'media_mime' => $message->media_mime,
                'status' => $message->status,
                'sent_at' => optional($message->sent_at)->toIso8601String(),
                'sent_by' => self::user($message->sent_by_user_id),
                // Swipe-reply: the earlier message this one answers (null for a normal message).
                'is_reply' => (bool) $message->quoted_wa_id,
                'reply_to' => \App\WaLite\Services\QuotedReply::forChat($message, $chat?->displayName()),
            ],
            'chat' => $chat ? [
                'id' => $chat->id,
                'jid' => $chat->jid,
                'phone' => $chat->phone,
                'name' => $chat->name,
            ] : null,
            'number' => self::number($account),
            'lead' => self::lead($chat?->lead_id),
        ];
    }

    private static function groupPayload(object $row, object $group): array
    {
        $account = $row->account_id ? WaLiteAccount::withTrashed()->find($row->account_id) : null;

        return [
            'message' => [
                'id' => (int) $row->id,
                'wa_message_id' => $row->wa_message_id,
                'direction' => $row->from_me ? 'outbound' : 'inbound',
                'type' => $row->type,
                'body' => $row->body,
                'media_name' => $row->media_name,
                'media_mime' => $row->media_mime,
                'status' => $row->status,
                'sent_at' => $row->sent_at ? Carbon::parse($row->sent_at)->toIso8601String() : null,
                'sender' => [
                    'phone' => $row->sender_phone,
                    'name' => $row->sender_name,
                    'jid' => $row->sender_jid,
                ],
                'sent_by' => self::user($row->sent_by_user_id),
                // Swipe-reply: the earlier group message this one answers (null for a normal message).
                'is_reply' => ! empty($row->quoted_wa_id),
                'reply_to' => \App\WaLite\Services\QuotedReply::forGroup($row),
            ],
            'group' => [
                'id' => (int) $group->id,
                'jid' => $group->jid,
                'name' => $group->subject,
                'size' => $group->size !== null ? (int) $group->size : null,
            ],
            'number' => $account ? self::number($account) : null,
            'lead' => self::lead($group->lead_id),
        ];
    }

    private static function number(WaLiteAccount $account): array
    {
        return ['id' => $account->id, 'name' => $account->name, 'phone' => $account->phone];
    }

    private static function user($userId): ?array
    {
        $user = $userId ? User::find($userId) : null;

        return $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email] : null;
    }

    private static function lead($leadId): ?array
    {
        $lead = $leadId ? Lead::withTrashed()->find($leadId) : null;

        return $lead ? WebhookPayload::leadSummary($lead) : null;
    }
}
