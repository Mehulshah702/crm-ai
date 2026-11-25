<?php

namespace App\Social\Http;

use App\Social\Models\SocialAccount;
use App\Social\Models\SocialMessage;
use App\Social\Models\SocialThread;
use App\Social\Services\Meta;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** Chats: one inbox for WhatsApp Lite, Instagram and Facebook Messenger (Kommo "Chats"). */
class ChatsController extends Controller
{
    private function adminId(): int
    {
        $u = auth()->user();

        return (int) ($u->admin_id ?? $u->id);
    }

    private function isAdmin(): bool
    {
        $u = auth()->user();

        if (class_exists(\App\SetuPro\Services\Perm::class)) {
            return \App\SetuPro\Services\Perm::allows('inbox.view_all', $u);   // Users → Roles
        }

        return (int) $u->id === $this->adminId() || (method_exists($u, 'hasRole') && $u->hasRole('Admin'));
    }

    public function index()
    {
        $hasWa = class_exists(\App\WaLite\Models\WaLiteChat::class);
        $numbers = collect();
        if ($hasWa) {
            // every WhatsApp number this person may use: admins see the whole company's (multi-WhatsApp switcher)
            $numbers = \App\WaLite\Services\Access::accounts()->withTrashed()->orderByRaw('deleted_at IS NOT NULL')->orderBy('name')->get()
                ->map(fn ($a) => ['id' => $a->id, 'name' => $a->displayName(), 'phone' => $a->phone, 'status' => $a->trashed() ? 'removed' : $a->status,
                    'owner' => $a->user_id ? (DB::table('users')->where('id', $a->user_id)->value('name') ?? '') : '',
                    'unread' => (int) \App\WaLite\Models\WaLiteChat::where('account_id', $a->id)->sum('unread_count')]);
        }

        return view('social.chats', [
            'hasWa' => $hasWa, 'numbers' => $numbers, 'isAdmin' => $this->isAdmin(),
            'pipelines' => $this->isAdmin() ? DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $this->adminId())->orderBy('id')->pluck('name', 'id') : collect(),
            'channels' => SocialAccount::where('admin_id', $this->adminId())->whereIn('provider', ['instagram', 'facebook'])->count(),
        ]);
    }

    public function list(Request $request)
    {
        $channel = $request->input('channel', 'all');
        $term = trim((string) $request->input('q', ''));
        $unread = $request->input('filter') === 'unread';
        $accountId = (int) $request->input('account');           // one WhatsApp number
        $pipelineId = $this->isAdmin() ? (int) $request->input('pipeline') : 0;   // a whole pipeline's chats
        if ($accountId) {
            $channel = 'whatsapp';
        }
        $items = collect();

        if (in_array($channel, ['all', 'whatsapp'], true) && class_exists(\App\WaLite\Models\WaLiteChat::class)) {
            $q = \App\WaLite\Models\WaLiteChat::with('account')->whereIn('account_id', \App\WaLite\Services\Access::accounts()->withTrashed()->pluck('id'));
            if ($accountId) {
                $q->where('account_id', $accountId);
            }
            if ($pipelineId) {
                $q->where(fn ($w) => $w->whereIn('lead_id', DB::table('leads')->where('pipeline_id', $pipelineId)->select('id'))
                    ->orWhereIn('account_id', \App\WaLite\Models\WaLiteAccount::withTrashed()->where('pipeline_id', $pipelineId)->select('id')));
            }
            if ($term !== '') {
                $d = preg_replace('/\D+/', '', $term);
                $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->when(strlen($d) >= 3, fn ($x) => $x->orWhere('phone', 'like', "%$d%")));
            }
            if ($unread) {
                $q->where('unread_count', '>', 0);
            }
            foreach ($q->orderByDesc('last_message_at')->limit(80)->get() as $c) {
                $items->push(['key' => 'wa:'.$c->id, 'channel' => 'whatsapp', 'id' => $c->id, 'name' => $c->displayName(), 'sub' => $c->phone ? '+'.$c->phone : null,
                    'preview' => $c->last_message_preview, 'time' => optional($c->last_message_at)->toIso8601String(), 'unread' => (int) $c->unread_count,
                    'account' => $c->account ? $c->account->displayName() : null, 'lead_id' => $c->lead_id, 'can_reply' => $c->account && ! $c->account->trashed(),
                    'avatar' => \Illuminate\Support\Facades\Route::has('groups.avatar.chat') ? route('groups.avatar.chat', $c->id) : null]);
            }
        }
        if (in_array($channel, ['all', 'instagram', 'facebook'], true)) {
            $q = SocialThread::with('account')->where('admin_id', $this->adminId());
            if ($pipelineId) {
                $q->whereIn('lead_id', DB::table('leads')->where('pipeline_id', $pipelineId)->select('id'));
            }
            if ($channel !== 'all') {
                $q->where('provider', $channel);
            }
            if (! $this->isAdmin()) {
                $q->where(fn ($w) => $w->whereNull('lead_id')->orWhereIn('lead_id', DB::table('leads')->where('assigned_to', auth()->id())->select('id')));
            }
            if ($term !== '') {
                $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->orWhere('username', 'like', "%$term%"));
            }
            if ($unread) {
                $q->where('unread_count', '>', 0);
            }
            foreach ($q->orderByDesc('last_message_at')->limit(80)->get() as $t) {
                $items->push(['key' => $t->provider.':'.$t->id, 'channel' => $t->provider, 'id' => $t->id, 'name' => $t->displayName(),
                    'sub' => $t->username ? '@'.$t->username : null, 'avatar' => $t->avatar_url, 'preview' => $t->last_preview,
                    'time' => optional($t->last_message_at)->toIso8601String(), 'unread' => (int) $t->unread_count,
                    'account' => $t->account->name ?? null, 'lead_id' => $t->lead_id, 'can_reply' => $t->canReply()]);
            }
        }
        $items = $items->sortByDesc('time')->values()->take(120);
        // A deleted lead is no lead: its chat shows as unlinked until the next message makes a new one.
        $titles = DB::table('leads')->whereIn('id', $items->pluck('lead_id')->filter())->whereNull('deleted_at')->pluck('title', 'id');

        return response()->json(['items' => $items->map(fn ($i) => array_merge($i, [
            'lead_id' => $i['lead_id'] && $titles->has($i['lead_id']) ? $i['lead_id'] : null,
            'lead_title' => $i['lead_id'] ? ($titles[$i['lead_id']] ?? null) : null,
        ]))->values()]);
    }

    public function messages(Request $request, SocialThread $thread)
    {
        $this->own($thread);
        $q = SocialMessage::where('thread_id', $thread->id);
        if ($after = (int) $request->input('after_id')) {
            $msgs = $q->where('id', '>', $after)->orderBy('id')->limit(200)->get();
        } else {
            $msgs = $q->orderByDesc('sent_at')->orderByDesc('id')->limit(60)->get()->reverse()->values();
        }
        if ($thread->unread_count) {
            $thread->update(['unread_count' => 0]);
        }
        $names = DB::table('users')->whereIn('id', $msgs->pluck('sent_by_user_id')->filter())->pluck('name', 'id');

        return response()->json([
            'messages' => $msgs->map(fn ($m) => ['id' => $m->id, 'from_me' => $m->from_me, 'body' => $m->body, 'time' => optional($m->sent_at)->toIso8601String(),
                'status' => $m->status, 'attachments' => $m->attachments, 'sender' => $m->from_me ? ($names[$m->sent_by_user_id] ?? 'Page') : $thread->displayName()])->values(),
            'can_reply' => $thread->canReply(),
            'reply_note' => $thread->canReply() ? null : 'Meta only allows replies within 24 hours of the customer\'s last message.',
        ]);
    }

    public function send(Request $request, SocialThread $thread)
    {
        $this->own($thread);
        $text = trim((string) $request->validate(['text' => 'required|string|max:1000'])['text']);
        try {
            $mid = Meta::reply($thread, $text);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        $m = SocialMessage::create(['thread_id' => $thread->id, 'account_id' => $thread->account_id, 'external_id' => $mid ?: null, 'from_me' => true,
            'body' => $text, 'status' => 'sent', 'sent_by_user_id' => auth()->id(), 'sent_at' => now()]);
        $thread->update(['last_message_at' => now(), 'last_preview' => mb_substr('You: '.$text, 0, 250)]);
        if ($thread->lead_id && \App\Social\Services\LeadMaker::exists((int) $thread->lead_id)) {
            \App\Social\Services\LeadMaker::history((int) $thread->lead_id, (int) auth()->id(), 'social_message', 'Replied on '.$thread->account->label().': '.mb_substr($text, 0, 500));
        }

        return response()->json(['message' => ['id' => $m->id, 'from_me' => true, 'body' => $text, 'time' => now()->toIso8601String(), 'status' => 'sent', 'sender' => auth()->user()->name]]);
    }

    private function own(SocialThread $t): void
    {
        abort_unless((int) $t->admin_id === $this->adminId(), 404);
    }
}
