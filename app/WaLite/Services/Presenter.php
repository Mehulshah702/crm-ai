<?php

namespace App\WaLite\Services;

use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;

/** JSON shapes used by the chat widgets. */
class Presenter
{
    public static function message(WaLiteMessage $m, ?WaLiteChat $chat = null): array
    {
        $chat = $chat ?: $m->chat;
        $sender = $m->from_me
            ? ($m->automation && str_starts_with($m->automation, 'bot:') ? 'Salesbot'
                : ($m->automation && str_starts_with($m->automation, 'broadcast:') ? 'Broadcast'.($m->sent_by_user_id ? ' · '.CrmBridge::userName($m->sent_by_user_id) : '')
                : ($m->sent_by_user_id ? CrmBridge::userName($m->sent_by_user_id) : 'From phone')))
            : ($chat ? $chat->displayName() : 'Customer');

        return [
            'id' => $m->id,
            'chat_id' => $m->chat_id,
            'from_me' => (bool) $m->from_me,
            'type' => $m->type,
            'body' => $m->revoked_at ? 'This message was deleted' : $m->body,
            'edited' => (bool) $m->edited_at,
            'edited_at' => optional($m->edited_at)->toIso8601String(),
            // The first text, when the message was edited on WhatsApp or from the CRM.
            'original_body' => $m->edited_at && ! $m->revoked_at ? $m->original_body : null,
            'deleted' => (bool) $m->revoked_at,
            'status' => $m->status,
            'sender' => $sender,
            'account' => $m->account ? $m->account->displayName() : null,
            'account_removed' => (bool) ($m->account && $m->account->trashed()),
            'time' => optional($m->sent_at)->toIso8601String(),
            'media_url' => $m->media_path ? route('walite.media', $m->id) : null,
            'media_name' => $m->media_name,
            'media_mime' => $m->media_mime,
            'media_missing' => in_array($m->type, ['image', 'video', 'audio', 'document', 'sticker'], true) && ! $m->media_path,
            'history' => (bool) $m->is_history,
            // A swipe-reply: the earlier message this one answers.
            'reply_to' => QuotedReply::forChat($m, $chat ? $chat->displayName() : null),
        ];
    }

    public static function chat(WaLiteChat $c): array
    {
        $lead = $c->lead_id ? CrmBridge::lead($c->lead_id) : null;

        return [
            'id' => $c->id,
            'name' => $c->displayName(),
            'phone' => $c->phone,
            'account_id' => $c->account_id,
            'account' => $c->account ? $c->account->displayName() : null,
            'account_removed' => (bool) ($c->account && $c->account->trashed()),
            'unread' => (int) $c->unread_count,
            'preview' => $c->last_message_preview,
            'time' => optional($c->last_message_at)->toIso8601String(),
            'lead' => $lead ? ['id' => $lead->id, 'title' => CrmBridge::leadTitle($lead), 'url' => CrmBridge::leadUrl($lead)] : null,
        ];
    }
}
