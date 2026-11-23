<?php

namespace App\WaLite\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A WhatsApp swipe-reply: which earlier message (in the same chat or group) a
 * message answers. The gateway gives us the quoted message's WhatsApp id
 * (quoted_wa_id) plus the type / text WhatsApp quoted; this looks the earlier
 * message up so the chat screens, the lead timeline, the MCP tools and the
 * webhooks can all show "↪ reply to …".
 */
class QuotedReply
{
    /** Per-request memo: "table:scopeId:waId" => row|false */
    private static array $memo = [];

    /** For a one-to-one chat message (walite_messages row or model). */
    public static function forChat(object $m, ?string $customerName = null): ?array
    {
        return self::resolve('walite_messages', 'chat_id', (int) $m->chat_id, $m, function ($q) use ($customerName) {
            return $q->from_me ? 'You' : ($customerName ?: 'Customer');
        });
    }

    /** For a group message (walite_group_messages row). */
    public static function forGroup(object $m): ?array
    {
        return self::resolve('walite_group_messages', 'group_id', (int) $m->group_id, $m, function ($q) {
            if ($q->from_me) {
                return 'You';
            }

            return $q->sender_name ?: ($q->sender_phone ? '+'.$q->sender_phone : 'Member');
        });
    }

    private static function resolve(string $table, string $scope, int $scopeId, object $m, callable $senderOf): ?array
    {
        $waId = $m->quoted_wa_id ?? null;
        if (empty($waId)) {
            return null;
        }

        $key = $table.':'.$scopeId.':'.$waId;
        if (! array_key_exists($key, self::$memo)) {
            if (count(self::$memo) > 2000) {
                self::$memo = [];
            }
            self::$memo[$key] = DB::table($table)->where($scope, $scopeId)->where('wa_message_id', $waId)->first() ?: false;
        }
        $q = self::$memo[$key] ?: null;

        $deleted = $q && ! empty($q->revoked_at);
        $text = $q ? ($deleted ? 'This message was deleted' : $q->body) : ($m->quoted_text ?? null);

        $out = array_filter([
            'message_id' => $q ? (int) $q->id : null,
            'wa_message_id' => $waId,
            'found' => (bool) $q,
            'from_me' => $q ? (bool) $q->from_me : null,
            'sender' => $q ? $senderOf($q) : null,
            'sender_phone' => $q->sender_phone ?? null,
            'type' => $q->type ?? ($m->quoted_type ?? null),
            'text' => $text,
            'quoted_text' => $m->quoted_text ?? null,
            'deleted' => $deleted ?: null,
            'has_media' => $q ? (bool) (($q->media_path ?? null) || ($q->media_pending ?? false)) : null,
            'file_name' => $q->media_name ?? null,
            'sent_at' => ($q && $q->sent_at) ? Carbon::parse($q->sent_at)->toIso8601String() : null,
        ], fn ($v) => $v !== null && $v !== '');
        $out['preview'] = self::preview($out);

        return $out;
    }

    /** One-line preview for UIs: "📷 Photo", "📄 price.pdf", or the text. */
    public static function preview(?array $r): ?string
    {
        if (! $r) {
            return null;
        }
        $icons = ['image' => '📷 Photo', 'video' => '🎥 Video', 'audio' => '🎤 Voice message', 'document' => '📄 Document', 'sticker' => 'Sticker'];
        $text = trim((string) ($r['text'] ?? ''));
        if ($text === '' && ! empty($r['file_name'])) {
            $text = '📄 '.$r['file_name'];
        }
        if ($text === '' && isset($icons[$r['type'] ?? ''])) {
            $text = $icons[$r['type']];
        }

        return $text !== '' ? mb_strimwidth($text, 0, 300, '…') : 'Earlier message';
    }

    /** The quoted fields to save on a message we send as a reply to $q (a walite_messages / walite_group_messages row). */
    public static function columnsFor(object $q): array
    {
        return [
            'quoted_wa_id' => $q->wa_message_id,
            'quoted_type' => $q->type ? substr((string) $q->type, 0, 20) : null,
            'quoted_text' => $q->body !== null ? mb_substr((string) $q->body, 0, 2000) : ($q->media_name ?? null),
        ];
    }
}
