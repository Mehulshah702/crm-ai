<?php

namespace App\WaLite\Http\Controllers;

use App\WaLite\Models\WaLiteChat;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\Access;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use App\WaLite\Services\GatewayMedia;
use App\WaLite\Services\MessageIngestor;
use App\WaLite\Services\Presenter;
use App\WaLite\Services\Sender;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Shared inbox, per-lead chat panel, sending and media. */
class ChatController extends Controller
{
    protected function fileRule(): string
    {
        return 'nullable|file|max:'.((int) config('walite.max_upload_mb', 16) * 1024);
    }

    /* ---------------- Inbox ---------------- */

    public function inbox()
    {
        // v5: one inbox — WhatsApp chats live in Chats (social.chats?channel=whatsapp)
        if (\Illuminate\Support\Facades\Route::has('social.chats') && ! request()->boolean('classic')) {
            return redirect()->route('social.chats', array_filter(['channel' => 'whatsapp', 'chat' => request('chat'), 'lead_id' => request('lead_id')]));
        }
        return view('walite.inbox', [
            'accounts' => Access::accounts()->orderBy('name')->get(),
            'isAdmin' => Access::canManageNumbers(),
        ]);
    }

    public function chats(Request $request)
    {
        $accountIds = Access::accounts()->pluck('id');
        $q = WaLiteChat::with('account')->whereIn('account_id', $accountIds);
        if ($request->filled('account_id')) {
            $q->where('account_id', (int) $request->account_id);
        }
        if ($request->input('filter') === 'unread') {
            $q->where('unread_count', '>', 0);
        } elseif ($request->input('filter') === 'unlinked') {
            $q->whereNull('lead_id');
        }
        if ($term = trim((string) $request->input('q'))) {
            $digits = CrmBridge::digits($term);
            $q->where(function ($w) use ($term, $digits) {
                $w->where('name', 'like', '%'.$term.'%');
                if (strlen($digits) >= 3) {
                    $w->orWhere('phone', 'like', '%'.$digits.'%');
                }
            });
        }
        $chats = $q->orderByDesc('last_message_at')->orderByDesc('id')->limit(100)->get();

        return response()->json([
            'chats' => $chats->map(fn ($c) => Presenter::chat($c))->values(),
            'unread_total' => (int) WaLiteChat::whereIn('account_id', $accountIds)->sum('unread_count'),
        ]);
    }

    public function messages(Request $request, WaLiteChat $chat)
    {
        Access::abortUnlessChat($chat);

        return response()->json($this->thread(WaLiteMessage::where('chat_id', $chat->id), $request, $chat));
    }

    public function read(WaLiteChat $chat)
    {
        Access::abortUnlessChat($chat);
        $chat->update(['unread_count' => 0]);

        return response()->json(['ok' => true]);
    }

    public function send(Request $request, WaLiteChat $chat, Sender $sender)
    {
        Access::abortUnlessChat($chat);
        $request->validate(['text' => 'nullable|string|max:4096', 'file' => $this->fileRule(), 'reply_to_id' => 'nullable|integer']);
        $to = $chat->phone ?: explode('@', $chat->jid)[0];
        // Swipe-reply: only to a message of this same chat.
        $replyTo = $request->integer('reply_to_id') ? WaLiteMessage::where('chat_id', $chat->id)->find($request->integer('reply_to_id')) : null;
        try {
            $message = $sender->send($chat->account, $to, $request->input('text'), $request->file('file'), $replyTo);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['message' => Presenter::message($message->load('account'))]);
    }

    public function link(Request $request, WaLiteChat $chat)
    {
        Access::abortUnlessChat($chat);
        if ($request->boolean('unlink')) {
            $chat->update(['lead_id' => null, 'contact_id' => null]);

            return response()->json(['chat' => Presenter::chat($chat)]);
        }
        $request->validate(['lead_id' => 'required|integer']);
        $lead = CrmBridge::lead($request->lead_id, Access::adminId());
        abort_unless($lead, 404, 'Lead not found');
        $chat->update([
            'lead_id' => $lead->id,
            'contact_id' => $lead->{config('walite.crm.lead_contact_column')} ?? null,
        ]);

        return response()->json(['chat' => Presenter::chat($chat->fresh('account'))]);
    }

    public function searchLeads(Request $request)
    {
        return response()->json(['leads' => CrmBridge::searchLeads((string) $request->input('q'), Access::adminId())]);
    }

    /* ---------------- Lead panel ---------------- */

    /** Chats belonging to a lead: linked ones, plus any whose number matches the lead's contact. */
    protected function leadChats($leadId, MessageIngestor $ingestor)
    {
        $keys = CrmBridge::phoneKeysForLead($leadId);
        // Include removed (archived) numbers: their history must stay on the lead.
        $companyAccounts = \App\WaLite\Models\WaLiteAccount::withTrashed()->where('admin_id', Access::adminId())->pluck('id');
        $chats = WaLiteChat::with('account')
            ->whereIn('account_id', $companyAccounts)
            ->where(function ($w) use ($leadId, $keys) {
                $w->where('lead_id', $leadId);
                if ($keys) {
                    $w->orWhere(function ($x) use ($keys) {
                        $x->whereNull('lead_id')->whereIn('phone_key', $keys);
                    });
                }
            })->get();
        foreach ($chats as $c) {
            if (! $c->lead_id) {
                $c->update(['lead_id' => $leadId]); // adopt chats that started before the number was saved
            }
        }

        return $chats;
    }

    public function leadMessages(Request $request, $leadId, MessageIngestor $ingestor)
    {
        abort_unless(CrmBridge::lead($leadId, Access::adminId()), 404, 'Lead not found');
        $chats = $this->leadChats($leadId, $ingestor);
        $usable = Access::accounts()->where('is_active', true)->orderBy('name')->get();

        $data = $this->thread(WaLiteMessage::whereIn('chat_id', $chats->pluck('id')), $request);
        if ($request->boolean('mark_read')) {
            WaLiteChat::whereIn('id', $chats->pluck('id'))->whereIn('account_id', $usable->pluck('id'))->update(['unread_count' => 0]);
        }

        // Default "send from": the usable account that last talked to this lead, else the user's own.
        $lastChat = $chats->whereIn('account_id', $usable->pluck('id')->all())->sortByDesc('last_message_at')->first();
        $own = $usable->firstWhere('user_id', auth()->id());

        $data['accounts'] = $usable->map(fn ($a) => [
            'id' => $a->id, 'name' => $a->name, 'connected' => $a->isConnected(), 'label' => $a->statusLabel(),
        ])->values();
        $data['default_account_id'] = $lastChat ? $lastChat->account_id : ($own ? $own->id : optional($usable->first())->id);
        $data['phone'] = optional($chats->sortByDesc('last_message_at')->first())->phone ?: CrmBridge::primaryPhoneForLead($leadId);

        return response()->json($data);
    }

    public function leadSend(Request $request, $leadId, Sender $sender, MessageIngestor $ingestor)
    {
        abort_unless(CrmBridge::lead($leadId, Access::adminId()), 404, 'Lead not found');
        $request->validate(['account_id' => 'required|integer', 'text' => 'nullable|string|max:4096', 'file' => $this->fileRule(), 'reply_to_id' => 'nullable|integer']);
        $account = Access::accounts()->findOrFail((int) $request->account_id);
        $leadChats = $this->leadChats($leadId, $ingestor);

        // Swipe-reply to one of this lead's messages: it must go out in that message's own chat,
        // so it is sent from that chat's number.
        $replyTo = $request->integer('reply_to_id')
            ? WaLiteMessage::whereIn('chat_id', $leadChats->pluck('id'))->find($request->integer('reply_to_id')) : null;
        if ($replyTo && (int) $replyTo->account_id !== (int) $account->id) {
            $replyAccount = Access::accounts()->find($replyTo->account_id);
            if ($replyAccount && $replyAccount->is_active) {
                $account = $replyAccount;
            } else {
                $replyTo = null;   // that number is not usable here: send as a normal message
            }
        }

        // Reply on the existing conversation with this account if there is one, otherwise the lead's number.
        $chat = $replyTo ? $leadChats->firstWhere('id', $replyTo->chat_id)
            : $leadChats->where('account_id', $account->id)->sortByDesc('last_message_at')->first();
        $to = $chat ? ($chat->phone ?: explode('@', $chat->jid)[0]) : CrmBridge::primaryPhoneForLead($leadId);
        if (! $to) {
            return response()->json(['error' => 'This lead has no phone number saved.'], 422);
        }
        // A template's saved attachment (picked in the composer) is sent from storage.
        $tpl = (! $request->hasFile('file') && $request->integer('template_id'))
            ? \App\WaLite\Automation\Models\Template::where('admin_id', Access::adminId())->find($request->integer('template_id')) : null;
        try {
            if ($tpl && $tpl->media()) {
                $message = \App\WaLite\Automation\Outbox::send($account, $to, $request->input('text'), $tpl->media(), 'template:'.$tpl->id, (int) $leadId, (int) auth()->id());
                \App\WaLite\Automation\Engine::onHumanReply($message->chat);
            } else {
                $message = $sender->send($account, $to, $request->input('text'), $request->file('file'), $replyTo);
            }
            if ($tpl) {
                $tpl->increment('used_count');
            }
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        $msgChat = $message->chat;
        if ($msgChat && (int) $msgChat->lead_id !== (int) $leadId) {
            $lead = CrmBridge::lead($leadId);
            $msgChat->update(['lead_id' => $leadId, 'contact_id' => $lead->{config('walite.crm.lead_contact_column')} ?? null]);
        }

        return response()->json(['message' => Presenter::message($message->load('account'))]);
    }

    /* ---------------- Shared ---------------- */

    /** Newest 50 messages, or those after/before an id (for polling and "load older"). */
    protected function thread($query, Request $request, ?WaLiteChat $chat = null): array
    {
        $base = clone $query;   // untouched copy, for the tick refresh below
        $query->with('account', 'chat');
        if ($after = (int) $request->input('after_id')) {
            $messages = $query->where('id', '>', $after)->orderBy('id')->limit(200)->get();
        } else {
            if ($before = (int) $request->input('before_id')) {
                $query->where('id', '<', $before);
            }
            $messages = $query->orderByDesc('sent_at')->orderByDesc('id')->limit(50)->get()->reverse()->values();
        }
        if ($chat && $request->boolean('mark_read') && $chat->unread_count) {
            $chat->update(['unread_count' => 0]);
        }

        return [
            'messages' => $messages->map(fn ($m) => Presenter::message($m))->values(),
            'chat' => $chat ? Presenter::chat($chat->loadMissing('account')) : null,
            'has_more' => $messages->count() >= 50 && ! $request->input('after_id'),
            // Current tick state of recently sent messages, so bubbles already on
            // screen move from ✓ to ✓✓ to blue ✓✓ while the chat is open.
            'statuses' => (clone $base)->where('from_me', true)->whereNotNull('status')
                ->orderByDesc('id')->limit(100)->pluck('status', 'id'),
            // Messages edited or deleted for everyone lately, so bubbles already on screen update in place.
            'changed' => (clone $base)->with('account', 'chat')
                ->where(fn ($w) => $w->where('edited_at', '>=', now()->subMinutes(30))->orWhere('revoked_at', '>=', now()->subMinutes(30)))
                ->orderByDesc('id')->limit(50)->get()->map(fn ($m) => Presenter::message($m))->values(),
        ];
    }

    /**
     * WhatsApp Lite messages for the lead's Timeline tab (newest 400, oldest first).
     * The timeline groups them into conversation blocks on the client.
     */
    public function leadTimeline($leadId, MessageIngestor $ingestor)
    {
        abort_unless(CrmBridge::lead($leadId, Access::adminId()), 404, 'Lead not found');
        $chats = $this->leadChats($leadId, $ingestor);
        $messages = WaLiteMessage::with('account', 'chat')->whereIn('chat_id', $chats->pluck('id'))
            ->orderByDesc('sent_at')->orderByDesc('id')->limit(400)->get()->reverse()->values();

        return response()->json([
            'messages' => $messages->map(fn ($m) => Presenter::message($m))->values(),
            'last_id' => (int) $messages->max('id'),
            'last_update' => (string) WaLiteMessage::whereIn('chat_id', $chats->pluck('id'))->max('updated_at'),
        ]);
    }

    /** Lead ids whose pipeline card gets the "came in through WhatsApp" colour. */
    public function boardLeads()
    {
        $mode = config('walite.board_highlight', 'entry_stage');
        if ($mode === 'off') {
            return response()->json(['lead_ids' => []]);
        }
        $q = \Illuminate\Support\Facades\DB::table('walite_lead_origins as o')
            ->join('leads as l', 'l.id', '=', 'o.lead_id')
            ->where('o.admin_id', Access::adminId())
            ->whereNull('l.deleted_at');
        if ($mode === 'entry_stage') {
            $q->whereColumn('l.stage_id', 'o.stage_id');
        }

        return response()->json(['lead_ids' => $q->pluck('o.lead_id')]);
    }

    public function media(WaLiteMessage $message, GatewayClient $gateway)
    {
        $chat = $message->chat;
        // Anyone in the company who can open the lead may view its media.
        abort_unless($chat && $chat->account && (int) $chat->account->admin_id === Access::adminId(), 403);
        abort_unless($message->media_path, 404);

        $inline = $message->media_mime && preg_match('#^(image|video|audio)/|^application/pdf$#', $message->media_mime);

        // A file WhatsApp delivered is held only by the gateway (see GatewayMedia): stream it from there.
        if (GatewayMedia::isRef($message->media_path)) {
            $gatewayPath = GatewayMedia::gatewayPath($message->media_path);
            $bytes = $gateway->downloadMedia($gatewayPath);
            abort_unless($bytes !== null, 404, 'This file is not available from the WhatsApp gateway right now.');

            $name = $message->media_name ?: basename($gatewayPath);
            $response = response($bytes, 200, [
                'Content-Type' => $message->media_mime ?: 'application/octet-stream',
                'Cache-Control' => 'private, max-age=86400',
            ]);
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
                $inline ? 'inline' : 'attachment', $name, str_replace('%', '', Str::ascii($name))));

            return $response;
        }

        // Older messages, and files we sent ourselves, are on the CRM disk.
        $disk = Storage::disk(config('walite.media_disk', 'local'));
        abort_unless($disk->exists($message->media_path), 404);

        return $disk->response($message->media_path, $message->media_name ?: basename($message->media_path), [
            'Content-Type' => $message->media_mime ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=86400',
        ], $inline ? 'inline' : 'attachment');
    }
}
