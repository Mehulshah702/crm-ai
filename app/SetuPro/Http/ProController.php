<?php

namespace App\SetuPro\Http;

use App\Models\Lead;
use App\SetuPro\Services\Ai;
use App\SetuPro\Services\Assistant;
use App\SetuPro\Services\Calls;
use App\SetuPro\Services\Duplicates;
use App\SetuPro\Services\Insights;
use App\SetuPro\Services\LeadContext;
use App\SetuPro\Services\Perm;
use App\SetuPro\Services\Pro;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProController extends Controller
{
    /* ============================================================ duplicates */

    public function lookup(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if (! $request->wantsJson()) {
            return view('pro.lookup', ['q' => $q]);
        }

        return response()->json(['results' => Duplicates::find(Pro::adminId(), $q), 'requests' => $this->pendingForMe()]);
    }

    private function pendingForMe(): array
    {
        $u = auth()->user();
        $q = DB::table('setu_lead_requests')->where('admin_id', Pro::adminId())->where('status', 'pending');
        if (! Perm::allows('lead_duplicates.approve')) {
            $q->where('owner_id', $u->id);
        }

        return $q->orderByDesc('id')->limit(30)->get()->map(fn ($r) => [
            'id' => $r->id, 'lead_id' => $r->lead_id, 'lead' => DB::table('leads')->where('id', $r->lead_id)->value('title'),
            'requester' => Pro::userName($r->requester_id), 'owner' => Pro::userName($r->owner_id), 'reason' => $r->reason,
            'when' => \Illuminate\Support\Carbon::parse($r->created_at)->diffForHumans(), 'url' => Pro::leadUrl($r->lead_id),
        ])->all();
    }

    public function requestLead(Request $request, int $lead)
    {
        $u = auth()->user();
        $row = DB::table('leads')->where('id', $lead)->where('admin_id', Pro::adminId())->whereNull('deleted_at')->first(['id', 'title', 'assigned_to', 'admin_id']);
        abort_unless($row, 404);
        abort_if((int) $row->assigned_to === (int) $u->id, 422, 'This lead is already yours.');
        $reason = mb_substr(trim((string) $request->input('reason', '')), 0, 500);
        if (DB::table('setu_lead_requests')->where('lead_id', $lead)->where('requester_id', $u->id)->where('status', 'pending')->exists()) {
            return response()->json(['ok' => true, 'message' => 'You already asked for this lead. Waiting for an answer.']);
        }
        DB::table('setu_lead_requests')->insert(['admin_id' => $row->admin_id, 'lead_id' => $lead, 'requester_id' => $u->id, 'owner_id' => $row->assigned_to,
            'reason' => $reason ?: null, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $managers = DB::table('users')->where('id', $row->admin_id)->pluck('id')->all();
        Pro::notify((int) $row->admin_id, $lead, 'lead_request', $u->name.' asks for the lead "'.$row->title.'"',
            ($reason ? 'Reason: '.$reason.'. ' : '').'Approve to move it to '.$u->name.', or decline to keep it.', array_merge([$row->assigned_to], $managers), url('pro/lookup').'?q=lead:'.$lead);
        Pro::history($lead, (int) $u->id, 'lead_requested', $u->name.' asked to take over this lead'.($reason ? ': '.$reason : '.'));

        return response()->json(['ok' => true, 'message' => 'Request sent to '.Pro::userName($row->assigned_to).($row->assigned_to != $row->admin_id ? ' and your admin' : '').'.']);
    }

    public function decide(Request $request, int $id)
    {
        $u = auth()->user();
        $r = DB::table('setu_lead_requests')->where('id', $id)->where('admin_id', Pro::adminId())->where('status', 'pending')->first();
        abort_unless($r, 404);
        abort_unless(Perm::allows('lead_duplicates.approve') || (int) $r->owner_id === (int) $u->id, 403);
        $approve = $request->input('decision') === 'approve';
        DB::table('setu_lead_requests')->where('id', $id)->update(['status' => $approve ? 'approved' : 'declined', 'decided_by' => $u->id, 'decided_at' => now(), 'updated_at' => now()]);
        $title = DB::table('leads')->where('id', $r->lead_id)->value('title');
        if ($approve) {
            $lead = Lead::find($r->lead_id);
            $lead->assigned_to = $r->requester_id;
            $lead->save();
            DB::table('setu_lead_requests')->where('lead_id', $r->lead_id)->where('status', 'pending')->where('id', '!=', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            Pro::history((int) $r->lead_id, (int) $u->id, 'lead_transferred', 'Lead moved from '.Pro::userName($r->owner_id).' to '.Pro::userName($r->requester_id).' (request approved by '.$u->name.').');
        } else {
            Pro::history((int) $r->lead_id, (int) $u->id, 'lead_request_declined', $u->name.' declined '.Pro::userName($r->requester_id).'\'s request for this lead.');
        }
        Pro::notify(Pro::adminId(), (int) $r->lead_id, 'lead_request', $approve ? 'The lead "'.$title.'" is now yours' : 'Request for "'.$title.'" declined',
            $approve ? $u->name.' approved your request.' : $u->name.' kept the lead with '.Pro::userName($r->owner_id).'. Coordinate with them before contacting the customer.',
            [$r->requester_id], $approve ? Pro::leadUrl((int) $r->lead_id) : url('pro/lookup').'?q=lead:'.$r->lead_id);

        return response()->json(['ok' => true]);
    }

    /** Board badges: other people in contact with each lead, days without activity. */
    public function boardFlags(Request $request)
    {
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) $request->input('ids', '')))), 0, 600);
        $ids = Lead::visibleTo(auth()->user())->whereIn('id', $ids)->pluck('id')->all();
        $others = Duplicates::othersFor($ids);
        $days = Pro::staleDays(Pro::adminId());
        $last = \App\SetuPro\Services\LastAction::for($ids);
        $flags = [];
        foreach (DB::table('leads')->whereIn('id', $ids)->get(['id', 'last_activity_at', 'created_at', 'status']) as $l) {
            $quiet = (int) \Illuminate\Support\Carbon::parse($l->last_activity_at ?: $l->created_at)->diffInDays(now());
            $flags[$l->id] = ['others' => $others[$l->id] ?? [], 'quiet' => $l->status === 'open' && $quiet >= $days ? $quiet : 0, 'last' => $last[$l->id] ?? null];
        }

        return response()->json(['flags' => (object) $flags, 'stale_days' => $days]);
    }

    /** Right panel of the WhatsApp inbox: the lead behind a chat. */
    public function chatInfo(Request $request)
    {
        $leadId = (int) $request->input('lead_id');
        $phone = (string) $request->input('phone', '');
        $out = ['lead' => null, 'others' => [], 'matches' => []];
        if ($leadId && Pro::canSee($leadId)) {
            $f = LeadContext::facts($leadId);
            $f['url'] = Pro::leadUrl($leadId);
            $f['quiet_days'] = $f['days_quiet'];
            $out['lead'] = $f;
            $out['others'] = Duplicates::othersFor([$leadId])[$leadId] ?? [];
            $out['calls'] = DB::table('setu_calls')->where('lead_id', $leadId)->orderByDesc('id')->limit(3)->get()->map(fn ($c) => Calls::present($c))->all();
        }
        if (Pro::phoneKey($phone)) {
            $out['matches'] = array_values(array_filter(Duplicates::find(Pro::adminId(), $phone, null, 5), fn ($r) => $r['id'] !== $leadId));
        }
        $out['ai'] = Ai::ready();

        return response()->json($out);
    }

    /* ==================================================================== AI */

    public function aiStatus()
    {
        return response()->json(['ready' => Ai::ready(), 'why' => Ai::ready() ? null : Ai::whyNotReady(), 'transcribe' => Ai::transcribeReady(),
            'model' => Ai::cfg()['model'], 'manager' => Perm::allows('insights.view_team'), 'can_manage' => Perm::allows('ai.manage')]);
    }

    public function aiAsk(Request $request)
    {
        $d = $request->validate(['q' => 'required|string|max:2000', 'lead_id' => 'nullable|integer']);
        if (! Ai::ready() || ! Ai::feature('assistant')) {
            return response()->json(['error' => Ai::ready() ? 'The AI assistant is switched off in Integrations → Setu AI.' : Ai::whyNotReady()], 422);
        }
        try {
            return response()->json(Assistant::ask(auth()->user(), $d['q'], $d['lead_id'] ?? null));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function aiHistory(Request $request)
    {
        $leadId = $request->input('lead_id') ? (int) $request->input('lead_id') : null;
        $rows = DB::table('setu_ai_messages')->where('user_id', auth()->id())->where('lead_id', $leadId)->orderByDesc('id')->limit(20)->get()->reverse()->values();

        return response()->json(['messages' => $rows->map(fn ($r) => ['role' => $r->role, 'content' => $r->content, 'actions' => json_decode((string) $r->actions, true) ?: []])]);
    }

    public function aiClear(Request $request)
    {
        DB::table('setu_ai_messages')->where('user_id', auth()->id())->where('lead_id', $request->input('lead_id') ?: null)->delete();

        return response()->json(['ok' => true]);
    }

    public function aiAction(Request $request)
    {
        $a = (array) $request->input('action', []);
        try {
            return response()->json(['ok' => true, 'message' => Assistant::run(auth()->user(), $a)]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getStatusCode());
        }
    }

    /** A WhatsApp reply for the open chat, drafted from the lead's whole timeline. Never sent by itself. */
    public function aiReply(Request $request)
    {
        $d = $request->validate(['lead_id' => 'required|integer', 'goal' => 'nullable|string|max:300']);
        abort_unless(Pro::canSee($d['lead_id']), 403);
        // AI switched off for the lead: AI writes no reply for this customer (the employee types their own).
        if (! \App\Services\LeadAi::enabled((int) $d['lead_id'])) {
            \App\Services\LeadAi::logBlocked((int) $d['lead_id'], 'AI blocked: no reply was drafted because AI is off for this lead', ['source' => 'ai_reply'], 10);

            return response()->json(['error' => 'AI is switched off for this lead, so it will not write a reply. Type your own message, or switch AI on with the toggle in the lead panel.'], 422);
        }
        if (! Ai::ready()) {
            return response()->json(['error' => Ai::whyNotReady()], 422);
        }
        try {
            $out = Ai::json([
                ['role' => 'system', 'content' => 'You write the next WhatsApp message a salesperson of an Indian business sends to a customer. '
                    .'Read the lead timeline, answer the customer\'s latest message or move the deal forward. Use the customer\'s language (English, Hindi, Gujarati or Hinglish as they write). '
                    .'Short (1-4 lines), warm, specific, no prices or promises that are not in the timeline. '
                    .'Return JSON: {"text": "<message>", "why": "<one line for the salesperson: what this message aims for>", "alt": "<a second, different option>"}'],
                ['role' => 'user', 'content' => LeadContext::text($d['lead_id'], 60)."\n\nSalesperson: ".auth()->user()->name.(! empty($d['goal']) ? "\nGoal for this message: ".$d['goal'] : '')],
            ], 600);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['text' => trim((string) ($out['text'] ?? $out['reply'] ?? '')), 'why' => $out['why'] ?? null, 'alt' => $out['alt'] ?? null]);
    }

    /* ============================================================== insights */

    public function insights(Request $request)
    {
        $adminId = Pro::adminId();
        $manager = Perm::allows('insights.view_team');
        $userId = $manager && $request->filled('user_id') ? (int) $request->input('user_id') : ($manager ? null : (int) auth()->id());
        $users = DB::table('users')->where(fn ($q) => $q->where('admin_id', $adminId)->orWhere('id', $adminId))->orderBy('name')->pluck('name', 'id');
        abort_if($userId && ! isset($users[$userId]), 404);

        return view('pro.insights', [
            'manager' => $manager, 'userId' => $userId, 'users' => $users,
            'me' => Insights::forUser($adminId, $userId ?: (int) auth()->id()),
            'team' => $manager && ! $userId ? Insights::team($adminId) : [],
            'stale' => Insights::staleLeads($adminId, $userId, 25),
            'funnel' => Insights::funnel($adminId, $userId),
            'aiReady' => Ai::ready(), 'staleDays' => Pro::staleDays($adminId),
        ]);
    }

    public function coach(Request $request)
    {
        if (! Ai::ready()) {
            return response()->json(['error' => Ai::whyNotReady()], 422);
        }
        $adminId = Pro::adminId();
        $manager = Perm::allows('insights.view_team');
        $userId = $manager && $request->filled('user_id') ? (int) $request->input('user_id') : ($manager ? null : (int) auth()->id());
        $data = ['person' => $userId ? Insights::forUser($adminId, $userId) : null, 'team' => $userId ? null : Insights::team($adminId),
            'quiet_leads' => Insights::staleLeads($adminId, $userId, 20), 'funnel' => Insights::funnel($adminId, $userId)];
        try {
            $text = Ai::chat([
                ['role' => 'system', 'content' => 'You are a sales coach for an Indian SME using SetuCRM. From the numbers, write: 1) a 2-line verdict, 2) the 3-5 most important actions for this week (name the people and leads with #id), '
                    .'3) one habit to improve. '.($userId ? 'Speak to the salesperson directly.' : 'Speak to the owner/manager about the team; compare people fairly and suggest who needs help.')
                    .' Be specific, no generic advice. Markdown, under 220 words. stale_days = '.Pro::staleDays($adminId)],
                ['role' => 'user', 'content' => json_encode($data)],
            ], false, 900);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['text' => $text]);
    }

    /* ========================================================== AI connector */

    public function aiConnector()
    {
        $adminId = Pro::adminId();
        $set = \App\SetuPro\Services\Settings::all($adminId);
        $cfg = Ai::cfg($adminId);
        $stt = Ai::sttCfg($adminId);
        $mask = fn ($k) => $k ? str_repeat('•', 8).substr($k, -4) : '';

        return view('pro.ai-connector', [
            'canEdit' => Perm::allows('ai.manage'), 'providers' => Ai::PROVIDERS, 'sttProviders' => Ai::STT,
            'provider' => $set['ai.provider'] ?? ($cfg['endpoint'] ? $this->guessProvider($cfg['endpoint']) : 'openrouter'),
            'endpoint' => $cfg['endpoint'], 'model' => $cfg['model'], 'keyMask' => $mask($cfg['key']), 'keyFromEnv' => ! isset($set['ai.key']) && $cfg['key'],
            'enabled' => $cfg['enabled'], 'ready' => Ai::ready($adminId),
            'sttProvider' => $set['stt.provider'] ?? ($stt['endpoint'] ? (str_contains($stt['endpoint'], 'groq') ? 'groq' : (str_contains($stt['endpoint'], 'openai.com') ? 'openai' : 'custom')) : 'groq'),
            'sttEndpoint' => $stt['endpoint'] ?: Ai::STT['groq'][1], 'sttModel' => $stt['endpoint'] ? $stt['model'] : Ai::STT['groq'][2], 'sttKeyMask' => $mask($stt['key']), 'sttLanguage' => $stt['language'] ?? '',
            'sttReady' => Ai::transcribeReady($adminId),
            'features' => ['assistant' => Ai::feature('assistant', $adminId), 'nudges' => Ai::feature('nudges', $adminId), 'call_summary' => Ai::feature('call_summary', $adminId)],
            'staleDays' => Pro::staleDays($adminId), 'nudgeTime' => config('setupro.nudge_time'),
            'usage' => DB::table('setu_ai_messages')->where('admin_id', $adminId)->where('role', 'assistant')->where('created_at', '>=', now()->subDays(30))->count(),
            'callsDone' => DB::table('setu_calls')->where('admin_id', $adminId)->where('ai_status', 'done')->where('updated_at', '>=', now()->subDays(30))->count(),
        ]);
    }

    private function guessProvider(string $endpoint): string
    {
        foreach (Ai::PROVIDERS as $k => $p) {
            if ($p[1] && str_starts_with($endpoint, $p[1])) {
                return $k;
            }
        }

        return 'custom';
    }

    public function saveAiConnector(Request $request)
    {
        abort_unless(Perm::allows('ai.manage'), 403, 'Only an admin can change the AI connection.');
        $d = $request->validate([
            'provider' => 'required|in:'.implode(',', array_keys(Ai::PROVIDERS)), 'endpoint' => 'nullable|url|max:300', 'model' => 'nullable|string|max:120',
            'key' => 'nullable|string|max:400', 'clear_key' => 'nullable|boolean', 'enabled' => 'nullable|boolean',
            'stt_provider' => 'required|in:'.implode(',', array_keys(Ai::STT)), 'stt_endpoint' => 'nullable|url|max:300', 'stt_model' => 'nullable|string|max:120',
            'stt_key' => 'nullable|string|max:400', 'stt_clear_key' => 'nullable|boolean', 'stt_language' => 'nullable|string|max:10',
            'f_assistant' => 'nullable|boolean', 'f_nudges' => 'nullable|boolean', 'f_call_summary' => 'nullable|boolean', 'stale_days' => 'nullable|integer|min:1|max:60',
        ]);
        $d += array_fill_keys(['endpoint', 'model', 'key', 'clear_key', 'enabled', 'stt_endpoint', 'stt_model', 'stt_key', 'stt_clear_key', 'stt_language',
            'f_assistant', 'f_nudges', 'f_call_summary', 'stale_days'], null);
        $p = Ai::PROVIDERS[$d['provider']];
        $sp = Ai::STT[$d['stt_provider']];
        $vals = [
            'ai.provider' => $d['provider'], 'ai.endpoint' => $d['endpoint'] ?: $p[1], 'ai.model' => $d['model'] ?: $p[2],
            'ai.enabled' => ! empty($d['enabled']) ? '1' : '0',
            'stt.provider' => $d['stt_provider'], 'stt.endpoint' => $d['stt_endpoint'] ?: $sp[1], 'stt.model' => $d['stt_model'] ?: $sp[2], 'stt.language' => $d['stt_language'] ?? '',
            'ai.feature.assistant' => ! empty($d['f_assistant']) ? '1' : '0', 'ai.feature.nudges' => ! empty($d['f_nudges']) ? '1' : '0',
            'ai.feature.call_summary' => ! empty($d['f_call_summary']) ? '1' : '0', 'stale_days' => (string) ($d['stale_days'] ?? config('setupro.stale_days')),
        ];
        if (! empty($d['key'])) {
            $vals['ai.key'] = trim($d['key']);
        } elseif (! empty($d['clear_key'])) {
            $vals['ai.key'] = '';
        }
        if (! empty($d['stt_key'])) {
            $vals['stt.key'] = trim($d['stt_key']);
        } elseif (! empty($d['stt_clear_key'])) {
            $vals['stt.key'] = '';
        }
        \App\SetuPro\Services\Settings::put(Pro::adminId(), $vals, (int) auth()->id());

        return response()->json(['ok' => true, 'ready' => Ai::ready(), 'stt' => Ai::transcribeReady()]);
    }

    /** Sends one tiny request with the saved settings and reports what the provider said. */
    public function testAiConnector()
    {
        abort_unless(Perm::allows('ai.manage'), 403);
        if (! Ai::ready()) {
            return response()->json(['ok' => false, 'message' => Ai::whyNotReady()]);
        }
        $t = microtime(true);
        try {
            $out = Ai::chat([['role' => 'system', 'content' => 'Reply with exactly: Setu AI is connected.'], ['role' => 'user', 'content' => 'Test']], false, 30);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'message' => 'Connected — the model answered in '.round(microtime(true) - $t, 1).' s: "'.mb_substr($out, 0, 120).'"']);
    }

    /* ================================================================= calls */

    public function leadCalls(int $lead)
    {
        abort_unless(Pro::canSee($lead), 404);

        return response()->json(['calls' => DB::table('setu_calls')->where('lead_id', $lead)->orderBy('started_at')->limit(200)->get()->map(fn ($c) => Calls::present($c))]);
    }

    private function call(int $id): object
    {
        $c = DB::table('setu_calls')->where('id', $id)->where('admin_id', Pro::adminId())->first();
        abort_unless($c && (! $c->lead_id || Pro::canSee((int) $c->lead_id) || (int) $c->user_id === (int) auth()->id()), 404);

        return $c;
    }

    public function recording(int $id)
    {
        $c = $this->call($id);
        abort_unless($c->recording_path && Storage::disk(config('setupro.recordings_disk'))->exists($c->recording_path), 404);

        return response()->file(Storage::disk(config('setupro.recordings_disk'))->path($c->recording_path), ['Content-Type' => $c->recording_mime ?: 'audio/mpeg']);
    }

    public function runCallAction(Request $request, int $id)
    {
        $c = $this->call($id);
        $ai = json_decode((string) $c->ai, true) ?: [];
        $i = (int) $request->input('index');
        $a = $ai['actions'][$i] ?? null;
        abort_unless($a, 404);
        if ($request->input('dismiss')) {
            $msg = 'Dismissed.';
        } else {
            $msg = Assistant::run(auth()->user(), $a);
        }
        $ai['done'][$i] = $request->input('dismiss') ? 'dismissed' : 'done';
        DB::table('setu_calls')->where('id', $id)->update(['ai' => json_encode($ai), 'updated_at' => now()]);

        return response()->json(['ok' => true, 'message' => $msg]);
    }

    public function reanalyse(int $id)
    {
        $c = $this->call($id);
        DB::table('setu_calls')->where('id', $c->id)->update(['ai_status' => 'pending', 'ai_error' => null]);
        Calls::analyse($c->id);

        return response()->json(['call' => Calls::present(DB::table('setu_calls')->find($c->id))]);
    }

    /* ======================================================== telecaller page */

    public function telecaller()
    {
        $adminId = Pro::adminId();
        $manager = Perm::allows('telecaller.manage');
        $users = DB::table('users')->where(fn ($q) => $q->where('admin_id', $adminId)->orWhere('id', $adminId))->orderBy('name')->get(['id', 'name']);
        $pipelines = DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $adminId)->orderBy('id')->get(['id', 'name']);
        $stages = DB::table('pipleline_stages')->whereIn('pipeline_id', $pipelines->pluck('id'))->orderBy('position')->get(['id', 'name', 'pipeline_id'])->groupBy('pipeline_id');
        $routes = [];
        foreach ($users as $u) {
            if (! $manager && (int) $u->id !== (int) auth()->id()) {
                continue;
            }
            $r = Calls::route(\App\Models\User::find($u->id));
            $routes[$u->id] = ['name' => $u->name, 'pipeline_id' => $r[0] ?? null, 'stage_id' => $r[1] ?? null,
                'custom' => DB::table('setu_call_routes')->where('user_id', $u->id)->exists()];
        }

        return view('pro.telecaller', [
            'manager' => $manager, 'routes' => $routes, 'pipelines' => $pipelines, 'stages' => $stages,
            'tokens' => DB::table('setu_api_tokens')->where('admin_id', $adminId)->when(! $manager, fn ($q) => $q->where('user_id', auth()->id()))->orderByDesc('id')->get(),
            'recent' => DB::table('setu_calls')->where('admin_id', $adminId)->when(! $manager, fn ($q) => $q->where('user_id', auth()->id()))->orderByDesc('id')->limit(15)->get(),
            'aiReady' => Ai::ready(), 'transcribeReady' => Ai::transcribeReady(), 'apiBase' => url('api/pro'),
        ]);
    }

    public function createToken(Request $request)
    {
        $d = $request->validate(['name' => 'required|string|max:80', 'user_id' => 'nullable|integer']);
        $userId = Perm::allows('telecaller.manage') && ! empty($d['user_id']) ? (int) $d['user_id'] : (int) auth()->id();
        abort_unless(DB::table('users')->where('id', $userId)->where(fn ($q) => $q->where('admin_id', Pro::adminId())->orWhere('id', Pro::adminId()))->exists(), 404);
        $plain = 'setu_'.Str::random(40);
        DB::table('setu_api_tokens')->insert(['admin_id' => Pro::adminId(), 'user_id' => $userId, 'name' => $d['name'], 'token_hash' => hash('sha256', $plain),
            'hint' => substr($plain, -4), 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['token' => $plain]);
    }

    public function deleteToken(int $id)
    {
        DB::table('setu_api_tokens')->where('id', $id)->where('admin_id', Pro::adminId())
            ->when(! Perm::allows('telecaller.manage'), fn ($q) => $q->where('user_id', auth()->id()))->delete();

        return response()->json(['ok' => true]);
    }

    public function saveRoute(Request $request)
    {
        $d = $request->validate(['user_id' => 'required|integer', 'pipeline_id' => 'required|integer', 'stage_id' => 'required|integer']);
        abort_unless(Perm::allows('telecaller.manage') || (int) $d['user_id'] === (int) auth()->id(), 403);
        abort_unless(DB::table('pipelines')->where('id', $d['pipeline_id'])->where('admin_id', Pro::adminId())->exists()
            && DB::table('pipleline_stages')->where('id', $d['stage_id'])->where('pipeline_id', $d['pipeline_id'])->exists(), 422);
        DB::table('setu_call_routes')->updateOrInsert(['user_id' => $d['user_id']],
            ['admin_id' => Pro::adminId(), 'pipeline_id' => $d['pipeline_id'], 'stage_id' => $d['stage_id'], 'updated_at' => now(), 'created_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** Try the whole call flow without the app: optional transcript text and/or a recording file. */
    public function simulate(Request $request)
    {
        $d = $request->validate(['phone' => 'required|string|max:30', 'direction' => 'required|in:in,out', 'status' => 'required|in:answered,missed',
            'duration' => 'nullable|integer|min:0|max:36000', 'name' => 'nullable|string|max:120', 'transcript' => 'nullable|string|max:20000',
            'recording' => 'nullable|file|max:'.(config('setupro.recording_max_mb') * 1024).'|mimetypes:audio/mpeg,audio/mp3,audio/mp4,audio/x-m4a,audio/aac,audio/wav,audio/x-wav,audio/ogg,audio/webm,audio/amr,video/mp4,application/octet-stream']);
        [$call, $leadId, $result] = Calls::log(auth()->user(), $d + ['started_at' => now()->subSeconds((int) ($d['duration'] ?? 0))->toIso8601String()], true);
        if ($request->hasFile('recording')) {
            Calls::storeRecording($call, $request->file('recording'));
        }
        if ($request->hasFile('recording') || ! empty($d['transcript'])) {
            Calls::analyse($call->id);
        }
        $call = DB::table('setu_calls')->find($call->id);

        return response()->json(['ok' => true, 'lead_id' => $leadId, 'result' => $result, 'call' => Calls::present($call), 'url' => $leadId ? Pro::leadUrl($leadId) : null]);
    }
}
