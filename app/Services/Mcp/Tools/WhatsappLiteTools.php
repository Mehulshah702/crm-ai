<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\User;
use App\SetuGroups\Services\Groups;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Mcp\Tools\Concerns\FetchesRemoteFiles;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use App\WaLite\Services\Sender;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * WhatsApp Lite (the QR-linked numbers): write to anyone or to a group, read the
 * conversation back, and edit or delete a message this number sent.
 *
 * Everything is scoped to the tenant's own numbers. Messages go out through the
 * same Sender / gateway the Inbox uses, so they are stored, appear on the lead's
 * timeline and make Salesbot step aside exactly like a message typed in the CRM.
 * WhatsApp itself decides how long an edit (about 15 minutes) or a delete for
 * everyone stays possible, and only the sending number can change a message.
 */
class WhatsappLiteTools implements ToolModule
{
    use ActsAsAdmin, FetchesRemoteFiles;

    private const MAX_FILE_KB = 16384;

    public function tools(): array
    {
        $int  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str  = fn (string $d) => ['type' => 'string', 'description' => $d];
        $bool = fn (string $d) => ['type' => 'boolean', 'description' => $d];
        $obj  = fn (array $props, array $required = []) => array_filter([
            'type'                 => 'object',
            'properties'           => $props ?: (object) [],
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);

        $account = $int('WhatsApp Lite number to use, from walite_list_accounts. Optional when the tenant has exactly one connected number.');
        $page    = [
            'limit'     => $int('How many messages, newest first. Default 30, max 100.'),
            'before_id' => $int('Only messages older than this message id, to page back.'),
        ];

        return [
            'walite_list_accounts' => [
                'description' => 'List the WhatsApp Lite numbers (QR-linked phones) of this account with their connection status. Use the id as account_id in the other walite_* tools.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->listAccounts($admin),
            ],

            // --- One-to-one chats
            'walite_send_message' => [
                'description' => 'Send a WhatsApp message from a WhatsApp Lite number to ANY phone number (or to an existing chat). Text, optionally with a picture/video/document from a public link. The number must be on WhatsApp. Returns the message_id to use with walite_edit_message / walite_delete_message.',
                'schema'      => $obj([
                    'phone'      => $str('Recipient with country code, e.g. 919876543210 (spaces, + and dashes are ignored). Give this or chat_id.'),
                    'chat_id'    => $int('An existing chat from walite_list_chats; its number is used.'),
                    'text'       => $str('Message text, up to 4096 characters. Becomes the caption when a file is attached.'),
                    'file_url'   => $str('Optional public http(s) link to an image, video, audio or document to send.'),
                    'file_name'  => $str('Optional file name shown to the recipient.'),
                    'account_id' => $account,
                ]),
                'handler'     => fn (User $admin, array $args) => $this->sendMessage($admin, $args),
            ],
            'walite_list_chats' => [
                'description' => 'List WhatsApp Lite one-to-one chats, most recent first, with the last message, unread count and the linked lead.',
                'schema'      => $obj([
                    'account_id' => $int('Only this number\'s chats.'),
                    'search'     => $str('Matches the contact name or phone number.'),
                    'unread'     => $bool('Only chats with unread messages.'),
                    'limit'      => $int('Default 30, max 100.'),
                    'page'       => $int('1-based page. Default 1.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->listChats($admin, $args),
            ],
            'walite_list_messages' => [
                'description' => 'Read the messages of one WhatsApp Lite chat, newest first. Identify the chat by chat_id, or by phone (plus account_id if the same person is in several numbers). mark_read clears the unread counter.',
                'schema'      => $obj([
                    'chat_id'    => $int('From walite_list_chats.'),
                    'phone'      => $str('The contact\'s phone number, instead of chat_id.'),
                    'account_id' => $int('With phone: which number\'s chat.'),
                    'mark_read'  => $bool('Default false.'),
                ] + $page),
                'handler'     => fn (User $admin, array $args) => $this->listMessages($admin, $args),
            ],
            'walite_edit_message' => [
                'description' => 'Change the text of a message that a WhatsApp Lite number sent to a chat. Only text messages sent from our side can be edited, and WhatsApp allows it for roughly 15 minutes after sending. The recipient sees "Edited".',
                'schema'      => $obj([
                    'message_id' => $int('The id from walite_send_message / walite_list_messages (not the WhatsApp id).'),
                    'text'       => $str('The new text.'),
                ], ['message_id', 'text']),
                'handler'     => fn (User $admin, array $args) => $this->editMessage($admin, $args),
            ],
            'walite_delete_message' => [
                'description' => 'Delete for everyone a message that a WhatsApp Lite number sent to a chat. The recipient sees "This message was deleted". Cannot be undone; WhatsApp limits how long after sending this works.',
                'schema'      => $obj(['message_id' => $int('The id from walite_send_message / walite_list_messages.')], ['message_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteMessage($admin, $args),
            ],

            // --- Groups
            'walite_list_groups' => [
                'description' => 'List the WhatsApp groups shared into the CRM (WhatsApp Lite → Groups) with the last message. Groups that were not shared stay private and are not listed.',
                'schema'      => $obj(['search' => $str('Matches the group name.'), 'limit' => $int('Default 50, max 200.')]),
                'handler'     => fn (User $admin, array $args) => $this->listGroups($admin, $args),
            ],
            'walite_send_group_message' => [
                'description' => 'Post a message in a WhatsApp group, from one of our WhatsApp Lite numbers that is a member of it. Text and/or a file from a public link. Fails if no connected number of ours is in the group, or the group only lets admins post and the number is not one.',
                'schema'      => $obj([
                    'group_id'   => $int('From walite_list_groups.'),
                    'text'       => $str('Message text, up to 4096 characters. Becomes the caption when a file is attached.'),
                    'file_url'   => $str('Optional public http(s) link to an image, video, audio or document.'),
                    'file_name'  => $str('Optional file name.'),
                    'account_id' => $int('Which of our numbers posts; must be a member of the group. Default: the group\'s posting number, else a connected member number.'),
                ], ['group_id']),
                'handler'     => fn (User $admin, array $args) => $this->sendGroupMessage($admin, $args),
            ],
            'walite_list_group_messages' => [
                'description' => 'Read the messages of a shared WhatsApp group, newest first, with the sender of each.',
                'schema'      => $obj(['group_id' => $int('From walite_list_groups.')] + $page, ['group_id']),
                'handler'     => fn (User $admin, array $args) => $this->listGroupMessages($admin, $args),
            ],
            'walite_edit_group_message' => [
                'description' => 'Change the text of a group message that one of our WhatsApp Lite numbers sent. Only our own text messages, within about 15 minutes of sending (WhatsApp\'s rule). Members see "Edited".',
                'schema'      => $obj([
                    'message_id' => $int('The id from walite_send_group_message / walite_list_group_messages.'),
                    'text'       => $str('The new text.'),
                ], ['message_id', 'text']),
                'handler'     => fn (User $admin, array $args) => $this->editGroupMessage($admin, $args),
            ],
            'walite_delete_group_message' => [
                'description' => 'Delete for everyone a group message that one of our WhatsApp Lite numbers sent. Members see "This message was deleted". Cannot be undone; WhatsApp limits how long after sending this works.',
                'schema'      => $obj(['message_id' => $int('The id from walite_send_group_message / walite_list_group_messages.')], ['message_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteGroupMessage($admin, $args),
            ],
        ];
    }

    /* ---------------- Numbers ---------------- */

    private function listAccounts(User $admin): array
    {
        $rows = WaLiteAccount::where('admin_id', $this->adminIdOf($admin))->orderBy('name')->get();

        return ['accounts' => $rows->map(fn (WaLiteAccount $a) => [
            'id'        => $a->id,
            'name'      => $a->name,
            'phone'     => $a->phone,
            'status'    => $a->status,
            'connected' => $a->isConnected(),
            'active'    => (bool) $a->is_active,
            'user_id'   => $a->user_id,
        ])->values()->all()];
    }

    private function account(User $admin, mixed $id, bool $needConnected = true): WaLiteAccount
    {
        $adminId = $this->adminIdOf($admin);
        if ($id) {
            $account = WaLiteAccount::where('admin_id', $adminId)->find((int) $id)
                ?? throw new McpToolException("account_id {$id} is not a WhatsApp Lite number of this account. Use walite_list_accounts.");
        } else {
            $connected = WaLiteAccount::where('admin_id', $adminId)->where('is_active', true)->where('status', 'connected')->get();
            if ($connected->count() !== 1) {
                throw new McpToolException($connected->isEmpty()
                    ? 'No WhatsApp Lite number is connected. Link one in WhatsApp Lite → Numbers.'
                    : 'Several numbers are connected; pass account_id (see walite_list_accounts).');
            }
            $account = $connected->first();
        }
        if ($needConnected && ! ($account->is_active && $account->isConnected())) {
            throw new McpToolException("The number {$account->name} is not connected (status: {$account->status}). Reconnect it in WhatsApp Lite → Numbers.");
        }

        return $account;
    }

    /* ---------------- Chats ---------------- */

    private function sendMessage(User $admin, array $args): array
    {
        $text = isset($args['text']) ? trim((string) $args['text']) : '';
        if (mb_strlen($text) > 4096) {
            throw new McpToolException('text is longer than 4096 characters.');
        }
        $fileUrl = trim((string) ($args['file_url'] ?? ''));
        if ($text === '' && $fileUrl === '') {
            throw new McpToolException('Provide text, file_url, or both.');
        }

        $chat = null;
        if (! empty($args['chat_id'])) {
            $chat = $this->chat($admin, $args['chat_id']);
            $account = $this->account($admin, $args['account_id'] ?? $chat->account_id);
            $to = $chat->phone ?: explode('@', $chat->jid)[0];
        } else {
            $to = CrmBridge::digits((string) ($args['phone'] ?? ''));
            if (strlen($to) < 8) {
                throw new McpToolException('Provide phone (with country code, e.g. 919876543210) or chat_id.');
            }
            $account = $this->account($admin, $args['account_id'] ?? null);
        }

        $file = $fileUrl !== '' ? $this->fetchAsUpload($fileUrl, 'file_url', self::MAX_FILE_KB, $args['file_name'] ?? null) : null;
        try {
            $message = $this->actingAs($admin, fn () => app(Sender::class)->send($account, $to, $text !== '' ? $text : null, $file));
        } catch (\Throwable $e) {
            throw new McpToolException($e->getMessage());
        } finally {
            if ($file) {
                $this->discardUploads($file);
            }
        }

        return ['sent' => true] + $this->presentMessage($message->load('chat'));
    }

    private function chat(User $admin, mixed $id): WaLiteChat
    {
        return WaLiteChat::whereIn('account_id', $this->accountIds($admin))->find((int) $id)
            ?? throw new McpToolException("chat_id {$id} was not found. Use walite_list_chats.");
    }

    private function accountIds(User $admin): array
    {
        return WaLiteAccount::withTrashed()->where('admin_id', $this->adminIdOf($admin))->pluck('id')->all() ?: [0];
    }

    private function listChats(User $admin, array $args): array
    {
        $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));
        $page  = max(1, (int) ($args['page'] ?? 1));
        $q = WaLiteChat::with('account')->whereIn('account_id', $this->accountIds($admin));
        if (! empty($args['account_id'])) {
            $q->where('account_id', (int) $args['account_id']);
        }
        if (! empty($args['unread'])) {
            $q->where('unread_count', '>', 0);
        }
        if ($term = trim((string) ($args['search'] ?? ''))) {
            $digits = CrmBridge::digits($term);
            $q->where(function ($w) use ($term, $digits) {
                $w->where('name', 'like', "%{$term}%");
                if ($digits !== '') {
                    $w->orWhere('phone', 'like', "%{$digits}%");
                }
            });
        }
        $rows = $q->orderByRaw('last_message_at IS NULL')->orderByDesc('last_message_at')->forPage($page, $limit)->get();

        return ['chats' => $rows->map(fn (WaLiteChat $c) => [
            'chat_id'      => $c->id,
            'name'         => $c->displayName(),
            'phone'        => $c->phone,
            'account_id'   => $c->account_id,
            'account'      => $c->account?->displayName(),
            'unread'       => (int) $c->unread_count,
            'last_message' => $c->last_message_preview,
            'last_at'      => $c->last_message_at?->toIso8601String(),
            'lead_id'      => $c->lead_id,
        ])->values()->all(), 'page' => $page];
    }

    private function listMessages(User $admin, array $args): array
    {
        if (! empty($args['chat_id'])) {
            $chat = $this->chat($admin, $args['chat_id']);
        } else {
            $key = CrmBridge::phoneKey(CrmBridge::digits((string) ($args['phone'] ?? '')));
            if (! $key) {
                throw new McpToolException('Provide chat_id, or phone.');
            }
            $q = WaLiteChat::whereIn('account_id', $this->accountIds($admin))->where('phone_key', $key);
            if (! empty($args['account_id'])) {
                $q->where('account_id', (int) $args['account_id']);
            }
            $chats = $q->get();
            if ($chats->isEmpty()) {
                throw new McpToolException('No chat with that number yet. Use walite_send_message to start one.');
            }
            if ($chats->count() > 1) {
                throw new McpToolException('That number is in several of our numbers\' chats; pass account_id or chat_id: '
                    .$chats->map(fn ($c) => "chat {$c->id} (account {$c->account_id})")->implode(', '));
            }
            $chat = $chats->first();
        }

        $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));
        $q = WaLiteMessage::where('chat_id', $chat->id);
        if (! empty($args['before_id'])) {
            $q->where('id', '<', (int) $args['before_id']);
        }
        $rows = $q->orderByDesc('sent_at')->orderByDesc('id')->limit($limit)->get();
        if (! empty($args['mark_read']) && $chat->unread_count) {
            $chat->update(['unread_count' => 0]);
        }

        return [
            'chat'     => ['chat_id' => $chat->id, 'name' => $chat->displayName(), 'phone' => $chat->phone, 'account_id' => $chat->account_id],
            'messages' => $rows->map(fn (WaLiteMessage $m) => $this->presentMessage($m, $chat))->values()->all(),
            'has_more' => $rows->count() === $limit,
        ];
    }

    private function ownMessage(User $admin, mixed $id, bool $forEdit): WaLiteMessage
    {
        $m = WaLiteMessage::with('chat')->whereIn('account_id', $this->accountIds($admin))->find((int) $id)
            ?? throw new McpToolException("message_id {$id} was not found. Use walite_list_messages.");

        return $this->assertChangeable($m, $forEdit);
    }

    /** Shared rules for chat and group rows: ours, not already deleted, text-only for edits. */
    private function assertChangeable(object $m, bool $forEdit): object
    {
        if (! $m->from_me) {
            throw new McpToolException('Only messages sent from our side can be '.($forEdit ? 'edited.' : 'deleted.'));
        }
        if ($m->revoked_at) {
            throw new McpToolException('That message was already deleted.');
        }
        if ($forEdit && $m->type !== 'text') {
            throw new McpToolException('Only plain text messages can be edited; a picture or file would have to be deleted and sent again.');
        }

        return $m;
    }

    private function editMessage(User $admin, array $args): array
    {
        $text = $this->newText($args);
        $m = $this->ownMessage($admin, $args['message_id'] ?? 0, true);
        $account = $this->account($admin, $m->account_id);
        $this->gateway(fn (GatewayClient $g) => $g->editMessage($account, $m->chat->jid, $m->wa_message_id, $text));

        $m->update(['body' => $text, 'edited_at' => now()]);
        $this->refreshChatPreview($m->chat);

        return ['edited' => true] + $this->presentMessage($m->fresh(), $m->chat);
    }

    private function deleteMessage(User $admin, array $args): array
    {
        $m = $this->ownMessage($admin, $args['message_id'] ?? 0, false);
        $account = $this->account($admin, $m->account_id);
        $this->gateway(fn (GatewayClient $g) => $g->deleteMessage($account, $m->chat->jid, $m->wa_message_id));

        $m->update(['revoked_at' => now()]);
        $this->refreshChatPreview($m->chat);

        return ['deleted' => true, 'message_id' => $m->id];
    }

    private function refreshChatPreview(WaLiteChat $chat): void
    {
        $last = WaLiteMessage::where('chat_id', $chat->id)->orderByDesc('sent_at')->orderByDesc('id')->first();
        if ($last) {
            $chat->update(['last_message_preview' => ($last->from_me ? 'You: ' : '').($last->revoked_at ? '🚫 Message deleted' : $last->preview())]);
        }
    }

    private function presentMessage(WaLiteMessage $m, ?WaLiteChat $chat = null): array
    {
        $chat = $chat ?: $m->chat;

        return [
            'message_id' => $m->id,
            'chat_id'    => $m->chat_id,
            'to'         => $chat?->phone,
            'from_me'    => (bool) $m->from_me,
            'type'       => $m->type,
            'text'       => $m->revoked_at ? null : $m->body,
            'file_name'  => $m->media_name,
            'status'     => $m->status,
            'edited'     => (bool) $m->edited_at,
            'deleted'    => (bool) $m->revoked_at,
            'sent_at'    => $m->sent_at?->toIso8601String(),
        ];
    }

    /* ---------------- Groups ---------------- */

    private function listGroups(User $admin, array $args): array
    {
        $limit = max(1, min(200, (int) ($args['limit'] ?? 50)));
        $ids   = Groups::visibleIds($admin);
        $q = DB::table('walite_groups')->whereIn('id', $ids ?: [0]);
        if ($term = trim((string) ($args['search'] ?? ''))) {
            $q->where('subject', 'like', "%{$term}%");
        }
        $rows = $q->orderByRaw('last_message_at IS NULL')->orderByDesc('last_message_at')->limit($limit)->get();

        return ['groups' => $rows->map(fn ($g) => [
            'group_id'     => (int) $g->id,
            'name'         => $g->subject ?: 'Group',
            'members'      => (int) $g->size,
            'admins_only'  => (bool) $g->announce,
            'last_message' => $g->last_preview,
            'last_at'      => $g->last_message_at ? Carbon::parse($g->last_message_at)->toIso8601String() : null,
            'lead_id'      => $g->lead_id ? (int) $g->lead_id : null,
        ])->values()->all()];
    }

    private function group(User $admin, mixed $id): object
    {
        try {
            return Groups::find((int) $id, $admin);
        } catch (HttpException $e) {
            throw new McpToolException("group_id {$id} was not found, or the group is not shared into the CRM. Use walite_list_groups.");
        }
    }

    private function isGroupAdmin(object $group, WaLiteAccount $account): bool
    {
        $key = CrmBridge::phoneKey($account->phone);

        return $key && DB::table('walite_group_members')->where('group_id', $group->id)->where('phone_key', $key)->whereNotNull('admin')->exists();
    }

    /** Which of our numbers posts: the one asked for (must be in the group), else the usual posting number, else any connected member. */
    private function postingAccount(User $admin, object $group, mixed $accountId): WaLiteAccount
    {
        if ($accountId) {
            $account = $this->account($admin, $accountId);
            $member = DB::table('walite_group_accounts')->where('group_id', $group->id)->where('account_id', $account->id)->where('is_member', 1)->exists();
            if (! $member) {
                throw new McpToolException("The number {$account->name} is not a member of this group.");
            }

            return $account;
        }
        $account = Groups::postingAccount($group, $admin);
        if (! $account || $account->status !== 'connected') {
            $account = null;
            foreach (DB::table('walite_group_accounts')->where('group_id', $group->id)->where('is_member', 1)->pluck('account_id') as $id) {
                $candidate = WaLiteAccount::where('admin_id', $this->adminIdOf($admin))->where('is_active', true)->where('status', 'connected')->find($id);
                if ($candidate) {
                    $account = $candidate;
                    break;
                }
            }
        }
        if (! $account) {
            throw new McpToolException('No connected number of ours is a member of this group, so nothing can be posted. Link a member\'s number in WhatsApp Lite → Numbers.');
        }

        return $account;
    }

    private function sendGroupMessage(User $admin, array $args): array
    {
        $g    = $this->group($admin, $args['group_id'] ?? 0);
        $text = isset($args['text']) ? trim((string) $args['text']) : '';
        if (mb_strlen($text) > 4096) {
            throw new McpToolException('text is longer than 4096 characters.');
        }
        $fileUrl = trim((string) ($args['file_url'] ?? ''));
        if ($text === '' && $fileUrl === '') {
            throw new McpToolException('Provide text, file_url, or both.');
        }
        $acc = $this->postingAccount($admin, $g, $args['account_id'] ?? null);
        if ($g->announce && ! $this->isGroupAdmin($g, $acc)) {
            throw new McpToolException("Only group admins can post in this group, and {$acc->name} is not one.");
        }

        $media = $upload = null;
        if ($fileUrl !== '') {
            $file = $this->fetchAsUpload($fileUrl, 'file_url', self::MAX_FILE_KB, $args['file_name'] ?? null);
            try {
                $bytes = file_get_contents($file->getRealPath());
                $mime  = $file->getMimeType() ?: 'application/octet-stream';
                $name  = $file->getClientOriginalName() ?: 'file';
                $path  = 'walite/groups/'.$g->id.'/'.date('Y/m').'/'.\Illuminate\Support\Str::random(8).'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
                Storage::disk(config('walite.media_disk', 'local'))->put($path, $bytes);
                $media  = ['base64' => base64_encode($bytes), 'mimetype' => $mime, 'filename' => $name];
                $upload = ['path' => $path, 'mime' => $mime, 'name' => mb_substr($name, 0, 250), 'size' => strlen($bytes),
                    'type' => str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : (str_starts_with($mime, 'audio/') ? 'audio' : 'document'))];
            } finally {
                $this->discardUploads($file);
            }
        }

        $sent = $this->gateway(fn (GatewayClient $gw) => $gw->sendGroup($acc, $g->jid, $text !== '' ? $text : null, $media));
        if (empty($sent['id'])) {
            throw new McpToolException('WhatsApp did not confirm the message.');
        }

        $now = now();
        $id = DB::table('walite_group_messages')->insertGetId([
            'group_id' => $g->id, 'wa_message_id' => substr((string) $sent['id'], 0, 100), 'account_id' => $acc->id,
            'sender_phone' => CrmBridge::digits($acc->phone) ?: null, 'sender_name' => $acc->name, 'from_me' => 1, 'sent_by_user_id' => $admin->id,
            'type' => $upload['type'] ?? 'text', 'body' => $text !== '' ? $text : null,
            'media_mime' => $upload['mime'] ?? null, 'media_name' => $upload['name'] ?? null, 'media_size' => $upload['size'] ?? null, 'media_path' => $upload['path'] ?? null,
            'status' => 'sent', 'sent_at' => isset($sent['timestamp']) ? Carbon::createFromTimestamp((int) $sent['timestamp']) : $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('walite_groups')->where('id', $g->id)->update([
            'last_message_at' => $now, 'last_preview' => mb_substr('You: '.Groups::preview($upload['type'] ?? 'text', $text, $upload['name'] ?? null), 0, 255), 'updated_at' => $now,
        ]);
        if ($g->lead_id && class_exists(\App\SetuPro\Services\Activity::class)) {
            try { \App\SetuPro\Services\Activity::touch((int) $g->lead_id); } catch (\Throwable $e) { /* ordering only */ }
        }

        return ['sent' => true, 'group' => $g->subject] + $this->presentGroupMessage(DB::table('walite_group_messages')->where('id', $id)->first());
    }

    private function listGroupMessages(User $admin, array $args): array
    {
        $g     = $this->group($admin, $args['group_id'] ?? 0);
        $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));
        $rows  = DB::table('walite_group_messages')->where('group_id', $g->id)
            ->when(! empty($args['before_id']), fn ($w) => $w->where('id', '<', (int) $args['before_id']))
            ->orderByDesc('sent_at')->orderByDesc('id')->limit($limit)->get();

        return [
            'group'    => ['group_id' => (int) $g->id, 'name' => $g->subject, 'members' => (int) $g->size],
            'messages' => $rows->map(fn ($m) => $this->presentGroupMessage($m))->values()->all(),
            'has_more' => $rows->count() === $limit,
        ];
    }

    private function ownGroupMessage(User $admin, mixed $id, bool $forEdit): array
    {
        $m = DB::table('walite_group_messages')->find((int) $id);
        $g = $m ? DB::table('walite_groups')->where('id', $m->group_id)->first() : null;
        if (! $m || ! $g || (int) $g->admin_id !== $this->adminIdOf($admin)) {
            throw new McpToolException("message_id {$id} was not found. Use walite_list_group_messages.");
        }
        $this->assertChangeable($m, $forEdit);
        if (! $m->account_id) {
            throw new McpToolException('This message has no sending number on record, so it cannot be changed from here.');
        }

        return [$m, $g, $this->account($admin, $m->account_id)];
    }

    private function editGroupMessage(User $admin, array $args): array
    {
        $text = $this->newText($args);
        [$m, $g, $account] = $this->ownGroupMessage($admin, $args['message_id'] ?? 0, true);
        $this->gateway(fn (GatewayClient $gw) => $gw->editMessage($account, $g->jid, $m->wa_message_id, $text));
        DB::table('walite_group_messages')->where('id', $m->id)->update(['body' => $text, 'edited_at' => now(), 'updated_at' => now()]);
        $this->refreshGroupPreview($g);

        return ['edited' => true] + $this->presentGroupMessage(DB::table('walite_group_messages')->where('id', $m->id)->first());
    }

    private function deleteGroupMessage(User $admin, array $args): array
    {
        [$m, $g, $account] = $this->ownGroupMessage($admin, $args['message_id'] ?? 0, false);
        $this->gateway(fn (GatewayClient $gw) => $gw->deleteMessage($account, $g->jid, $m->wa_message_id));
        DB::table('walite_group_messages')->where('id', $m->id)->update(['revoked_at' => now(), 'updated_at' => now()]);
        $this->refreshGroupPreview($g);

        return ['deleted' => true, 'message_id' => (int) $m->id];
    }

    private function refreshGroupPreview(object $g): void
    {
        $last = DB::table('walite_group_messages')->where('group_id', $g->id)->orderByDesc('sent_at')->orderByDesc('id')->first();
        if ($last) {
            $who = $last->from_me ? 'You' : ($last->sender_name ?: ($last->sender_phone ? '+'.$last->sender_phone : ''));
            $body = $last->revoked_at ? '🚫 Message deleted' : Groups::preview($last->type, $last->body, $last->media_name);
            DB::table('walite_groups')->where('id', $g->id)->update(['last_preview' => mb_substr(($who ? $who.': ' : '').$body, 0, 255), 'updated_at' => now()]);
        }
    }

    private function presentGroupMessage(object $m): array
    {
        return [
            'message_id' => (int) $m->id,
            'group_id'   => (int) $m->group_id,
            'from_me'    => (bool) $m->from_me,
            'sender'     => $m->from_me ? ($m->sender_name ?: 'Our number') : ($m->sender_name ?: ($m->sender_phone ? '+'.$m->sender_phone : 'Member')),
            'sender_phone' => $m->sender_phone,
            'type'       => $m->type,
            'text'       => ($m->revoked_at ?? null) ? null : $m->body,
            'file_name'  => $m->media_name,
            'status'     => $m->status,
            'edited'     => (bool) ($m->edited_at ?? null),
            'deleted'    => (bool) ($m->revoked_at ?? null),
            'sent_at'    => $m->sent_at ? Carbon::parse($m->sent_at)->toIso8601String() : null,
        ];
    }

    /* ---------------- Shared ---------------- */

    private function newText(array $args): string
    {
        $text = trim((string) ($args['text'] ?? ''));
        if ($text === '') {
            throw new McpToolException('text cannot be empty. Use the delete tool to remove a message.');
        }
        if (mb_strlen($text) > 4096) {
            throw new McpToolException('text is longer than 4096 characters.');
        }

        return $text;
    }

    /** Run a gateway call; its failures (not connected, WhatsApp refused the edit…) become a clear tool error. */
    private function gateway(\Closure $call): array
    {
        try {
            return $call(app(GatewayClient::class));
        } catch (\Throwable $e) {
            throw new McpToolException($e->getMessage());
        }
    }
}
