<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\User;
use App\SetuGroups\Services\GroupIngestor;
use App\SetuGroups\Services\Groups;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Mcp\Tools\Concerns\FetchesRemoteFiles;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use App\WaLite\Services\LeadSettings;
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

        $dates = [
            'since' => $str('From this date/time (e.g. 2026-11-01 or 2026-11-01 09:00).'),
            'until' => $str('Up to this date/time (a plain date includes that whole day).'),
        ];

        return [
            'walite_list_accounts' => [
                'description' => 'List the WhatsApp Lite numbers (QR-linked phones) of this account with their connection status, employee and where leads from their new chats go. stats:true adds chat, unread, today\'s message and WhatsApp-lead counts per number. Use the id as account_id in the other walite_* tools.',
                'schema'      => $obj([
                    'stats'           => $bool('Add counts per number (chats, unread, messages today in/out, new chats today, leads from new chats). Default false.'),
                    'include_removed' => $bool('Also list removed (archived) numbers, whose history is kept. Default false.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->listAccounts($admin, $args),
            ],
            'walite_check_number' => [
                'description' => 'Check whether a phone number has WhatsApp (asked through one of our connected WhatsApp Lite numbers), and whether we already have a chat or lead for it.',
                'schema'      => $obj([
                    'phone'      => $str('Number with country code, e.g. 919876543210.'),
                    'account_id' => $account,
                ], ['phone']),
                'handler'     => fn (User $admin, array $args) => $this->checkNumber($admin, $args),
            ],

            // --- One-to-one chats
            'walite_send_message' => [
                'description' => 'Send a WhatsApp message from a WhatsApp Lite number to ANY phone number (or to an existing chat). Text, optionally with a picture/video/document from a public link. The number must be on WhatsApp (walite_check_number). Returns the message_id to use with walite_edit_message / walite_delete_message, and the chat\'s lead_id (a new number gets a lead only when "outgoing" is on in walite_get_lead_settings).',
                'schema'      => $obj([
                    'phone'      => $str('Recipient with country code, e.g. 919876543210 (spaces, + and dashes are ignored). Give this or chat_id.'),
                    'chat_id'    => $int('An existing chat from walite_list_chats; its number is used.'),
                    'text'       => $str('Message text, up to 4096 characters. Becomes the caption when a file is attached.'),
                    'file_url'   => $str('Optional public http(s) link to an image, video, audio or document to send.'),
                    'file_name'  => $str('Optional file name shown to the recipient.'),
                    'account_id' => $account,
                    'reply_to_message_id' => $int('Optional: send as a WhatsApp reply (swipe-reply) to this earlier message of the same chat (message_id from walite_list_messages). The recipient sees the quoted message.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->sendMessage($admin, $args),
            ],
            'walite_list_chats' => [
                'description' => 'List WhatsApp Lite one-to-one chats (the inbox), most recent first, with the last message, unread count, the number it is on and the linked lead with its pipeline and stage. Filter by our number (account_id), unread, linked / not linked to a lead, a lead\'s pipeline or stage, waiting for our reply, leads made from new chats, or last-message date.',
                'schema'      => $obj([
                    'account_id'     => $int('Only this number\'s chats (walite_list_accounts).'),
                    'search'         => $str('Matches the contact name or phone number.'),
                    'unread'         => $bool('Only chats with unread messages.'),
                    'linked'         => $bool('true: only chats linked to a lead; false: only chats with no lead.'),
                    'lead_id'        => $int('Only the chats of this lead.'),
                    'pipeline_id'    => $int('Only chats whose lead is in this pipeline.'),
                    'stage_id'       => $int('Only chats whose lead is in this stage.'),
                    'awaiting_reply' => $bool('Only chats whose last message is from the customer (we have not answered yet).'),
                    'whatsapp_leads' => $bool('Only chats whose lead was created from a new WhatsApp chat.'),
                    'include_removed_numbers' => $bool('Also chats of removed (archived) numbers. Default false (account_id of a removed number still lists its chats).'),
                    'limit'          => $int('Default 30, max 100.'),
                    'page'           => $int('1-based page. Default 1.'),
                ] + $dates),
                'handler'     => fn (User $admin, array $args) => $this->listChats($admin, $args),
            ],
            'walite_get_chat' => [
                'description' => 'One WhatsApp Lite chat in full: the contact, which of our numbers it is on, the linked lead (pipeline, stage, responsible, link), message counts, first and last message, and the same person\'s chats on our other numbers. By chat_id, or by phone (plus account_id when several of our numbers talk to that person).',
                'schema'      => $obj([
                    'chat_id'    => $int('From walite_list_chats.'),
                    'phone'      => $str('The contact\'s phone number, instead of chat_id.'),
                    'account_id' => $int('With phone: which number\'s chat.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->getChat($admin, $args),
            ],
            'walite_list_messages' => [
                'description' => 'Read a WhatsApp conversation, newest first. By chat_id, or by phone: with phone the person\'s chats on ALL our numbers are read together (each message says which number) unless account_id picks one. Page back with before_id, poll with after_id. mark_read clears the unread counters. A swipe-reply has reply_to: the earlier message it answers (message_id, type, text, has_media), so a reply to a photo or file can be understood.',
                'schema'      => $obj([
                    'chat_id'    => $int('From walite_list_chats.'),
                    'phone'      => $str('The contact\'s phone number, instead of chat_id.'),
                    'account_id' => $int('With phone: only this number\'s chat.'),
                    'after_id'   => $int('Only messages newer than this message id (for polling).'),
                    'search'     => $str('Only messages whose text contains this.'),
                    'from_me'    => $bool('true: only our messages; false: only theirs.'),
                    'mark_read'  => $bool('Default false.'),
                ] + $dates + $page),
                'handler'     => fn (User $admin, array $args) => $this->listMessages($admin, $args),
            ],
            'walite_search_messages' => [
                'description' => 'Search the text of WhatsApp Lite messages across chats (newest first), optionally only on one of our numbers, one chat or a date range. Each hit names the chat, the contact and the number.',
                'schema'      => $obj([
                    'q'          => $str('Text to find (at least 2 characters).'),
                    'account_id' => $int('Only this number\'s chats.'),
                    'chat_id'    => $int('Only this chat.'),
                    'from_me'    => $bool('true: only our messages; false: only theirs.'),
                    'limit'      => $int('Default 30, max 100.'),
                    'before_id'  => $int('Only messages older than this message id, to page back.'),
                ] + $dates, ['q']),
                'handler'     => fn (User $admin, array $args) => $this->searchMessages($admin, $args),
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
                    'reply_to_message_id' => $int('Optional: post as a WhatsApp reply to this earlier message of the group (message_id from walite_list_group_messages).'),
                ], ['group_id']),
                'handler'     => fn (User $admin, array $args) => $this->sendGroupMessage($admin, $args),
            ],
            'walite_list_group_messages' => [
                'description' => 'Read the messages of a shared WhatsApp group, newest first, with the sender of each. A swipe-reply has reply_to: the earlier message it answers (message_id, sender, type, text, has_media - fetch its file with walite_get_media).',
                'schema'      => $obj(['group_id' => $int('From walite_list_groups.')] + $page, ['group_id']),
                'handler'     => fn (User $admin, array $args) => $this->listGroupMessages($admin, $args),
            ],
            'walite_get_media' => [
                'description' => 'Get the photo, PDF or other file of a WhatsApp Lite message (a group message from walite_list_group_messages, or a chat message from walite_list_messages) as base64, e.g. to read a bilty photo. Only messages with has_media:true have a file. Files over 16 MB are refused.',
                'schema'      => $obj([
                    'message_id' => $int('The message id.'),
                    'source'     => ['type' => 'string', 'enum' => ['group', 'chat'], 'description' => 'group (default) for walite_list_group_messages ids, chat for walite_list_messages ids.'],
                ], ['message_id']),
                'handler'     => fn (User $admin, array $args) => $this->getMedia($admin, $args),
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

    private function listAccounts(User $admin, array $args = []): array
    {
        $adminId = $this->adminIdOf($admin);
        $q = WaLiteAccount::where('admin_id', $adminId);
        if (! empty($args['include_removed'])) {
            $q->withTrashed();
        }
        $rows = $q->orderByRaw('deleted_at IS NOT NULL')->orderBy('name')->get();
        $users = CrmBridge::users($adminId);
        $settings = LeadSettings::get($adminId);
        $stats = ! empty($args['stats']) ? $this->accountStats($rows->pluck('id')->all()) : null;

        return [
            'accounts' => $rows->map(fn (WaLiteAccount $a) => [
                'id'        => $a->id,
                'name'      => $a->name,
                'phone'     => $a->phone,
                'wa_name'   => $a->wa_name,
                'status'    => $a->trashed() ? 'removed' : $a->status,
                'connected' => ! $a->trashed() && $a->isConnected(),
                'active'    => (bool) $a->is_active,
                'user_id'   => $a->user_id,
                'employee'  => $a->user_id ? ($users[$a->user_id] ?? null) : null,
                'new_leads_go_to' => $a->trashed() ? null : ($settings['enabled'] ? CrmBridge::describeRoute($a, $settings) : 'no new leads (switched off)'),
            ] + ($stats ? ['stats' => $stats[$a->id] ?? null] : []))->values()->all(),
            'unread_total' => (int) WaLiteChat::whereIn('account_id', $rows->pluck('id')->all() ?: [0])->sum('unread_count'),
        ];
    }

    /** Per-number counts for walite_list_accounts stats:true. */
    private function accountStats(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $today = now()->startOfDay();
        $chats = WaLiteChat::whereIn('account_id', $ids)->groupBy('account_id')
            ->selectRaw('account_id, COUNT(*) AS chats, SUM(unread_count > 0) AS unread_chats, SUM(unread_count) AS unread_messages, SUM(created_at >= ?) AS new_chats_today, MAX(last_message_at) AS last_message_at', [$today])
            ->get()->keyBy('account_id');
        $msgs = WaLiteMessage::whereIn('account_id', $ids)->where('sent_at', '>=', $today)->groupBy('account_id')
            ->selectRaw('account_id, SUM(from_me = 0) AS received_today, SUM(from_me = 1) AS sent_today')->get()->keyBy('account_id');
        $leads = DB::table('walite_lead_origins')->whereIn('account_id', $ids)->groupBy('account_id')
            ->selectRaw('account_id, COUNT(*) AS total, SUM(created_at >= ?) AS today', [$today])->get()->keyBy('account_id');

        $out = [];
        foreach ($ids as $id) {
            $c = $chats[$id] ?? null;
            $m = $msgs[$id] ?? null;
            $l = $leads[$id] ?? null;
            $out[$id] = [
                'chats'            => (int) ($c->chats ?? 0),
                'unread_chats'     => (int) ($c->unread_chats ?? 0),
                'unread_messages'  => (int) ($c->unread_messages ?? 0),
                'new_chats_today'  => (int) ($c->new_chats_today ?? 0),
                'received_today'   => (int) ($m->received_today ?? 0),
                'sent_today'       => (int) ($m->sent_today ?? 0),
                'leads_from_new_chats' => (int) ($l->total ?? 0),
                'leads_from_new_chats_today' => (int) ($l->today ?? 0),
                'last_message_at'  => ! empty($c->last_message_at) ? Carbon::parse($c->last_message_at)->toIso8601String() : null,
            ];
        }

        return $out;
    }

    private function checkNumber(User $admin, array $args): array
    {
        $digits = CrmBridge::digits((string) ($args['phone'] ?? ''));
        if (strlen($digits) < 8) {
            throw new McpToolException('Give phone with country code, e.g. 919876543210.');
        }
        $account = $this->account($admin, $args['account_id'] ?? null);
        $result = $this->gateway(fn (GatewayClient $g) => $g->checkNumber($account, $digits));
        $key = CrmBridge::phoneKey($digits);
        $chats = WaLiteChat::whereIn('account_id', $this->accountIds($admin))->where('phone_key', $key)->get(['id', 'account_id', 'lead_id']);
        $lead = $chats->firstWhere('lead_id')?->lead_id ? CrmBridge::lead($chats->firstWhere('lead_id')->lead_id, $this->adminIdOf($admin)) : CrmBridge::findLeadForPhone($key, $account);

        return [
            'phone'       => $result['phone'] ?? $digits,
            'on_whatsapp' => (bool) ($result['exists'] ?? false),
            'checked_with' => ['account_id' => $account->id, 'name' => $account->name],
            'chats'       => $chats->map(fn ($c) => ['chat_id' => $c->id, 'account_id' => $c->account_id])->values()->all(),
            'lead'        => $lead ? ['id' => (int) $lead->id, 'title' => CrmBridge::leadTitle($lead)] : null,
        ];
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

        $replyTo = null;
        if (! empty($args['reply_to_message_id'])) {
            $replyTo = WaLiteMessage::find((int) $args['reply_to_message_id']);
            if (! $replyTo || ! $chat || (int) $replyTo->chat_id !== (int) $chat->id) {
                throw new McpToolException('reply_to_message_id must be a message of the same chat; pass chat_id too.');
            }
        }

        $file = $fileUrl !== '' ? $this->fetchAsUpload($fileUrl, 'file_url', self::MAX_FILE_KB, $args['file_name'] ?? null) : null;
        try {
            $message = $this->actingAs($admin, fn () => app(Sender::class)->send($account, $to, $text !== '' ? $text : null, $file, $replyTo));
        } catch (\Throwable $e) {
            throw new McpToolException($e->getMessage());
        } finally {
            if ($file) {
                $this->discardUploads($file);
            }
        }

        $message->load('chat', 'account');

        return ['sent' => true] + $this->presentMessage($message) + ['lead_id' => $message->chat?->lead_id];
    }

    private function chat(User $admin, mixed $id): WaLiteChat
    {
        return WaLiteChat::with('account')->whereIn('account_id', $this->accountIds($admin))->find((int) $id)
            ?? throw new McpToolException("chat_id {$id} was not found. Use walite_list_chats.");
    }

    private function accountIds(User $admin): array
    {
        return WaLiteAccount::withTrashed()->where('admin_id', $this->adminIdOf($admin))->pluck('id')->all() ?: [0];
    }

    private function listChats(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));
        $page  = max(1, (int) ($args['page'] ?? 1));
        $accountIds = ! empty($args['include_removed_numbers']) || ! empty($args['account_id'])
            ? $this->accountIds($admin)
            : (WaLiteAccount::where('admin_id', $adminId)->pluck('id')->all() ?: [0]);
        $q = WaLiteChat::with('account')->whereIn('account_id', $accountIds);
        if (! empty($args['account_id'])) {
            $q->where('account_id', (int) $args['account_id']);
        }
        if (! empty($args['unread'])) {
            $q->where('unread_count', '>', 0);
        }
        if (isset($args['linked'])) {
            $args['linked'] ? $q->whereNotNull('lead_id') : $q->whereNull('lead_id');
        }
        if (! empty($args['lead_id'])) {
            $q->where('lead_id', (int) $args['lead_id']);
        }
        if (! empty($args['pipeline_id']) || ! empty($args['stage_id'])) {
            $q->whereIn('lead_id', DB::table('leads')->where('admin_id', $adminId)->whereNull('deleted_at')
                ->when(! empty($args['pipeline_id']), fn ($w) => $w->where('pipeline_id', (int) $args['pipeline_id']))
                ->when(! empty($args['stage_id']), fn ($w) => $w->where('stage_id', (int) $args['stage_id']))
                ->select('id'));
        }
        if (! empty($args['whatsapp_leads'])) {
            $q->whereIn('lead_id', DB::table('walite_lead_origins')->where('admin_id', $adminId)->select('lead_id'));
        }
        if (! empty($args['awaiting_reply'])) {
            $q->whereRaw('(SELECT m.from_me FROM walite_messages m WHERE m.chat_id = walite_chats.id ORDER BY m.sent_at DESC, m.id DESC LIMIT 1) = 0');
        }
        foreach (['since' => '>=', 'until' => '<='] as $key => $op) {
            if (! empty($args[$key])) {
                $q->where('last_message_at', $op, $this->date($args[$key], $key));
            }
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
        $total = (clone $q)->count();
        $rows = $q->orderByRaw('last_message_at IS NULL')->orderByDesc('last_message_at')->orderByDesc('id')->forPage($page, $limit)->get();
        $leads = $this->leadInfo($adminId, $rows->pluck('lead_id')->filter()->all());

        return ['total' => $total, 'page' => $page, 'chats' => $rows->map(fn (WaLiteChat $c) => [
            'chat_id'      => $c->id,
            'name'         => $c->displayName(),
            'phone'        => $c->phone,
            'account_id'   => $c->account_id,
            'account'      => $c->account?->displayName(),
            'account_phone' => $c->account?->phone,
            'number_removed' => (bool) $c->account?->trashed(),
            'unread'       => (int) $c->unread_count,
            'last_message' => $c->last_message_preview,
            'last_at'      => $c->last_message_at?->toIso8601String(),
            'lead_id'      => $c->lead_id,
            'lead'         => $c->lead_id ? ($leads[$c->lead_id] ?? null) : null,
        ])->values()->all()];
    }

    /** Title, pipeline, stage and responsible of some leads, keyed by id. */
    private function leadInfo(int $adminId, array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return DB::table('leads as l')
            ->leftJoin('pipelines as p', 'p.id', '=', 'l.pipeline_id')
            ->leftJoin('pipleline_stages as s', 's.id', '=', 'l.stage_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.assigned_to')
            ->where('l.admin_id', $adminId)->whereNull('l.deleted_at')->whereIn('l.id', array_unique($ids))
            ->get(['l.id', 'l.title', 'l.status', 'l.pipeline_id', 'p.name as pipeline', 'l.stage_id', 's.name as stage', 'l.assigned_to', 'u.name as assigned_to_name'])
            ->mapWithKeys(fn ($l) => [$l->id => [
                'id'       => (int) $l->id,
                'title'    => $l->title,
                'status'   => $l->status,
                'pipeline' => ['id' => (int) $l->pipeline_id, 'name' => $l->pipeline],
                'stage'    => ['id' => (int) $l->stage_id, 'name' => $l->stage],
                'assigned_to' => $l->assigned_to ? ['id' => (int) $l->assigned_to, 'name' => $l->assigned_to_name] : null,
            ]])->all();
    }

    /** The chats for chat_id, or for phone on all our numbers (or only account_id's). */
    private function chatsFor(User $admin, array $args)
    {
        if (! empty($args['chat_id'])) {
            return collect([$this->chat($admin, $args['chat_id'])]);
        }
        $key = CrmBridge::phoneKey(CrmBridge::digits((string) ($args['phone'] ?? '')));
        if (! $key) {
            throw new McpToolException('Provide chat_id, or phone (with country code).');
        }
        $chats = WaLiteChat::with('account')->whereIn('account_id', $this->accountIds($admin))->where('phone_key', $key)
            ->when(! empty($args['account_id']), fn ($q) => $q->where('account_id', (int) $args['account_id']))
            ->orderByDesc('last_message_at')->get();
        if ($chats->isEmpty()) {
            throw new McpToolException('No WhatsApp Lite chat with that number'.(! empty($args['account_id']) ? ' on that account' : '').' yet. Use walite_send_message to start one.');
        }

        return $chats;
    }

    private function chatSummary(WaLiteChat $c): array
    {
        return [
            'chat_id' => $c->id, 'name' => $c->displayName(), 'phone' => $c->phone, 'account_id' => $c->account_id,
            'account' => $c->account?->displayName(), 'unread' => (int) $c->unread_count, 'lead_id' => $c->lead_id,
        ];
    }

    private function getChat(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $chats = $this->chatsFor($admin, $args);
        $chat = $chats->first();
        $counts = WaLiteMessage::where('chat_id', $chat->id)
            ->selectRaw('COUNT(*) AS total, SUM(from_me = 0) AS received, SUM(from_me = 1) AS sent, MIN(sent_at) AS first_at, MAX(sent_at) AS last_at')->first();
        $lastIn = WaLiteMessage::where('chat_id', $chat->id)->where('from_me', false)->max('sent_at');
        $lead = $chat->lead_id ? ($this->leadInfo($adminId, [$chat->lead_id])[$chat->lead_id] ?? null) : null;
        if ($lead) {
            $lead['url'] = CrmBridge::leadUrl(CrmBridge::lead($chat->lead_id));
            $lead['came_from_whatsapp'] = DB::table('walite_lead_origins')->where('lead_id', $chat->lead_id)->exists();
        }
        $others = $chat->phone_key
            ? WaLiteChat::with('account')->whereIn('account_id', $this->accountIds($admin))->where('phone_key', $chat->phone_key)->where('id', '!=', $chat->id)->get()
            : collect();

        return [
            'chat' => $this->chatSummary($chat) + [
                'wa_id'           => $chat->jid,
                'account_phone'   => $chat->account?->phone,
                'number_removed'  => (bool) $chat->account?->trashed(),
                'can_reply'       => $chat->account && ! $chat->account->trashed() && $chat->account->is_active && $chat->account->isConnected(),
                'last_message'    => $chat->last_message_preview,
                'messages'        => ['total' => (int) $counts->total, 'received' => (int) $counts->received, 'sent' => (int) $counts->sent],
                'first_message_at' => $counts->first_at ? Carbon::parse($counts->first_at)->toIso8601String() : null,
                'last_message_at' => $counts->last_at ? Carbon::parse($counts->last_at)->toIso8601String() : null,
                'last_received_at' => $lastIn ? Carbon::parse($lastIn)->toIso8601String() : null,
                'started_at'      => $chat->created_at?->toIso8601String(),
            ],
            'lead'        => $lead,
            'other_chats' => $others->map(fn ($c) => $this->chatSummary($c))->values()->all(),
        ];
    }

    private function listMessages(User $admin, array $args): array
    {
        $chats = $this->chatsFor($admin, $args);
        $byId = $chats->keyBy('id');
        $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));
        $q = WaLiteMessage::with('account')->whereIn('chat_id', $byId->keys()->all());
        if (! empty($args['before_id'])) {
            $q->where('id', '<', (int) $args['before_id']);
        }
        if (! empty($args['after_id'])) {
            $q->where('id', '>', (int) $args['after_id']);
        }
        foreach (['since' => '>=', 'until' => '<='] as $key => $op) {
            if (! empty($args[$key])) {
                $q->where('sent_at', $op, $this->date($args[$key], $key));
            }
        }
        if (isset($args['from_me'])) {
            $q->where('from_me', (bool) $args['from_me']);
        }
        if (($term = trim((string) ($args['search'] ?? ''))) !== '') {
            $q->where('body', 'like', '%'.addcslashes($term, '%_\\').'%');
        }
        $rows = $q->orderByDesc('sent_at')->orderByDesc('id')->limit($limit)->get();
        if (! empty($args['mark_read'])) {
            WaLiteChat::whereIn('id', $byId->keys()->all())->where('unread_count', '>', 0)->update(['unread_count' => 0]);
        }

        return array_filter([
            'chat'     => $this->chatSummary($chats->first()),
            'chats'    => $chats->count() > 1 ? $chats->map(fn ($c) => $this->chatSummary($c))->values()->all() : null,
            'messages' => $rows->map(fn (WaLiteMessage $m) => $this->presentMessage($m, $byId[$m->chat_id] ?? null))->values()->all(),
            'has_more' => $rows->count() === $limit,
        ], fn ($v) => $v !== null);
    }

    private function searchMessages(User $admin, array $args): array
    {
        $term = trim((string) ($args['q'] ?? ''));
        if (mb_strlen($term) < 2) {
            throw new McpToolException('q must be at least 2 characters.');
        }
        $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));
        $q = WaLiteMessage::with('chat.account')->whereIn('account_id', $this->accountIds($admin))
            ->whereNull('revoked_at')->where('body', 'like', '%'.addcslashes($term, '%_\\').'%');
        if (! empty($args['account_id'])) {
            $q->where('account_id', (int) $args['account_id']);
        }
        if (! empty($args['chat_id'])) {
            $q->where('chat_id', $this->chat($admin, $args['chat_id'])->id);
        }
        if (isset($args['from_me'])) {
            $q->where('from_me', (bool) $args['from_me']);
        }
        if (! empty($args['before_id'])) {
            $q->where('id', '<', (int) $args['before_id']);
        }
        foreach (['since' => '>=', 'until' => '<='] as $key => $op) {
            if (! empty($args[$key])) {
                $q->where('sent_at', $op, $this->date($args[$key], $key));
            }
        }
        $rows = $q->orderByDesc('sent_at')->orderByDesc('id')->limit($limit)->get();

        return [
            'messages' => $rows->map(fn (WaLiteMessage $m) => $this->presentMessage($m) + [
                'contact' => $m->chat?->displayName(),
                'lead_id' => $m->chat?->lead_id,
            ])->values()->all(),
            'has_more' => $rows->count() === $limit,
        ];
    }

    private function date(mixed $value, string $field): Carbon
    {
        $value = trim((string) $value);
        try {
            $d = Carbon::parse($value);
        } catch (\Throwable $e) {
            throw new McpToolException("{$field} is not a date (use e.g. 2026-11-01 or 2026-11-01 09:00).");
        }

        // "until 2026-11-01" means up to the end of that day
        return $field === 'until' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $d->endOfDay() : $d;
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
        $automation = (string) $m->automation;
        $sentBy = ! $m->from_me ? null : (str_starts_with($automation, 'bot:') ? 'Salesbot'
            : (str_starts_with($automation, 'broadcast:') ? 'Broadcast'
            : ($m->sent_by_user_id ? CrmBridge::userName($m->sent_by_user_id) : 'the phone')));

        return array_filter([
            'message_id' => $m->id,
            'chat_id'    => $m->chat_id,
            'to'         => $chat?->phone,
            'account_id' => $m->account_id,
            'account'    => $m->relationLoaded('account') ? $m->account?->displayName() : null,
            'from_me'    => (bool) $m->from_me,
            'sent_by'    => $sentBy,
            'type'       => $m->type,
            'text'       => $m->revoked_at ? null : $m->body,
            'file_name'  => $m->media_name,
            'media_url'  => $m->media_path ? route('walite.media', $m->id) : null,
            'status'     => $m->status,
            'edited'     => (bool) $m->edited_at,
            'deleted'    => (bool) $m->revoked_at,
            'history'    => (bool) $m->is_history ?: null,
            'sent_at'    => $m->sent_at?->toIso8601String(),
            'reply_to'   => $this->replyTo('walite_messages', 'chat_id', (int) $m->chat_id, $m),
        ], fn ($v) => $v !== null);
    }

    /**
     * The earlier message a swipe-reply answers: our message_id when we have it (so its photo / PDF can be fetched
     * with walite_get_media), plus its type and text as WhatsApp quoted it. Null for a normal message.
     */
    private function replyTo(string $table, string $scope, int $scopeId, object $m): ?array
    {
        $r = $table === 'walite_group_messages'
            ? \App\WaLite\Services\QuotedReply::forGroup($m)
            : \App\WaLite\Services\QuotedReply::forChat($m);
        if (! $r) {
            return null;
        }
        // Same keys as before (message_id = our id, for walite_get_media), plus sender / preview.
        unset($r['found'], $r['wa_message_id']);

        return $r ?: null;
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

        $replyTo = ! empty($args['reply_to_message_id'])
            ? DB::table('walite_group_messages')->where('group_id', $g->id)->where('id', (int) $args['reply_to_message_id'])->first() : null;
        if (! empty($args['reply_to_message_id']) && ! $replyTo) {
            throw new McpToolException('reply_to_message_id must be a message of this group (walite_list_group_messages).');
        }
        $quoted = $replyTo ? [
            'id' => $replyTo->wa_message_id, 'from_me' => (bool) $replyTo->from_me, 'participant' => $replyTo->sender_jid ?? null,
            'type' => $replyTo->type, 'text' => $replyTo->body ?: $replyTo->media_name,
        ] : null;
        $sent = $this->gateway(fn (GatewayClient $gw) => $gw->sendGroup($acc, $g->jid, $text !== '' ? $text : null, $media, $quoted));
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
        ] + ($replyTo ? \App\WaLite\Services\QuotedReply::columnsFor($replyTo) : []));
        \App\Services\Webhooks\WaLiteWebhooks::groupMessage($id);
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
            'has_media'  => (bool) (($m->media_path ?? null) || ($m->media_pending ?? false)),
            'media_mime' => $m->media_mime ?? null,
            'status'     => $m->status,
            'edited'     => (bool) ($m->edited_at ?? null),
            'deleted'    => (bool) ($m->revoked_at ?? null),
            'sent_at'    => $m->sent_at ? Carbon::parse($m->sent_at)->toIso8601String() : null,
        ] + array_filter(['reply_to' => $this->replyTo('walite_group_messages', 'group_id', (int) $m->group_id, $m)]);
    }

    /** The file of a group or chat message, as base64 (MCP callers cannot use the browser media routes). */
    private function getMedia(User $admin, array $args): array
    {
        $id = (int) ($args['message_id'] ?? 0);
        if (($args['source'] ?? 'group') === 'chat') {
            $m = WaLiteMessage::whereIn('account_id', $this->accountIds($admin))->find($id)
                ?? throw new McpToolException("message_id {$id} was not found. Use walite_list_messages.");
            $path = $m->media_path;
            $mime = $m->media_mime;
            $name = $m->media_name;
        } else {
            $m = DB::table('walite_group_messages')->where('id', $id)->first()
                ?? throw new McpToolException("message_id {$id} was not found. Use walite_list_group_messages.");
            $this->group($admin, $m->group_id);   // the group must be shared into this tenant's CRM
            if (! $m->media_path && $m->media_pending) {
                app(GroupIngestor::class)->fetchMedia((int) $m->id);
                $m = DB::table('walite_group_messages')->where('id', $id)->first();
            }
            $path = $m->media_path;
            $mime = $m->media_mime;
            $name = $m->media_name;
        }
        if (! $path) {
            throw new McpToolException("Message {$id} has no file, or WhatsApp no longer has it.");
        }
        $disk = Storage::disk(config('walite.media_disk', 'local'));
        if (! $disk->exists($path)) {
            throw new McpToolException("The file of message {$id} is no longer stored.");
        }
        $size = $disk->size($path);
        if ($size > self::MAX_FILE_KB * 1024) {
            throw new McpToolException("The file of message {$id} is larger than 16 MB.");
        }

        return [
            'message_id' => $id,
            'file_name'  => $name ?: basename($path),
            'mime'       => $mime ?: 'application/octet-stream',
            'size'       => $size,
            'base64'     => base64_encode($disk->get($path)),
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
