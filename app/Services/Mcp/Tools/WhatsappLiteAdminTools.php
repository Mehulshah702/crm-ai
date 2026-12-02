<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Mcp\Tools\Concerns\FetchesRemoteFiles;
use App\WaLite\Http\Controllers\AccountController;
use App\WaLite\Http\Controllers\ChatController;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\Access;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use App\WaLite\Services\LeadSettings;
use App\WaLite\Services\MessageIngestor;
use App\WaLite\Services\Sender;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * WhatsApp Lite administration: the numbers themselves (create, edit, remove,
 * link by QR, disconnect), linking chats to leads, and a lead's WhatsApp Lite
 * conversation read and written by lead id.
 *
 * Every call runs the WhatsApp Lite web controllers as the tenant admin, so the
 * same validation, permission checks (Access) and side effects apply as in the
 * browser. Messaging and chat reading by chat/phone live in WhatsappLiteTools.
 */
class WhatsappLiteAdminTools implements ToolModule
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

        $accountId = $int('WhatsApp Lite number, from walite_list_accounts.');
        $leadId    = $int('Lead id, from list_leads, search_pipeline_leads, find_contact or walite_search_leads.');
        $fields    = [
            'name'              => $str('Label for the number, e.g. the employee or team name (max 120).'),
            'user_id'           => $int('Employee who uses this number (from walite_account_form_options). 0 = shared number (no employee).'),
            'pipeline_id'       => $int('Pipeline where leads from NEW chats on this number are created (and whose lead a chat links to first). From walite_account_form_options. 0 = use the company default (walite_get_lead_settings).'),
            'new_lead_stage_id' => $int('Stage of that pipeline for those new leads (from walite_account_form_options). 0 = its first stage. Ignored if it is not a stage of pipeline_id.'),
            'is_active'         => $bool('false pauses the number in the CRM without unlinking it.'),
        ];

        return [
            // --- Numbers
            'walite_account_form_options' => [
                'description' => 'Employees, pipelines and stages that can be chosen when creating or editing a WhatsApp Lite number (user_id, pipeline_id, new_lead_stage_id).',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->formOptions($admin),
            ],
            'walite_get_account' => [
                'description' => 'One WhatsApp Lite number in full: employee, pipeline, stage for new leads, connection status, linked phone, chat and message counts.',
                'schema'      => $obj(['account_id' => $accountId], ['account_id']),
                'handler'     => fn (User $admin, array $args) => ['account' => $this->presentAccount($this->account($admin, $args['account_id'] ?? null))],
            ],
            'walite_connect_number' => [
                'description' => 'Connect a WhatsApp number to the CRM in one step: creates the WhatsApp Lite number (give name, and optionally user_id / pipeline_id / new_lead_stage_id) or reuses account_id, then starts linking. With phone you get an 8-character pairing_code to type on that phone in WhatsApp → Linked devices → Link a device → "Link with phone number instead"; without phone you get a QR code (image) to scan there, plus connect_url, the CRM page that shows the live QR. Enter the code / scan within about 2 minutes, then poll walite_account_status until status is "connected".',
                'schema'      => $obj([
                    'account_id' => $int('An existing WhatsApp Lite number to (re)link. Leave out to create a new one with name.'),
                    'phone'      => $str('The WhatsApp number being linked, with country code (e.g. 919876543210), to get a pairing code instead of a QR.'),
                ] + $fields),
                'handler'     => fn (User $admin, array $args) => $this->connectNumber($admin, $args),
            ],
            'walite_link_by_phone' => [
                'description' => 'Get a pairing code for linking a WhatsApp Lite number without a QR scan: on the phone open WhatsApp → Linked devices → Link a device → "Link with phone number instead" and type the code within about 2 minutes. Then poll walite_account_status.',
                'schema'      => $obj([
                    'account_id' => $accountId,
                    'phone'      => $str('The WhatsApp number being linked, with country code, e.g. 919876543210.'),
                ], ['account_id', 'phone']),
                'handler'     => fn (User $admin, array $args) => $this->pair($admin, $this->account($admin, $args['account_id'] ?? null), (string) ($args['phone'] ?? '')),
            ],
            'walite_create_account' => [
                'description' => 'Add a WhatsApp Lite number (WhatsApp Lite → Numbers → Add). It starts unlinked; then link it with walite_start_account (QR) or walite_link_by_phone (pairing code), or use walite_connect_number to do both in one call.',
                'schema'      => $obj($fields, ['name']),
                'handler'     => fn (User $admin, array $args) => $this->createAccount($admin, $args),
            ],
            'walite_update_account' => [
                'description' => 'Edit a WhatsApp Lite number: name, employee, on/off, and the pipeline + stage where leads from its new chats are created (same as "New leads from this number" on its Connect page). Only the fields you send change. For every number at once, set the company default with walite_update_lead_settings.',
                'schema'      => $obj(['account_id' => $accountId] + $fields, ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateAccount($admin, $args),
            ],
            'walite_delete_account' => [
                'description' => 'Remove a WhatsApp Lite number: it is logged out of WhatsApp and archived, and its chats stay on the leads\' timelines. purge:true also deletes all its chats, messages and media for good. Without confirm:true this only previews what would be affected.',
                'schema'      => $obj([
                    'account_id' => $accountId,
                    'purge'      => $bool('true to delete the chat history as well (cannot be undone). Default false (archive).'),
                    'confirm'    => $bool('true to remove; leave out to preview.'),
                ], ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteAccount($admin, $args),
            ],
            'walite_start_account' => [
                'description' => 'Start linking a WhatsApp Lite number by QR. Returns the connection status and, while waiting, the QR code as an image for the employee to scan in WhatsApp → Linked devices → Link a device, and connect_url (the CRM page with the live QR). The QR refreshes about every 20 seconds: call walite_account_status for the newest one until status is "connected".',
                'schema'      => $obj(['account_id' => $accountId], ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->gatewayAction($admin, $args, 'start'),
            ],
            'walite_account_status' => [
                'description' => 'Live connection status of a WhatsApp Lite number from the WhatsApp gateway (idle, connecting, qr, connected, reconnecting, logged_out, qr_timeout), with the current QR code image or pairing code while linking.',
                'schema'      => $obj(['account_id' => $accountId], ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->gatewayAction($admin, $args, 'status'),
            ],
            'walite_reconnect_account' => [
                'description' => 'Reconnect a WhatsApp Lite number: a fresh connection on the WhatsApp gateway, keeping its login (no QR scan, the number stays linked). Use it when a number shows "connected" but new messages stop coming into the CRM (walite_list_accounts stats: no message for hours while the phone is in use). Messages missed meanwhile are fetched again. The number is offline for a few seconds.',
                'schema'      => $obj(['account_id' => $accountId], ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->gatewayAction($admin, $args, 'restart'),
            ],
            'walite_logout_account' => [
                'description' => 'Disconnect (unlink) a WhatsApp Lite number from WhatsApp. Chat history stays in the CRM; the number can be linked again with walite_start_account. Needs confirm:true.',
                'schema'      => $obj([
                    'account_id' => $accountId,
                    'confirm'    => $bool('true to disconnect.'),
                ], ['account_id']),
                'handler'     => fn (User $admin, array $args) => $this->logoutAccount($admin, $args),
            ],

            // --- Chats ↔ leads
            'walite_mark_chat_read' => [
                'description' => 'Clear the unread counter of a WhatsApp Lite chat (chat_id from walite_list_chats).',
                'schema'      => $obj(['chat_id' => $int('From walite_list_chats.')], ['chat_id']),
                'handler'     => fn (User $admin, array $args) => $this->markRead($admin, $args),
            ],
            'walite_link_chat_to_lead' => [
                'description' => 'Link a WhatsApp Lite chat to a lead, so its messages show on that lead (or unlink:true to detach it). Use walite_search_leads to find the lead.',
                'schema'      => $obj([
                    'chat_id' => $int('From walite_list_chats.'),
                    'lead_id' => $leadId,
                    'unlink'  => $bool('true to detach the chat from its lead instead.'),
                ], ['chat_id']),
                'handler'     => fn (User $admin, array $args) => $this->linkChat($admin, $args),
            ],
            'walite_search_leads' => [
                'description' => 'Search this account\'s leads by name, title or phone, as the "Link to lead" box in the WhatsApp inbox does.',
                'schema'      => $obj(['q' => $str('Name, title or phone number (at least 2 characters).')], ['q']),
                'handler'     => fn (User $admin, array $args) => $this->searchLeads($admin, $args),
            ],

            // --- A lead's conversation
            'walite_list_lead_messages' => [
                'description' => 'A lead\'s WhatsApp Lite conversation (the lead panel\'s WhatsApp tab): every chat linked to the lead or matching its phone, across this account\'s numbers. Newest 50, oldest first; page back with before_id. Also lists the numbers that can reply and the default one.',
                'schema'      => $obj([
                    'lead_id'   => $leadId,
                    'before_id' => $int('Only messages older than this message id.'),
                    'after_id'  => $int('Only messages newer than this message id (for polling).'),
                    'mark_read' => $bool('true clears the unread counters of these chats. Default false.'),
                ], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->leadMessages($admin, $args),
            ],
            'walite_lead_timeline' => [
                'description' => 'WhatsApp Lite messages shown on a lead\'s Timeline tab (newest 400, oldest first).',
                'schema'      => $obj(['lead_id' => $leadId], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->leadTimeline($admin, $args),
            ],
            'walite_send_to_lead' => [
                'description' => 'Send a WhatsApp Lite message to a lead by lead id (as from the lead panel): replies in the lead\'s existing chat on that number, otherwise to the lead\'s saved phone. Text, a template (its attachment is sent too) and/or a file from a public link.',
                'schema'      => $obj([
                    'lead_id'     => $leadId,
                    'account_id'  => $int('Number to send from (walite_list_accounts, or the default_account_id from walite_list_lead_messages).'),
                    'text'        => $str('Message text, up to 4096 characters. Use walite_render_template to fill a template\'s placeholders for this lead first.'),
                    'template_id' => $int('Optional template (walite_list_templates) whose saved attachment is sent with the text; counts as a template use.'),
                    'file_url'    => $str('Optional public http(s) link to an image, video, audio or document to attach (ignored when the template has an attachment).'),
                    'file_name'   => $str('Optional file name shown to the recipient.'),
                ], ['lead_id', 'account_id']),
                'handler'     => fn (User $admin, array $args) => $this->sendToLead($admin, $args),
            ],
            'walite_board_whatsapp_leads' => [
                'description' => 'Lead ids that came in through WhatsApp Lite and are highlighted on the pipeline board (by default: still in the stage they entered).',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->web($admin, fn () => app(ChatController::class)->boardLeads()),
            ],
        ];
    }

    /* ---------------- Numbers ---------------- */

    private function formOptions(User $admin): array
    {
        $adminId = $this->adminIdOf($admin);
        $stages  = [];
        foreach (CrmBridge::stagesByPipeline($adminId) as $pipelineId => $rows) {
            foreach ($rows as $id => $name) {
                $stages[] = ['id' => $id, 'name' => $name, 'pipeline_id' => $pipelineId];
            }
        }

        return [
            'users'     => collect(CrmBridge::users($adminId))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all(),
            'pipelines' => collect(CrmBridge::pipelines($adminId))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all(),
            'stages'    => $stages,
        ];
    }

    private function account(User $admin, mixed $id): WaLiteAccount
    {
        if (!$id) {
            throw new McpToolException('account_id is required. Use walite_list_accounts.');
        }

        return WaLiteAccount::where('admin_id', $this->adminIdOf($admin))->find((int) $id)
            ?? throw new McpToolException("account_id {$id} is not a WhatsApp Lite number of this account. Use walite_list_accounts.");
    }

    private function presentAccount(WaLiteAccount $a): array
    {
        $adminId = (int) $a->admin_id;

        return [
            'id'                => $a->id,
            'name'              => $a->name,
            'active'            => (bool) $a->is_active,
            'status'            => $a->status,
            'status_label'      => $a->statusLabel(),
            'connected'         => $a->isConnected(),
            'phone'             => $a->phone,
            'wa_name'           => $a->wa_name,
            'user_id'           => $a->user_id,
            'user'              => $a->user_id ? (CrmBridge::users($adminId)[$a->user_id] ?? null) : null,
            'pipeline_id'       => $a->pipeline_id,
            'pipeline'          => $a->pipeline_id ? (CrmBridge::pipelines($adminId)[$a->pipeline_id] ?? null) : null,
            'new_lead_stage_id' => $a->new_lead_stage_id,
            'connected_at'      => optional($a->connected_at)->toIso8601String(),
            'status_changed_at' => optional($a->status_changed_at)->toIso8601String(),
            'chats'             => WaLiteChat::where('account_id', $a->id)->count(),
            'messages'          => WaLiteMessage::where('account_id', $a->id)->count(),
            'new_leads_go_to'   => LeadSettings::get($adminId)['enabled'] ? CrmBridge::describeRoute($a) : 'no new leads (switched off in walite_update_lead_settings)',
            'connect_url'       => route('walite.accounts.connect', $a),
        ];
    }

    /** The web form posts every field; fill what the caller left out from the current values. */
    private function accountRequest(array $args, ?WaLiteAccount $current = null): Request
    {
        $keys = ['name', 'user_id', 'pipeline_id', 'new_lead_stage_id'];
        $data = [];
        foreach ($keys as $k) {
            $data[$k] = array_key_exists($k, $args) ? $args[$k] : ($current?->{$k});
            if ($k !== 'name') {
                $data[$k] = (int) $data[$k] ?: null;   // 0 = none (company default / shared number / first stage)
            }
        }
        $data['is_active'] = array_key_exists('is_active', $args) ? (bool) $args['is_active'] : ($current ? (bool) $current->is_active : true);

        return $this->request('POST', $data);
    }

    private function createAccount(User $admin, array $args): array
    {
        $account = $this->web($admin, function () use ($args) {
            abort_unless(Access::canManageNumbers(), 403);
            $data = $this->invoke(app(AccountController::class), 'validated', $this->accountRequest($args));

            return WaLiteAccount::create($data + ['admin_id' => Access::adminId(), 'created_by' => auth()->id(), 'status' => 'idle']);
        });

        return [
            'created' => true,
            'account' => $this->presentAccount($account->fresh()),
            'next'    => 'Link it: walite_start_account (QR code) or walite_link_by_phone (pairing code typed on the phone), or walite_connect_number with account_id.',
        ];
    }

    private function updateAccount(User $admin, array $args): array
    {
        $account = $this->account($admin, $args['account_id'] ?? null);
        $this->web($admin, function () use ($account, $args) {
            abort_unless(Access::canManageNumbers() && Access::canUseAccount($account), 403);
            $account->update($this->invoke(app(AccountController::class), 'validated', $this->accountRequest($args, $account)));
        });

        return ['updated' => true, 'account' => $this->presentAccount($account->fresh())];
    }

    private function deleteAccount(User $admin, array $args): array
    {
        $account = $this->account($admin, $args['account_id'] ?? null);
        $purge   = (bool) ($args['purge'] ?? false);
        $impact  = [
            'account'  => ['id' => $account->id, 'name' => $account->name, 'phone' => $account->phone, 'status' => $account->status],
            'mode'     => $purge ? 'purge: number, chats, messages and media are deleted permanently' : 'archive: number is logged out and hidden; chat history stays on the leads',
            'chats'    => WaLiteChat::where('account_id', $account->id)->count(),
            'messages' => WaLiteMessage::where('account_id', $account->id)->count(),
        ];
        if (($args['confirm'] ?? false) !== true) {
            return ['deleted' => false, 'impact' => $impact, 'message' => 'Nothing was changed. Call walite_delete_account again with confirm: true to remove this number.'];
        }

        $this->web($admin, fn () => app(AccountController::class)->destroy($this->request('DELETE', ['purge' => $purge]), $account, app(GatewayClient::class)));

        return ['deleted' => true, 'impact' => $impact];
    }

    private function gatewayAction(User $admin, array $args, string $method): array
    {
        $account = $this->account($admin, $args['account_id'] ?? null);

        return $this->linkState($admin, $account, fn (GatewayClient $g) => $g->{$method}($account));
    }

    private function pair(User $admin, WaLiteAccount $account, string $phone): array
    {
        $digits = CrmBridge::digits($phone);
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            throw new McpToolException('phone must be the WhatsApp number being linked, with country code, e.g. 919876543210.');
        }

        return $this->linkState($admin, $account, fn (GatewayClient $g) => $g->pair($account, $digits));
    }

    /**
     * Run a linking call on the gateway as the admin, mirror the answer onto the
     * number (AccountController::sync, as the Connect page does) and say what to do next.
     * The QR goes out as an MCP image, not as base64 text.
     */
    private function linkState(User $admin, WaLiteAccount $account, \Closure $call): array
    {
        $data = $this->web($admin, function () use ($account, $call) {
            Access::abortUnlessAccount($account);
            try {
                $info = $call(app(GatewayClient::class));
            } catch (\Throwable $e) {
                throw new McpToolException($e->getMessage());
            }

            return $this->invoke(app(AccountController::class), 'sync', $account, $info);
        });

        $status = (string) ($data['status'] ?? 'idle');
        $out = [
            'account_id'  => $account->id,
            'name'        => $account->name,
            'status'      => $status,
            'label'       => $data['label'] ?? $status,
            'phone'       => $data['phone'] ?? null,
            'wa_name'     => $data['wa_name'] ?? null,
            'connect_url' => route('walite.accounts.connect', $account),
        ];
        $error = $data['last_error'] ?? null;
        if ($error) {
            $out['last_error'] = $error;   // {code, message, fix: server|phone|wait, detail, at}
        }
        if ($status === 'connected') {
            $out['next'] = 'Connected. New chats and replies on this number now come into the CRM (new numbers become leads as walite_get_lead_settings shows).';
        } elseif (! empty($data['pairing_code'])) {
            $code = strtoupper((string) $data['pairing_code']);
            $out['pairing_code'] = strlen($code) === 8 ? substr($code, 0, 4).'-'.substr($code, 4) : $code;
            $out['next'] = 'On the phone: WhatsApp → Settings → Linked devices → Link a device → "Link with phone number instead", then type this code within about 2 minutes. Then call walite_account_status until status is "connected".';
        } elseif (! empty($data['qr'])) {
            $out['qr'] = 'Sent as an image with this result; it changes about every 20 seconds. The employee can also open connect_url in the CRM to scan the live code.';
            $out['_images'] = [$data['qr']];
            $out['next'] = 'On the phone: WhatsApp → Settings → Linked devices → Link a device, and scan the QR. Then call walite_account_status until status is "connected" (it also returns the newest QR).';
        } elseif (in_array($status, ['idle', 'qr_timeout', 'logged_out'], true)) {
            $out['next'] = 'Not linking right now. Start again with walite_start_account (QR) or walite_link_by_phone (pairing code).';
        } elseif (($error['fix'] ?? null) === 'server') {
            $out['next'] = 'Waiting will not help: '.$error['message'].' Tell the person who runs the SetuCRM server.';
        } elseif (($error['fix'] ?? null) === 'phone') {
            $out['next'] = $error['message'].' Start again with walite_start_account (QR) or walite_link_by_phone (pairing code).';
        } else {
            $out['next'] = 'WhatsApp is still getting ready. Call walite_account_status again in a few seconds.';
        }

        return $out;
    }

    private function connectNumber(User $admin, array $args): array
    {
        $fieldKeys = ['name', 'user_id', 'pipeline_id', 'new_lead_stage_id', 'is_active'];
        $created = false;
        if (! empty($args['account_id'])) {
            $account = $this->account($admin, $args['account_id']);
            if (array_intersect_key($args, array_flip($fieldKeys))) {
                $this->updateAccount($admin, $args);
                $account->refresh();
            }
        } else {
            if (trim((string) ($args['name'] ?? '')) === '') {
                throw new McpToolException('Give name for the new number (e.g. "Ravi – Sales"), or account_id to link an existing one (walite_list_accounts).');
            }
            $account = WaLiteAccount::findOrFail($this->createAccount($admin, $args)['account']['id']);
            $created = true;
        }
        if ($account->isConnected()) {
            return ['created' => $created, 'already_connected' => true, 'account' => $this->presentAccount($account)];
        }
        $phone = trim((string) ($args['phone'] ?? ''));
        $state = $phone !== '' ? $this->pair($admin, $account, $phone) : $this->linkState($admin, $account, fn (GatewayClient $g) => $g->start($account));

        return ['created' => $created] + $state;
    }

    private function logoutAccount(User $admin, array $args): array
    {
        $account = $this->account($admin, $args['account_id'] ?? null);
        if (($args['confirm'] ?? false) !== true) {
            return ['logged_out' => false, 'account' => ['id' => $account->id, 'name' => $account->name, 'phone' => $account->phone, 'status' => $account->status],
                'message' => 'Nothing was changed. Call walite_logout_account again with confirm: true to disconnect this number from WhatsApp.'];
        }

        // Same as AccountController@logout, whose redirect would hide a gateway failure.
        $info = $this->web($admin, function () use ($account) {
            Access::abortUnlessAccount($account);
            try {
                $info = app(GatewayClient::class)->logout($account);
            } catch (\Throwable $e) {
                throw new McpToolException($e->getMessage());
            }

            return $this->invoke(app(AccountController::class), 'sync', $account, $info);
        });

        return ['logged_out' => true, 'account_id' => $account->id] + $info + ['message' => 'WhatsApp disconnected. Chat history is kept in SetuCRM.'];
    }

    /* ---------------- Chats ↔ leads ---------------- */

    private function chat(User $admin, mixed $id): WaLiteChat
    {
        $ids = WaLiteAccount::withTrashed()->where('admin_id', $this->adminIdOf($admin))->pluck('id')->all() ?: [0];

        return WaLiteChat::with('account')->whereIn('account_id', $ids)->find((int) $id)
            ?? throw new McpToolException("chat_id {$id} was not found. Use walite_list_chats.");
    }

    private function markRead(User $admin, array $args): array
    {
        $chat = $this->chat($admin, $args['chat_id'] ?? 0);
        $this->web($admin, fn () => app(ChatController::class)->read($chat));

        return ['ok' => true, 'chat_id' => $chat->id, 'unread' => 0];
    }

    private function linkChat(User $admin, array $args): array
    {
        $chat   = $this->chat($admin, $args['chat_id'] ?? 0);
        $unlink = (bool) ($args['unlink'] ?? false);
        if (!$unlink && empty($args['lead_id'])) {
            throw new McpToolException('Pass lead_id to link the chat, or unlink: true to detach it.');
        }
        $data = $this->web($admin, fn () => app(ChatController::class)->link(
            $this->request('POST', $unlink ? ['unlink' => true] : ['lead_id' => (int) $args['lead_id']]),
            $chat
        ), 'lead_id ' . ($args['lead_id'] ?? '') . ' was not found for this tenant.');

        return ($unlink ? ['unlinked' => true] : ['linked' => true]) + $data;
    }

    private function searchLeads(User $admin, array $args): array
    {
        $q = trim((string) ($args['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            throw new McpToolException('q must be at least 2 characters.');
        }

        return $this->web($admin, fn () => app(ChatController::class)->searchLeads($this->request('GET', ['q' => $q])));
    }

    /* ---------------- A lead's conversation ---------------- */

    private function leadMessages(User $admin, array $args): array
    {
        $leadId = (int) ($args['lead_id'] ?? 0);
        $params = array_filter([
            'before_id' => $args['before_id'] ?? null,
            'after_id'  => $args['after_id'] ?? null,
            'mark_read' => ($args['mark_read'] ?? false) ? 1 : null,
        ]);

        return ['lead_id' => $leadId] + $this->web(
            $admin,
            fn () => app(ChatController::class)->leadMessages($this->request('GET', $params), $leadId, app(MessageIngestor::class)),
            "lead_id {$leadId} was not found for this tenant."
        );
    }

    private function leadTimeline(User $admin, array $args): array
    {
        $leadId = (int) ($args['lead_id'] ?? 0);

        return ['lead_id' => $leadId] + $this->web(
            $admin,
            fn () => app(ChatController::class)->leadTimeline($leadId, app(MessageIngestor::class)),
            "lead_id {$leadId} was not found for this tenant."
        );
    }

    private function sendToLead(User $admin, array $args): array
    {
        $leadId  = (int) ($args['lead_id'] ?? 0);
        $account = $this->account($admin, $args['account_id'] ?? null);
        $text    = trim((string) ($args['text'] ?? ''));
        $fileUrl = trim((string) ($args['file_url'] ?? ''));
        if ($text === '' && $fileUrl === '' && empty($args['template_id'])) {
            throw new McpToolException('Provide text, template_id, file_url, or a combination.');
        }
        if (!$account->is_active || !$account->isConnected()) {
            throw new McpToolException("The number {$account->name} is not connected (status: {$account->status}). Link it with walite_start_account.");
        }

        $file = $fileUrl !== '' ? $this->fetchAsUpload($fileUrl, 'file_url', self::MAX_FILE_KB, $args['file_name'] ?? null) : null;
        try {
            $data = $this->web($admin, fn () => app(ChatController::class)->leadSend(
                $this->request('POST', array_filter([
                    'account_id'  => $account->id,
                    'text'        => $text !== '' ? $text : null,
                    'template_id' => $args['template_id'] ?? null,
                ]), $file ? ['file' => $file] : []),
                $leadId,
                app(Sender::class),
                app(MessageIngestor::class)
            ), "lead_id {$leadId} was not found for this tenant.");
        } finally {
            if ($file) {
                $this->discardUploads($file);
            }
        }

        return ['sent' => true, 'lead_id' => $leadId] + $data;
    }

    /* ---------------- Shared ---------------- */

    /** @param array<string, UploadedFile> $files */
    private function request(string $method, array $data, array $files = []): Request
    {
        $request = Request::create('/', $method, $data, [], $files);
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => auth()->user());

        return $request;
    }

    /**
     * Run web-controller code as the tenant admin and turn its answer into a
     * tool result: JSON bodies are returned, error statuses and aborts become
     * a readable tool error.
     */
    private function web(User $admin, \Closure $call, ?string $notFound = null): mixed
    {
        try {
            $result = $this->actingAs($admin, $call);
        } catch (HttpResponseException $e) {
            $result = $e->getResponse();
        } catch (ModelNotFoundException $e) {
            throw new McpToolException($notFound ?? 'That record was not found for this tenant.');
        } catch (HttpException $e) {
            $code = $e->getStatusCode();
            $msg  = $e->getMessage();
            if ($code === 403) {
                throw new McpToolException($msg && $msg !== 'Forbidden' ? $msg : 'The tenant admin account does not have permission to do this.');
            }
            if ($code === 404 && ($notFound || $msg === '' || $msg === 'Not Found')) {
                throw new McpToolException($notFound ?? 'That record was not found for this tenant.');
            }
            throw new McpToolException($msg ?: "Request failed with HTTP {$code}.");
        }

        if ($result instanceof JsonResponse) {
            $data = $result->getData(true);
            if ($result->getStatusCode() >= 400) {
                throw new McpToolException((string) ($data['error'] ?? $data['message'] ?? "Request failed with HTTP {$result->getStatusCode()}."));
            }

            return is_array($data) ? $data : ['result' => $data];
        }

        return $result;
    }
}
