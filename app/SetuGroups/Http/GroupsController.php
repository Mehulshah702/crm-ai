<?php

namespace App\SetuGroups\Http;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\SetuGroups\Services\GroupIngestor;
use App\SetuGroups\Services\Groups;
use App\SetuGroups\Services\Shares;
use App\SetuPro\Services\Perm;
use App\SetuPro\Services\Settings;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\Access;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** WhatsApp Lite → Groups: the groups you are in, WhatsApp Web style, and which of your groups the CRM may see. */
class GroupsController extends Controller
{
    public function index()
    {
        $adminId = Groups::adminId();
        $manage = Perm::allows('whatsapp_lite.groups_manage');
        $myNumbers = WaLiteAccount::where('admin_id', $adminId)->where('user_id', auth()->id())->orderBy('name')->get(['id', 'name', 'phone', 'status']);
        $numbers = $manage ? WaLiteAccount::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name', 'phone', 'status', 'user_id']) : $myNumbers;
        $stages = [];
        foreach (\App\Models\Pipeline::visibleTo(auth()->user())->with('stages')->orderBy('id')->get() as $p) {
            $stages[] = ['pipeline' => $p->name, 'master' => (bool) $p->is_master, 'stages' => $p->stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()];
        }
        [$destPipeline, $destStage] = Shares::destination(auth()->user());

        return view('groups.index', [
            'manage' => $manage,
            'numbers' => $numbers,
            'myNumbers' => $myNumbers,
            'settings' => Groups::settings($adminId),
            'stageTree' => $stages,
            'myDestStage' => $destStage,
            'myDestChosen' => (bool) Settings::get($adminId, 'shares.dest.'.auth()->id()),
            'allStages' => $manage ? DB::table('pipleline_stages as s')->join('pipelines as p', 'p.id', '=', 's.pipeline_id')->where('p.admin_id', $adminId)
                ->orderBy('p.id')->orderBy('s.position')->get(['s.id', 's.name', 'p.name as pipeline']) : collect(),
        ]);
    }

    /** Shared groups this person can open. */
    public function list(Request $request)
    {
        $ids = Groups::visibleIds();
        $q = trim((string) $request->query('q', ''));
        $rows = DB::table('walite_groups as g')->whereIn('g.id', $ids ?: [0])
            ->leftJoin('walite_group_reads as r', fn ($j) => $j->on('r.group_id', '=', 'g.id')->where('r.user_id', auth()->id()))
            ->leftJoin('leads as l', fn ($j) => $j->on('l.id', '=', 'g.lead_id')->whereNull('l.deleted_at'))   // a deleted lead is no lead
            ->when($q !== '', fn ($w) => $w->where('g.subject', 'like', '%'.$q.'%'))
            ->orderByRaw('g.last_message_at IS NULL')->orderByDesc('g.last_message_at')->orderBy('g.subject')
            ->get(['g.*', 'r.read_at', 'l.id as live_lead_id', 'l.title as lead_title']);
        $unread = DB::table('walite_group_messages as m')
            ->leftJoin('walite_group_reads as r', fn ($j) => $j->on('r.group_id', '=', 'm.group_id')->where('r.user_id', auth()->id()))
            ->whereIn('m.group_id', $ids ?: [0])->where('m.from_me', 0)->where('m.is_history', 0)
            ->where(fn ($w) => $w->whereNull('r.read_at')->orWhereColumn('m.sent_at', '>', 'r.read_at'))
            ->groupBy('m.group_id')->selectRaw('m.group_id, COUNT(*) AS n')->pluck('n', 'group_id');

        return response()->json(['groups' => $rows->map(fn ($g) => [
            'id' => (int) $g->id,
            'subject' => $g->subject ?: 'Group',
            'size' => (int) $g->size,
            'preview' => $g->last_preview,
            'time' => $g->last_message_at ? Carbon::parse($g->last_message_at)->toIso8601String() : null,
            'unread' => (int) ($unread[$g->id] ?? 0),
            'lead' => $g->live_lead_id ? ['id' => (int) $g->live_lead_id, 'title' => $g->lead_title] : null,
        ])->values()]);
    }

    public function messages(Request $request, int $group)
    {
        $g = Groups::find($group);
        $before = (int) $request->query('before', 0);
        $msgs = DB::table('walite_group_messages')->where('group_id', $g->id)
            ->when($before, fn ($w) => $w->where('id', '<', $before))
            ->orderByDesc('sent_at')->orderByDesc('id')->limit(80)->get()->reverse()->values();
        DB::table('walite_group_reads')->updateOrInsert(['group_id' => $g->id, 'user_id' => auth()->id()], ['read_at' => now()]);
        $posting = Groups::postingAccount($g);

        return response()->json([
            'group' => $this->groupHead($g),
            'messages' => $msgs->map(fn ($m) => $this->present($m))->all(),
            'can_post' => (bool) $posting && ! ($g->announce && ! $this->isGroupAdmin($g, $posting)),
            'posting_as' => $posting ? ($posting->user_id === auth()->id() ? 'your number '.$posting->name : 'the company number '.$posting->name) : null,
            'read_only_reason' => $posting ? ($g->announce && ! $this->isGroupAdmin($g, $posting) ? 'Only group admins can send messages in this group.' : null)
                : 'You can read this group. To write, link your own WhatsApp number that is in the group (WhatsApp Lite → Numbers), or ask your admin to set a posting number.',
        ]);
    }

    private function isGroupAdmin(object $g, WaLiteAccount $acc): bool
    {
        $key = CrmBridge::phoneKey($acc->phone);

        return $key && DB::table('walite_group_members')->where('group_id', $g->id)->where('phone_key', $key)->whereNotNull('admin')->exists();
    }

    private function groupHead(object $g): array
    {
        $lead = $g->lead_id ? DB::table('leads')->where('id', $g->lead_id)->whereNull('deleted_at')->first(['id', 'title']) : null;   // a deleted lead is no lead

        return [
            'id' => (int) $g->id, 'subject' => $g->subject ?: 'Group', 'size' => (int) $g->size, 'description' => $g->description,
            'announce' => (bool) $g->announce,
            'lead' => $lead ? ['id' => (int) $lead->id, 'title' => $lead->title, 'url' => \App\SetuPro\Services\Pro::leadUrl((int) $lead->id)] : null,
        ];
    }

    private function present(object $m): array
    {
        return [
            'id' => (int) $m->id,
            'me' => (bool) $m->from_me,
            'who' => $m->from_me ? ($m->sent_by_user_id ? CrmBridge::userName($m->sent_by_user_id) : ($m->sender_name ?: 'Our number')) : ($m->sender_name ?: ($m->sender_phone ? '+'.$m->sender_phone : 'Member')),
            'phone' => $m->sender_phone,
            'via' => $m->from_me && $m->account_id ? DB::table('walite_accounts')->where('id', $m->account_id)->value('name') : null,
            'type' => $m->type,
            'text' => ($m->revoked_at ?? null) ? 'This message was deleted' : $m->body,
            'edited' => (bool) ($m->edited_at ?? null),
            'original' => ($m->edited_at ?? null) && ! ($m->revoked_at ?? null) ? ($m->original_body ?? null) : null,
            'deleted' => (bool) ($m->revoked_at ?? null),
            'media' => ($m->media_path || $m->media_pending) ? ['url' => route('groups.media', $m->id), 'mime' => $m->media_mime, 'name' => $m->media_name, 'pending' => (bool) $m->media_pending] : null,
            'status' => $m->status,
            'time' => $m->sent_at ? Carbon::parse($m->sent_at)->toIso8601String() : null,
            // A swipe-reply: the earlier group message this one answers.
            'reply_to' => \App\WaLite\Services\QuotedReply::forGroup($m),
        ];
    }

    /**
     * The text to store for a message we posted: as the gateway sent it (links made https:// for the preview card),
     * without the "*Name:* " prefix a company number adds for a colleague.
     */
    private function sentBody(string $text, string $sendText, array $sent): ?string
    {
        $out = (isset($sent['text']) && is_string($sent['text']) && $sent['text'] !== '') ? $sent['text'] : $sendText;
        $prefix = substr($sendText, 0, strlen($sendText) - strlen($text));
        if ($prefix !== '' && str_starts_with($out, $prefix)) {
            $out = substr($out, strlen($prefix));
        }

        return $out !== '' ? $out : null;
    }

    public function send(Request $request, int $group, GatewayClient $gateway)
    {
        $g = Groups::find($group);
        $data = $request->validate(['text' => 'nullable|string|max:4000', 'file' => 'nullable|file|max:'.(1024 * (int) config('walite.max_upload_mb', 16)), 'reply_to_id' => 'nullable|integer']);
        // Swipe-reply: only to a message of this same group.
        $replyTo = $request->integer('reply_to_id')
            ? DB::table('walite_group_messages')->where('group_id', $g->id)->where('id', $request->integer('reply_to_id'))->first() : null;
        $text = trim((string) ($data['text'] ?? ''));
        abort_if($text === '' && ! $request->hasFile('file'), 422, 'Type a message or attach a file.');
        $acc = Groups::postingAccount($g);
        abort_unless($acc, 403, 'You can read this group but not write in it: your own WhatsApp number is not a member.');
        abort_if($g->announce && ! $this->isGroupAdmin($g, $acc), 403, 'Only group admins can send messages in this group.');
        abort_unless($acc->status === 'connected', 409, 'The number '.$acc->name.' is not connected. Reconnect it in WhatsApp Lite → Numbers.');

        $sendText = $text;
        if ((int) $acc->user_id !== (int) auth()->id() && $text !== '' && Groups::on((int) $g->admin_id, 'groups.prefix_name')) {
            $sendText = '*'.auth()->user()->name.':* '.$text;   // company number speaking for a colleague
        }
        $media = null;
        $upload = null;
        if ($file = $request->file('file')) {
            $mime = $file->getMimeType() ?: 'application/octet-stream';
            $media = ['base64' => base64_encode(file_get_contents($file->getRealPath())), 'mimetype' => $mime, 'filename' => $file->getClientOriginalName()];
            $path = $file->store('walite/groups/'.$g->id.'/'.date('Y/m'), config('walite.media_disk', 'local'));
            $upload = ['path' => $path, 'mime' => $mime, 'name' => mb_substr($file->getClientOriginalName(), 0, 250), 'size' => $file->getSize(),
                'type' => str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : (str_starts_with($mime, 'audio/') ? 'audio' : 'document'))];
        }
        try {
            $quoted = $replyTo && $replyTo->wa_message_id && ! str_starts_with((string) $replyTo->wa_message_id, 'crm-') ? [
                'id' => $replyTo->wa_message_id,
                'from_me' => (bool) $replyTo->from_me,
                'participant' => $replyTo->sender_jid ?? null,
                'type' => $replyTo->type,
                'text' => $replyTo->body ?: $replyTo->media_name,
            ] : null;
            $sent = $gateway->sendGroup($acc, $g->jid, $sendText !== '' ? $sendText : null, $media, $quoted);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }
        $now = now();
        $id = DB::table('walite_group_messages')->insertGetId([
            'group_id' => $g->id, 'wa_message_id' => substr((string) ($sent['id'] ?? ('crm-'.uniqid())), 0, 100), 'account_id' => $acc->id,
            'sender_phone' => CrmBridge::digits($acc->phone) ?: null, 'sender_name' => $acc->name, 'from_me' => 1, 'sent_by_user_id' => auth()->id(),
            'type' => $upload['type'] ?? 'text', 'body' => $this->sentBody($text, $sendText, $sent),
            'media_mime' => $upload['mime'] ?? null, 'media_name' => $upload['name'] ?? null, 'media_size' => $upload['size'] ?? null, 'media_path' => $upload['path'] ?? null,
            'status' => 'sent', 'sent_at' => isset($sent['timestamp']) ? Carbon::createFromTimestamp((int) $sent['timestamp']) : $now, 'created_at' => $now, 'updated_at' => $now,
        ] + ($replyTo ? \App\WaLite\Services\QuotedReply::columnsFor($replyTo) : []));
        \App\Services\Webhooks\WaLiteWebhooks::groupMessage($id);
        DB::table('walite_groups')->where('id', $g->id)->update(['last_message_at' => $now, 'last_preview' => mb_substr('You: '.Groups::preview($upload['type'] ?? 'text', $text, $upload['name'] ?? null), 0, 255), 'updated_at' => $now]);
        if ($g->lead_id && class_exists(\App\SetuPro\Services\Activity::class)) {
            \App\SetuPro\Services\Activity::touch((int) $g->lead_id);
        }

        return response()->json(['message' => $this->present(DB::table('walite_group_messages')->where('id', $id)->first())]);
    }

    /** Details panel: description, members with colleague / lead tags, the lead, settings. */
    public function info(int $group)
    {
        $g = Groups::find($group);
        $manage = Perm::allows('whatsapp_lite.groups_manage');
        $numbers = DB::table('walite_group_accounts as m')->join('walite_accounts as a', fn ($j) => $j->on('a.id', '=', 'm.account_id')->whereNull('a.deleted_at'))
            ->where('m.group_id', $g->id)->where('m.is_member', 1)->get(['a.id', 'a.name', 'a.user_id', 'a.status', 'm.shared']);

        return response()->json([
            'group' => $this->groupHead($g) + ['download_media' => (bool) $g->download_media, 'posting_account_id' => $g->posting_account_id ? (int) $g->posting_account_id : null],
            'members' => Groups::members($g),
            'numbers' => $numbers->map(fn ($n) => ['id' => (int) $n->id, 'name' => $n->name, 'owner' => $n->user_id ? CrmBridge::userName($n->user_id) : null, 'connected' => $n->status === 'connected', 'shared' => (bool) $n->shared])->values(),
            'shared_with' => DB::table('setu_lead_shares')->where('group_id', $g->id)->pluck('user_id')->map(fn ($u) => CrmBridge::userName($u))->values(),
            'can_manage' => $manage,
            'can_remove' => $this->canRemove($g),
            'can_link' => $manage || Groups::postingAccount($g) !== null,
        ]);
    }

    /** Link the group to a lead (or unlink). Members of the group then share the lead. */
    public function link(Request $request, int $group)
    {
        $g = Groups::find($group);
        abort_unless(Perm::allows('whatsapp_lite.groups_manage') || Groups::postingAccount($g), 403, 'Only members of the group can link it to a lead.');
        $leadId = $request->input('lead_id') ? (int) $request->input('lead_id') : null;
        if ($leadId) {
            abort_unless(Lead::visibleTo(auth()->user())->where('leads.id', $leadId)->exists(), 404, 'Lead not found.');
        }
        DB::table('walite_groups')->where('id', $g->id)->update(['lead_id' => $leadId, 'updated_at' => now()]);
        $g = DB::table('walite_groups')->where('id', $g->id)->first();
        Shares::syncGroup($g);
        if ($leadId) {
            \App\SetuPro\Services\Pro::history($leadId, auth()->id(), 'group_linked', 'WhatsApp group "'.$g->subject.'" linked to this lead');
        }

        return response()->json(['ok' => true, 'message' => $leadId ? 'Group linked. Its CRM members now share this lead.' : 'Group unlinked from the lead.']);
    }

    /** Create a lead for a group member who is not in the CRM yet. */
    public function memberLead(int $group, int $member)
    {
        $g = Groups::find($group);
        $m = DB::table('walite_group_members')->where('group_id', $g->id)->where('id', $member)->first();
        abort_unless($m && $m->phone, 404, 'This member has no phone number we can use.');
        abort_if(\App\SetuGroups\Services\Office::is((int) $g->admin_id, $m->phone), 422, 'This number is marked as office / company. Remove the mark first to make a lead.');
        // A deleted lead does not count: the member row keeps its id until the next group update.
        if ($m->lead_id && \App\WaLite\Services\CrmBridge::leadExists((int) $m->lead_id)) {
            return response()->json(['lead_id' => (int) $m->lead_id, 'message' => 'This member already has a lead.']);
        }
        [$pipelineId, $stageId] = Shares::destination(auth()->user());
        $acc = WaLiteAccount::where('admin_id', $g->admin_id)->where('user_id', auth()->id())->first();
        $pipelineId = $acc->pipeline_id ?? $pipelineId;
        $stageId = $acc->new_lead_stage_id ?? DB::table('pipleline_stages')->where('pipeline_id', $pipelineId)->orderBy('position')->value('id');
        abort_unless($pipelineId && $stageId, 422, 'No pipeline to put the lead in.');
        $now = now();
        $name = $m->name ?: '+'.$m->phone;

        // One lead per number in a project: link the member to the existing lead.
        [$dup] = \App\Services\LeadDuplicateGuard::find((int) $g->admin_id, ['+'.$m->phone]);
        if ($dup) {
            DB::table('walite_group_members')->where('id', $m->id)->update(['lead_id' => $dup->id, 'updated_at' => $now]);

            return response()->json(['lead_id' => $dup->id, 'message' => $name.' is already lead #'.$dup->id.' ('.$dup->title.'); linked to it.']);
        }

        $leadId = DB::transaction(function () use ($g, $m, $name, $pipelineId, $stageId, $now) {
            $contactId = DB::table('contacts')->insertGetId(['name' => $name, 'created_by' => auth()->id(), 'responsible_to' => auth()->id(), 'admin_id' => $g->admin_id, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('contact_company_phones')->insert(['contact_id' => $contactId, 'phone' => '+'.$m->phone, 'type' => 'Personal', 'created_at' => $now, 'updated_at' => $now]);
            $id = DB::table('leads')->insertGetId(['title' => $name.' Lead', 'contact_id' => $contactId, 'pipeline_id' => $pipelineId, 'stage_id' => $stageId,
                'assigned_to' => auth()->id(), 'admin_id' => $g->admin_id, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('lead_histories')->insert(['lead_id' => $id, 'user_id' => auth()->id(), 'action' => 'Lead Created', 'description' => 'Lead created from WhatsApp group "'.$g->subject.'".', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('walite_group_members')->where('id', $m->id)->update(['lead_id' => $id, 'updated_at' => $now]);
            \App\BulkGate\Changes\Raw::created(\App\Models\Contact::class, $contactId);
            \App\BulkGate\Changes\Raw::created(\App\Models\Lead::class, $id);

            return $id;
        });

        return response()->json(['lead_id' => $leadId, 'message' => 'Lead created for '.$name.'.']);
    }

    public function media(int $message, GroupIngestor $ingestor)
    {
        $m = DB::table('walite_group_messages')->where('id', $message)->first();
        abort_unless($m, 404);
        Groups::find((int) $m->group_id);   // may this person open the group?
        if (! $m->media_path && $m->media_pending) {
            $ingestor->fetchMedia((int) $m->id);
            $m = DB::table('walite_group_messages')->where('id', $message)->first();
        }
        abort_unless($m->media_path, 404, 'This file is no longer available from WhatsApp.');
        $disk = Storage::disk(config('walite.media_disk', 'local'));
        abort_unless($disk->exists($m->media_path), 404);

        return response($disk->get($m->media_path), 200, [
            'Content-Type' => $m->media_mime ?: 'application/octet-stream',
            'Content-Disposition' => (str_starts_with((string) $m->media_mime, 'image/') ? 'inline' : 'attachment').'; filename="'.addslashes($m->media_name ?: basename($m->media_path)).'"',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** "Choose groups": the groups one of your numbers is in, and whether the CRM may see each. */
    public function numberGroups(int $account, GatewayClient $gateway, GroupIngestor $ingestor)
    {
        $acc = WaLiteAccount::where('admin_id', Groups::adminId())->findOrFail($account);
        abort_unless((int) $acc->user_id === (int) auth()->id() || Perm::allows('whatsapp_lite.groups_manage'), 403, 'This number belongs to another employee.');
        $live = null;
        $error = null;
        if ($acc->status === 'connected') {
            try {
                $live = $gateway->groups($acc);
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        } else {
            $error = 'This number is not connected, so the list may be out of date.';
        }
        if (is_array($live)) {
            $seen = [];
            foreach ($live as $lg) {
                if (! GroupIngestor::validJid($lg['jid'] ?? '')) {
                    continue;
                }
                $g = $ingestor->groupFor($acc, $lg['jid'], $lg['subject'] ?? '');
                DB::table('walite_groups')->where('id', $g->id)->update(['subject' => mb_substr((string) ($lg['subject'] ?? $g->subject), 0, 255), 'size' => (int) ($lg['size'] ?? $g->size), 'announce' => ! empty($lg['announce'])]);
                $seen[] = $g->id;
            }
            // groups this number has left
            DB::table('walite_group_accounts')->where('account_id', $acc->id)->whereNotIn('group_id', $seen ?: [0])->update(['is_member' => 0]);
        }
        $rows = DB::table('walite_group_accounts as m')->join('walite_groups as g', 'g.id', '=', 'm.group_id')
            ->where('m.account_id', $acc->id)->where('m.is_member', 1)->orderBy('g.subject')->get(['g.id', 'g.subject', 'g.size', 'g.lead_id', 'g.removed_at', 'm.shared', 'm.shared_at']);
        $autoAll = Groups::on((int) $acc->admin_id, 'groups.auto_share_all');

        return response()->json([
            'number' => ['id' => $acc->id, 'name' => $acc->name, 'connected' => $acc->status === 'connected'],
            'auto_share_all' => $autoAll,
            'error' => $error,
            'groups' => $rows->map(fn ($r) => ['id' => (int) $r->id, 'subject' => $r->subject ?: 'Group', 'size' => (int) $r->size, 'shared' => ! $r->removed_at && ($autoAll || (bool) $r->shared), 'removed' => (bool) $r->removed_at, 'linked' => (bool) $r->lead_id])->values(),
        ]);
    }

    /** Share one of your groups into the CRM (or stop sharing). */
    public function share(Request $request, GatewayClient $gateway, GroupIngestor $ingestor)
    {
        $data = $request->validate(['account_id' => 'required|integer', 'group_id' => 'required|integer', 'shared' => 'required|boolean']);
        $acc = WaLiteAccount::where('admin_id', Groups::adminId())->findOrFail($data['account_id']);
        abort_unless((int) $acc->user_id === (int) auth()->id() || Perm::allows('whatsapp_lite.groups_manage'), 403, 'This number belongs to another employee.');
        $row = DB::table('walite_group_accounts')->where('account_id', $acc->id)->where('group_id', $data['group_id'])->first();
        abort_unless($row, 404, 'This number is not in that group.');
        DB::table('walite_group_accounts')->where('id', $row->id)->update([
            'shared' => $data['shared'], 'shared_by' => $data['shared'] ? auth()->id() : null, 'shared_at' => $data['shared'] ? now() : null, 'updated_at' => now(),
        ]);
        if ($data['shared']) {
            DB::table('walite_groups')->where('id', $data['group_id'])->update(['removed_at' => null, 'removed_by' => null]);
        }
        $g = DB::table('walite_groups')->where('id', $data['group_id'])->first();
        // read the members now, so the right colleagues see it straight away
        if ($data['shared'] && $acc->status === 'connected') {
            try {
                $ingestor->meta($acc, $gateway->groupInfo($acc, $g->jid));
            } catch (\Throwable $e) {
                // the next group_meta event fills it in
            }
        }
        $g = Groups::forgetDeadLead(DB::table('walite_groups')->where('id', $g->id)->first());
        if ($data['shared'] && ! $g->lead_id) {
            Shares::ensureGroupLead($g, $acc);
        } elseif ($g->lead_id) {
            Shares::syncGroup($g);
        }

        return response()->json(['ok' => true, 'message' => $data['shared'] ? '"'.$g->subject.'" is now visible in the CRM to its members.' : '"'.$g->subject.'" is private again. Messages already saved stay in the CRM.']);
    }

    private function canRemove(object $g): bool
    {
        if (Perm::allows('whatsapp_lite.groups_manage')) {
            return true;
        }
        // a member may remove a group they shared themselves (not one the company shares automatically)
        return DB::table('walite_group_accounts as m')->join('walite_accounts as a', 'a.id', '=', 'm.account_id')
            ->where('m.group_id', $g->id)->where('m.shared', 1)->where('a.user_id', auth()->id())->exists();
    }

    /**
     * Remove a group from the CRM: nobody sees it, no more messages are saved, its shared leads go.
     * Optional: delete the saved messages and files, and the group's lead. Sharing it again brings it back.
     */
    public function remove(Request $request, int $group)
    {
        $g = Groups::find($group);
        abort_unless($this->canRemove($g), 403, 'Only an admin, or the person who shared this group, can remove it.');
        $deleteMessages = $request->boolean('delete_messages');
        $deleteLead = $request->boolean('delete_lead');
        $leadId = $g->lead_id ? (int) $g->lead_id : null;
        $disk = Storage::disk(config('walite.media_disk', 'local'));

        DB::transaction(function () use ($g, $deleteMessages, $deleteLead, $leadId, $disk) {
            DB::table('walite_group_accounts')->where('group_id', $g->id)->update(['shared' => 0, 'shared_by' => null, 'shared_at' => null, 'updated_at' => now()]);
            foreach (DB::table('setu_lead_shares')->where('group_id', $g->id)->where('source', 'group')->pluck('id') as $sid) {
                Shares::unshare((int) $sid, auth()->id());
            }
            if ($deleteMessages) {
                foreach (DB::table('walite_group_messages')->where('group_id', $g->id)->whereNotNull('media_path')->pluck('media_path') as $p) {
                    try { $disk->delete($p); } catch (\Throwable $e) { /* already gone */ }
                }
                DB::table('walite_group_messages')->where('group_id', $g->id)->delete();
                DB::table('walite_group_reads')->where('group_id', $g->id)->delete();
            }
            if ($leadId) {
                if ($deleteLead) {
                    DB::table('setu_lead_shares')->where('lead_id', $leadId)->delete();
                    \App\SetuSms\SetuSms::nudge((int) $g->admin_id, ['directory']);
                    \App\BulkGate\Changes\Raw::update(\App\Models\Lead::class, [$leadId],
                        fn () => DB::table('leads')->where('id', $leadId)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]));
                }
                \App\SetuPro\Services\Pro::history($leadId, auth()->id(), 'group_removed', 'WhatsApp group "'.$g->subject.'" removed from the CRM'.($deleteLead ? ' (lead deleted)' : ''));
            }
            DB::table('walite_groups')->where('id', $g->id)->update([
                'removed_at' => now(), 'removed_by' => auth()->id(), 'lead_id' => null,
                'last_message_at' => $deleteMessages ? null : $g->last_message_at, 'last_preview' => $deleteMessages ? null : $g->last_preview, 'updated_at' => now(),
            ]);
        });
        Shares::forget();

        return response()->json(['ok' => true, 'message' => 'Group removed from the CRM.'.($deleteLead && $leadId ? ' Lead deleted.' : '')]);
    }

    /** Admin: the company number that posts in a group for colleagues without their own, and media download. */
    public function posting(Request $request, int $group)
    {
        $g = Groups::find($group);
        $data = $request->validate(['posting_account_id' => 'nullable|integer', 'download_media' => 'required|boolean']);
        if (! empty($data['posting_account_id'])) {
            abort_unless(DB::table('walite_group_accounts')->where('group_id', $g->id)->where('account_id', $data['posting_account_id'])->where('is_member', 1)->exists(), 422, 'That number is not in this group.');
        }
        DB::table('walite_groups')->where('id', $g->id)->update(['posting_account_id' => $data['posting_account_id'] ?: null, 'download_media' => $data['download_media'], 'updated_at' => now()]);

        return response()->json(['ok' => true, 'message' => 'Group settings saved.']);
    }

    /** Office / company numbers: never leads. */
    public function officeList()
    {
        return response()->json(['office' => \App\SetuGroups\Services\Office::list(Groups::adminId())]);
    }

    public function officeAdd(Request $request)
    {
        $data = $request->validate(['phone' => 'nullable|string|max:40', 'name' => 'nullable|string|max:190', 'member_id' => 'nullable|integer']);
        $adminId = Groups::adminId();
        $phone = $data['phone'] ?? null;
        $name = $data['name'] ?? null;
        if (! empty($data['member_id'])) {
            $m = DB::table('walite_group_members as m')->join('walite_groups as g', 'g.id', '=', 'm.group_id')->where('g.admin_id', $adminId)
                ->where('m.id', $data['member_id'])->first(['m.phone', 'm.name', 'm.group_id']);
            abort_unless($m, 404);
            Groups::find((int) $m->group_id);
            $phone = $m->phone;
            $name = $name ?: $m->name;
        }
        $phone = CrmBridge::international($phone);
        abort_unless($phone && CrmBridge::phoneKey($phone), 422, 'Enter a mobile number.');
        $row = \App\SetuGroups\Services\Office::add($adminId, $phone, $name, auth()->id());

        return response()->json(['ok' => true, 'id' => $row->id ?? null, 'message' => ($name ?: '+'.$phone).' is marked as office. Their chats are no longer leads.']);
    }

    public function officeRemove(int $id)
    {
        \App\SetuGroups\Services\Office::remove(Groups::adminId(), $id);

        return response()->json(['ok' => true, 'message' => 'No longer marked as office.']);
    }

    /** Admin: company settings for groups and shared leads. */
    public function saveSettings(Request $request)
    {
        $adminId = Groups::adminId();
        $vals = [];
        foreach (Groups::DEFAULTS as $k => $d) {
            if ($k === 'groups.post_mode') {
                $vals[$k] = in_array($request->input('groups_post_mode'), ['own', 'company'], true) ? $request->input('groups_post_mode') : 'own';
            } elseif ($k === 'shares.default_stage_id' || $k === 'groups.lead_stage_id') {
                $sid = (int) $request->input(str_replace('.', '_', $k));
                $vals[$k] = $sid && DB::table('pipleline_stages as s')->join('pipelines as p', 'p.id', '=', 's.pipeline_id')->where('p.admin_id', $adminId)->where('s.id', $sid)->exists() ? (string) $sid : '';
            } else {
                $vals[$k] = $request->boolean(str_replace('.', '_', $k)) ? '1' : '0';
            }
        }
        Settings::put($adminId, $vals, auth()->id());
        $made = Shares::backfillGroupLeads($adminId);

        return response()->json(['ok' => true, 'message' => 'Settings saved.'.($made ? " $made shared group".($made === 1 ? ' is' : 's are').' now on the board as leads.' : '')]);
    }
}
