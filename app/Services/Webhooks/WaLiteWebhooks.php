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
 *   walite.message.edited / walite.message.deleted             a chat message edited / deleted for everyone
 *   walite.group.message.received / walite.group.message.sent  shared WhatsApp groups
 *   walite.group.message.edited / walite.group.message.deleted a group message edited / deleted for everyone
 *   walite.account.status_changed                               a number's connection status changed
 *   walite.gateway.memory                                       the gateway's memory level changed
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
    /** Gateway code / reason of the status change being saved, per account id (see withStatusContext). */
    private static array $statusContext = [];

    /**
     * Run $save (an update of the account's status) with the gateway's code and reason at hand, so
     * walite.account.status_changed can carry them.
     */
    public static function withStatusContext(WaLiteAccount $account, array $context, \Closure $save): mixed
    {
        $previous = self::$statusContext[$account->id] ?? null;
        self::$statusContext[$account->id] = $context;
        try {
            return $save();
        } finally {
            if ($previous === null) {
                unset(self::$statusContext[$account->id]);
            } else {
                self::$statusContext[$account->id] = $previous;
            }
        }
    }

    /**
     * walite.account.status_changed: a number's status really changed (connected, reconnecting, logged out,
     * banned...). Called by WaLiteAccountWebhookObserver only when the saved status differs from the old one,
     * so the gateway's periodic status report never fires it.
     */
    public static function accountStatus(WaLiteAccount $account, ?string $oldStatus): void
    {
        try {
            $context = self::$statusContext[$account->id] ?? ['source' => 'crm'];
            app(WebhookDispatcher::class)->dispatchData(
                (int) $account->admin_id,
                'walite.account.status_changed',
                fn () => [
                    'number' => self::number($account) + ['session_key' => $account->session_key, 'is_active' => (bool) $account->is_active],
                    'old_status' => $oldStatus,
                    'new_status' => (string) $account->status,
                    'code' => isset($context['code']) ? (int) $context['code'] : null,
                    'reason' => $context['reason'] ?? null,
                    'hint' => $context['hint'] ?? null,
                    'source' => $context['source'] ?? 'crm',   // gateway = reported by the gateway; crm = changed in SetuCRM
                    'changed_at' => optional($account->status_changed_at)->toIso8601String() ?? now()->toIso8601String(),
                    'connected_at' => optional($account->connected_at)->toIso8601String(),
                    'last_disconnected_at' => optional($account->last_disconnected_at)->toIso8601String(),
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('WALite account status webhook skipped: '.$e->getMessage());
        }
    }

    /**
     * walite.gateway.memory: the gateway's memory level changed (normal / clean). The gateway is shared by every
     * company that has a WhatsApp Lite number, so each of them is told.
     */
    public static function gatewayMemory(array $data): void
    {
        try {
            $payload = [
                'from' => $data['from'] ?? null,
                'to' => $data['to'] ?? null,
                'at' => $data['at'] ?? now()->toIso8601String(),
                'rss_mb' => isset($data['rss_mb']) ? (int) $data['rss_mb'] : null,
                'heap_used_mb' => isset($data['heap_used_mb']) ? (int) $data['heap_used_mb'] : null,
                'external_mb' => isset($data['external_mb']) ? (int) $data['external_mb'] : null,
                'array_buffers_mb' => isset($data['array_buffers_mb']) ? (int) $data['array_buffers_mb'] : null,
            ];
            $adminIds = WaLiteAccount::query()->distinct()->pluck('admin_id');
            foreach ($adminIds as $adminId) {
                app(WebhookDispatcher::class)->dispatchData((int) $adminId, 'walite.gateway.memory', $payload);
            }
        } catch (\Throwable $e) {
            Log::warning('WALite gateway memory webhook skipped: '.$e->getMessage());
        }
    }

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

            // Change log (bulk gate); does nothing while it is switched off.
            \App\BulkGate\Changes\WaLiteChanges::groupMessage($row, $group);

            app(WebhookDispatcher::class)->dispatchData(
                (int) $group->admin_id,
                $row->from_me ? 'walite.group.message.sent' : 'walite.group.message.received',
                fn () => self::groupPayload($row, $group)
            );
        } catch (\Throwable $e) {
            Log::warning('WALite group webhook skipped: '.$e->getMessage());
        }
    }

    /**
     * A chat message was edited or deleted for everyone: walite.message.edited / walite.message.deleted.
     * The payload is the usual message payload plus "change" (kind, previous text, when).
     */
    public static function chatChange(WaLiteMessage $message, string $kind, ?string $previousBody): void
    {
        try {
            $account = WaLiteAccount::withTrashed()->find($message->account_id);
            if (! $account || $message->is_history) {
                return;
            }
            app(WebhookDispatcher::class)->dispatchData(
                (int) $account->admin_id,
                'walite.message.'.$kind,
                fn () => self::chatPayload($message, $account) + ['change' => self::change($kind, $previousBody, $message->edited_at, $message->revoked_at, $message->original_body)]
            );
        } catch (\Throwable $e) {
            Log::warning('WALite chat change webhook skipped: '.$e->getMessage());
        }
    }

    /** A group message was edited or deleted for everyone: walite.group.message.edited / .deleted. */
    public static function groupChange(int $messageId, string $kind, ?string $previousBody): void
    {
        try {
            $row = DB::table('walite_group_messages')->where('id', $messageId)->first();
            $group = $row ? DB::table('walite_groups')->where('id', $row->group_id)->first() : null;
            if (! $row || ! $group || $row->is_history) {
                return;
            }
            app(WebhookDispatcher::class)->dispatchData(
                (int) $group->admin_id,
                'walite.group.message.'.$kind,
                fn () => self::groupPayload($row, $group) + ['change' => self::change($kind, $previousBody, $row->edited_at, $row->revoked_at, $row->original_body ?? null)]
            );
        } catch (\Throwable $e) {
            Log::warning('WALite group change webhook skipped: '.$e->getMessage());
        }
    }

    private static function change(string $kind, ?string $previousBody, $editedAt, $revokedAt, ?string $originalBody): array
    {
        $iso = fn ($v) => $v ? Carbon::parse($v)->toIso8601String() : null;

        return [
            'kind' => $kind,                          // edited | deleted
            'previous_body' => $previousBody,         // the text just before this change
            'original_body' => $originalBody,         // the first text, before any edit
            'edited_at' => $iso($editedAt),
            'deleted_at' => $iso($revokedAt),
        ];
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
                'body' => $message->revoked_at ? null : $message->body,
                'edited' => (bool) $message->edited_at,
                'deleted' => (bool) $message->revoked_at,
                'media_name' => $message->media_name,
                'media_mime' => $message->media_mime,
                'status' => $message->status,
                'sent_at' => optional($message->sent_at)->toIso8601String(),
                'sent_by' => self::user($message->sent_by_user_id),
                // Swipe-reply: the earlier message this one answers (null for a normal message).
                'is_reply' => (bool) $message->quoted_wa_id,
                // Re-delivered by WhatsApp after a reconnect and handled as bulk (old news), and when Setu stored it.
                'catchup' => (bool) $message->catchup,
                'created_in_setu_at' => optional($message->created_at)->toIso8601String(),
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
                'body' => ! empty($row->revoked_at) ? null : $row->body,
                'edited' => ! empty($row->edited_at),
                'deleted' => ! empty($row->revoked_at),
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
