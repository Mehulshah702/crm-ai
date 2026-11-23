<?php

namespace App\SetuGroups\Http;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\SetuGroups\Services\Groups;
use App\SetuGroups\Services\Shares;
use App\SetuPro\Services\Perm;
use App\SetuPro\Services\Settings;
use App\WaLite\Services\CrmBridge;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Shared leads: the lead panel's "Shared" section, sharing by hand, and moving your own place for a shared lead. */
class SharesController extends Controller
{
    private function lead(int $id): Lead
    {
        return Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)->visibleTo(auth()->user())->where('leads.id', $id)->firstOrFail();
    }

    public function info(int $lead)
    {
        $l = $this->lead($lead);
        $info = Shares::info($l, auth()->user());
        if ($info['can_share']) {
            $taken = array_merge(array_column($info['people'], 'user_id'), [(int) $l->assigned_to]);
            $info['colleagues'] = collect(CrmBridge::users(Groups::adminId()))->except($taken)->map(fn ($n, $id) => ['id' => (int) $id, 'name' => $n])->values();
        }

        return response()->json($info);
    }

    /** Messages of the WhatsApp groups linked to this lead, for the lead timeline. */
    public function groupMessages(int $lead)
    {
        $l = $this->lead($lead);
        $groups = DB::table('walite_groups')->where('admin_id', $l->admin_id)->where('lead_id', $l->id)->pluck('subject', 'id');
        if ($groups->isEmpty()) {
            return response()->json(['messages' => []]);
        }
        $visible = array_flip(Groups::visibleIds());
        $rows = DB::table('walite_group_messages')->whereIn('group_id', $groups->keys())->where('is_history', 0)
            ->orderByDesc('sent_at')->limit(300)->get();

        return response()->json(['messages' => $rows->map(fn ($m) => [
            'id' => (int) $m->id,
            'group_id' => (int) $m->group_id,
            'group' => $groups[$m->group_id] ?? 'Group',
            'can_open' => isset($visible[$m->group_id]),
            'me' => (bool) $m->from_me,
            'who' => $m->from_me ? ($m->sent_by_user_id ? CrmBridge::userName($m->sent_by_user_id) : ($m->sender_name ?: 'Our number')) : ($m->sender_name ?: ($m->sender_phone ? '+'.$m->sender_phone : 'Member')),
            'text' => Groups::preview($m->type, $m->body, $m->media_name),
            'time' => $m->sent_at ? Carbon::parse($m->sent_at)->toIso8601String() : null,
            'reply_to' => \App\WaLite\Services\QuotedReply::forGroup($m),
        ])->values()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['lead_id' => 'required|integer', 'user_id' => 'required|integer']);
        $l = $this->lead((int) $data['lead_id']);
        abort_if(in_array((int) $l->id, Shares::sharedOnlyIds(auth()->user()), true), 403, 'Only the lead\'s owner can share it further.');
        abort_unless(Shares::enabled((int) $l->admin_id), 422, 'Shared leads are turned off for the company.');
        $s = Shares::share($l, (int) $data['user_id'], 'manual', null, auth()->id());
        abort_unless($s, 422, 'This person already owns the lead, or is not in your company.');

        return response()->json(['ok' => true, 'message' => 'Shared with '.CrmBridge::userName($data['user_id']).'. It appears in their pipeline.']);
    }

    public function destroy(int $share)
    {
        $s = DB::table('setu_lead_shares')->where('id', $share)->where('admin_id', Groups::adminId())->first();
        abort_unless($s, 404);
        $l = $this->lead((int) $s->lead_id);
        $self = (int) $s->user_id === (int) auth()->id();   // anyone may drop a lead shared with them
        abort_unless($self || (int) $l->assigned_to === (int) auth()->id() || ! in_array((int) $l->id, Shares::sharedOnlyIds(auth()->user()), true), 403);
        Shares::unshare((int) $s->id, auth()->id());

        return response()->json(['ok' => true, 'message' => $self ? 'Removed from your pipeline.' : 'No longer shared with '.CrmBridge::userName($s->user_id).'.']);
    }

    /** Move your own place for a shared lead (board drag or the lead panel). */
    public function stage(Request $request, int $share)
    {
        $s = DB::table('setu_lead_shares')->where('id', $share)->where('user_id', auth()->id())->first();
        abort_unless($s, 404, 'This shared lead is not in your pipeline.');
        $stageId = (int) $request->input('stage_id');
        $st = DB::table('pipleline_stages as st')->join('pipelines as p', 'p.id', '=', 'st.pipeline_id')
            ->where('st.id', $stageId)->where('p.admin_id', Groups::adminId())->first(['st.id', 'st.pipeline_id', 'st.name']);
        abort_unless($st, 422, 'Choose a stage of your pipeline.');
        DB::table('setu_lead_shares')->where('id', $s->id)->update(['stage_id' => $st->id, 'pipeline_id' => $st->pipeline_id, 'updated_at' => now()]);

        return response()->json(['ok' => true, 'message' => 'Moved to '.$st->name.' in your pipeline. The owner\'s stage is unchanged.']);
    }

    /** Where leads shared with me land (and, optionally, move the ones I already have). */
    public function destination(Request $request)
    {
        $stageId = (int) $request->input('stage_id');
        $adminId = Groups::adminId();
        $st = $stageId ? DB::table('pipleline_stages as st')->join('pipelines as p', 'p.id', '=', 'st.pipeline_id')
            ->where('st.id', $stageId)->where('p.admin_id', $adminId)->first(['st.id', 'st.pipeline_id', 'st.name']) : null;
        Settings::put($adminId, ['shares.dest.'.auth()->id() => $st ? (string) $st->id : null], auth()->id());
        $moved = 0;
        if ($st && $request->boolean('move_existing')) {
            $moved = DB::table('setu_lead_shares')->where('user_id', auth()->id())->update(['pipeline_id' => $st->pipeline_id, 'stage_id' => $st->id, 'updated_at' => now()]);
        }

        return response()->json(['ok' => true, 'message' => $st ? 'Shared leads will land in '.$st->name.'.'.($moved ? " $moved moved there." : '') : 'Back to the default place.']);
    }

    /** Create a "Group leads" stage at the end of one of my pipelines and use it. */
    public function createStage(Request $request)
    {
        $pid = (int) $request->input('pipeline_id');
        $p = \App\Models\Pipeline::visibleTo(auth()->user())->where('id', $pid)->first();
        abort_unless($p, 404, 'Pipeline not found.');
        abort_unless(Perm::allows('lead_shares.manage'), 403);
        $name = trim((string) $request->input('name', 'Group leads')) ?: 'Group leads';
        $existing = DB::table('pipleline_stages')->where('pipeline_id', $p->id)->where('name', $name)->value('id');
        $id = $existing ?: DB::table('pipleline_stages')->insertGetId([
            'pipeline_id' => $p->id, 'name' => mb_substr($name, 0, 120),
            'position' => (int) DB::table('pipleline_stages')->where('pipeline_id', $p->id)->max('position') + 1,
            'is_locked' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Settings::put(Groups::adminId(), ['shares.dest.'.auth()->id() => (string) $id], auth()->id());

        return response()->json(['ok' => true, 'stage_id' => $id, 'message' => '"'.$name.'" '.($existing ? 'is' : 'added to '.$p->name.' and').' now where shared leads land.']);
    }

    /** Board: which cards are shared (shown as a small "Shared" pill with names). */
    public function flags(Request $request)
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->query('ids')))), 0, 500);
        $ids = $ids ? Lead::visibleTo(auth()->user())->whereIn('leads.id', $ids)->pluck('leads.id')->all() : [];

        return response()->json(['flags' => Shares::flags($ids, Groups::adminId())]);
    }
}
