<?php

namespace App\WaLite\Services;

use App\Services\Webhooks\WaLiteWebhooks;
use App\SetuGroups\Services\Groups;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A WhatsApp Lite message was edited or deleted for everyone — on WhatsApp (by the
 * customer, a group member, or our own number from the phone) or from the CRM.
 *
 * The stored copy is updated (the first text is kept in original_body), the chat /
 * group preview follows, the screens pick it up on their next poll, and the webhooks
 * walite.message.edited / .deleted and walite.group.message.edited / .deleted fire.
 *
 * The gateway sends these as the 'message_changes' event:
 *   { kind: 'edit'|'delete', id: <original message id>, jid, group: bool, from_me, text, timestamp }
 * Repeats (WhatsApp reports an edit twice) are ignored: nothing changes, nothing fires.
 */
class MessageChanges
{
    public function fromGateway(WaLiteAccount $account, array $c): void
    {
        $id = (string) ($c['id'] ?? '');
        $kind = (string) ($c['kind'] ?? '');
        if ($id === '' || ! in_array($kind, ['edit', 'delete'], true)) {
            return;
        }
        $at = ! empty($c['timestamp']) ? Carbon::createFromTimestamp((int) $c['timestamp']) : now();
        $text = isset($c['text']) ? (string) $c['text'] : null;

        try {
            if (! empty($c['group'])) {
                $row = DB::table('walite_group_messages')->where('wa_message_id', $id)
                    ->whereIn('group_id', DB::table('walite_groups')->where('admin_id', $account->admin_id)->select('id'))
                    ->first();
                if ($row) {
                    $kind === 'edit' ? $this->editGroup($row, $text, $at) : $this->deleteGroup($row, $at);
                }

                return;
            }

            $message = WaLiteMessage::where('account_id', $account->id)->where('wa_message_id', $id)->first();
            if ($message) {
                $kind === 'edit' ? $this->editChat($message, $text, $at) : $this->deleteChat($message, $at);
            }
        } catch (\Throwable $e) {
            Log::error('[WaLite] message change '.$kind.' '.$id.' failed: '.$e->getMessage());
        }
    }

    /* ---------------- one-to-one chats ---------------- */

    public function editChat(WaLiteMessage $m, ?string $text, ?Carbon $at = null): bool
    {
        $text = $text !== null ? trim($text) : null;
        if ($m->revoked_at || $text === null || $text === '' || $text === (string) $m->body) {
            return false;
        }
        $previous = $m->body;
        $m->original_body = $m->original_body ?? $previous;
        $m->body = $text;
        $m->edited_at = $at ?: now();
        $m->save();

        $this->refreshChatPreview($m);
        $this->touchChatLead($m);
        WaLiteWebhooks::chatChange($m, 'edited', $previous);

        return true;
    }

    public function deleteChat(WaLiteMessage $m, ?Carbon $at = null): bool
    {
        if ($m->revoked_at) {
            return false;
        }
        $m->revoked_at = $at ?: now();
        $m->save();

        $this->refreshChatPreview($m);
        $this->touchChatLead($m);
        WaLiteWebhooks::chatChange($m, 'deleted', $m->body);

        return true;
    }

    /** An edit / delete is activity: the lead moves to the top of its stage. */
    private function touchChatLead(WaLiteMessage $m): void
    {
        $leadId = WaLiteChat::whereKey($m->chat_id)->value('lead_id');
        if ($leadId && class_exists(\App\SetuPro\Services\Activity::class)) {
            \App\SetuPro\Services\Activity::touch((int) $leadId);
        }
    }

    private function touchGroupLead(int $groupId): void
    {
        $leadId = DB::table('walite_groups')->where('id', $groupId)->value('lead_id');
        if ($leadId && class_exists(\App\SetuPro\Services\Activity::class)) {
            \App\SetuPro\Services\Activity::touch((int) $leadId);
        }
    }

    private function refreshChatPreview(WaLiteMessage $m): void
    {
        $last = WaLiteMessage::where('chat_id', $m->chat_id)->orderByDesc('sent_at')->orderByDesc('id')->first();
        if ($last && (int) $last->id === (int) $m->id) {
            WaLiteChat::whereKey($m->chat_id)->update([
                'last_message_preview' => mb_substr(($m->from_me ? 'You: ' : '').($m->revoked_at ? '🚫 Message deleted' : $m->preview()), 0, 255),
            ]);
        }
    }

    /* ---------------- groups ---------------- */

    public function editGroup(object $row, ?string $text, ?Carbon $at = null): bool
    {
        $text = $text !== null ? trim($text) : null;
        if (! empty($row->revoked_at) || $text === null || $text === '' || $text === (string) $row->body) {
            return false;
        }
        DB::table('walite_group_messages')->where('id', $row->id)->update([
            'original_body' => $row->original_body ?? $row->body,
            'body' => $text,
            'edited_at' => $at ?: now(),
            'updated_at' => now(),
        ]);

        $this->refreshGroupPreview((int) $row->group_id, (int) $row->id);
        $this->touchGroupLead((int) $row->group_id);
        WaLiteWebhooks::groupChange((int) $row->id, 'edited', $row->body);

        return true;
    }

    public function deleteGroup(object $row, ?Carbon $at = null): bool
    {
        if (! empty($row->revoked_at)) {
            return false;
        }
        DB::table('walite_group_messages')->where('id', $row->id)->update(['revoked_at' => $at ?: now(), 'updated_at' => now()]);

        $this->refreshGroupPreview((int) $row->group_id, (int) $row->id);
        $this->touchGroupLead((int) $row->group_id);
        WaLiteWebhooks::groupChange((int) $row->id, 'deleted', $row->body);

        return true;
    }

    private function refreshGroupPreview(int $groupId, int $messageId): void
    {
        $last = DB::table('walite_group_messages')->where('group_id', $groupId)->orderByDesc('sent_at')->orderByDesc('id')->first();
        if (! $last || (int) $last->id !== $messageId) {
            return;
        }
        $who = $last->from_me ? 'You' : ($last->sender_name ?: ($last->sender_phone ? '+'.$last->sender_phone : ''));
        $body = $last->revoked_at ? '🚫 Message deleted' : Groups::preview($last->type, $last->body, $last->media_name);
        DB::table('walite_groups')->where('id', $groupId)->update(['last_preview' => mb_substr(($who ? $who.': ' : '').$body, 0, 255), 'updated_at' => now()]);
    }
}
