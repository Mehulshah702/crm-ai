<?php

namespace App\WaLite\Automation\Http;

use App\WaLite\Automation\Engine;
use App\WaLite\Automation\Models\Bot;
use App\WaLite\Automation\Models\BotRun;
use App\WaLite\Automation\Models\Template;
use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Services\Access;
use App\WaLite\Services\CrmBridge;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

/** WhatsApp Lite → Salesbot. */
class BotController extends Controller
{
    public function index()
    {
        $adminId = Access::adminId();
        $bots = Bot::where('admin_id', $adminId)->orderByDesc('is_active')->orderBy('name')->get();
        $runs = BotRun::with('bot')->where('admin_id', $adminId)->latest('id')->limit(30)->get();
        $leadTitles = DB::table('leads')->whereIn('id', $runs->pluck('lead_id')->filter())->pluck('title', 'id');
        $active = BotRun::where('admin_id', $adminId)->whereIn('status', BotRun::ACTIVE)->selectRaw('bot_id, COUNT(*) n')->groupBy('bot_id')->pluck('n', 'bot_id');

        return view('walite.studio.bots', compact('bots', 'runs', 'leadTitles', 'active') + ['isAdmin' => Access::canSalesbot()]);
    }

    public function create()
    {
        abort_unless(Access::canSalesbot(), 403);

        return $this->editor(new Bot([
            'name' => 'New Salesbot', 'trigger' => 'first_message', 'is_active' => false, 'stop_on_human_reply' => true,
            'trigger_config' => ['match' => 'contains', 'cooldown_hours' => 24],
            'steps' => [
                ['type' => 'message', 'text' => "Hi {first_name}, thanks for contacting us! 🙏\nHow can we help you today?"],
                ['type' => 'question', 'text' => "Reply *1* for product catalogue\nReply *2* for price list\nReply *3* to talk to our team",
                    'branches' => [['keywords' => '1, catalogue, catalog', 'to' => '3'], ['keywords' => '2, price, rate', 'to' => '4']],
                    'else_to' => '5', 'timeout_minutes' => 1440, 'timeout_to' => 'end'],
                ['type' => 'message', 'text' => 'Here is our product catalogue. Our team will call you shortly.'],
                ['type' => 'message', 'text' => 'Our latest price list is on its way. Which product and quantity do you need?'],
                ['type' => 'task', 'text' => 'Call {contact_name} — asked on WhatsApp', 'due_minutes' => 30],
            ],
        ]));
    }

    public function edit(Bot $bot)
    {
        abort_unless(Access::canSalesbot(), 403);
        $this->own($bot);

        return $this->editor($bot);
    }

    private function editor(Bot $bot)
    {
        $adminId = Access::adminId();

        return view('walite.studio.bot-edit', [
            'bot' => $bot,
            'triggers' => Bot::TRIGGERS,
            'stepTypes' => Engine::STEP_TYPES,
            'accounts' => WaLiteAccount::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name', 'phone', 'status']),
            'templates' => Template::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name']),
            'stages' => CrmBridge::stagesByPipeline($adminId),
            'pipelines' => CrmBridge::pipelines($adminId),
            'users' => CrmBridge::users($adminId),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(Access::canSalesbot(), 403);
        $bot = Bot::create($this->validated($request) + ['admin_id' => Access::adminId(), 'created_by' => auth()->id()]);

        return response()->json(['bot' => $bot, 'redirect' => route('walite.bots.edit', $bot)]);
    }

    public function update(Request $request, Bot $bot)
    {
        abort_unless(Access::canSalesbot(), 403);
        $this->own($bot);
        $bot->update($this->validated($request));

        return response()->json(['bot' => $bot]);
    }

    public function toggle(Bot $bot)
    {
        abort_unless(Access::canSalesbot(), 403);
        $this->own($bot);
        $bot->update(['is_active' => ! $bot->is_active]);
        if (! $bot->is_active) {
            BotRun::where('bot_id', $bot->id)->whereIn('status', BotRun::ACTIVE)->update(['status' => 'stopped', 'resume_at' => null]);
        }

        return response()->json(['is_active' => $bot->is_active]);
    }

    public function destroy(Bot $bot)
    {
        abort_unless(Access::canSalesbot(), 403);
        $this->own($bot);
        BotRun::where('bot_id', $bot->id)->whereIn('status', BotRun::ACTIVE)->update(['status' => 'stopped', 'resume_at' => null]);
        $bot->delete();

        return response()->json(['ok' => true]);
    }

    /** Start a bot for one lead (lead panel / test). */
    public function run(Request $request, Bot $bot)
    {
        $this->own($bot);
        $leadId = $request->integer('lead_id');
        abort_unless($leadId && CrmBridge::lead($leadId, Access::adminId()), 404, 'Lead not found');
        abort_unless($bot->is_active, 422, 'Switch the bot on first.');
        try {
            $run = Engine::startForLead($bot, $leadId);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => $run->status, 'log' => $run->log, 'error' => $run->last_error]);
    }

    /** Bots that can be started by hand, for the lead panel. */
    public function manual()
    {
        return response()->json(['bots' => Bot::where('admin_id', Access::adminId())->where('is_active', true)->orderBy('name')->get(['id', 'name', 'trigger'])]);
    }

    public function stopRun(BotRun $run)
    {
        abort_unless((int) $run->admin_id === Access::adminId(), 404);
        if (in_array($run->status, BotRun::ACTIVE, true)) {
            $run->status = 'stopped';
            $run->resume_at = null;
            $run->note('Stopped by '.CrmBridge::userName(auth()->id()));
            $run->save();
        }

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request): array
    {
        $d = $request->validate([
            'name' => 'required|string|max:120',
            'trigger' => 'required|in:'.implode(',', array_keys(Bot::TRIGGERS)),
            'trigger_config' => 'nullable|array',
            'account_ids' => 'nullable|array',
            'account_ids.*' => 'integer',
            'steps' => 'required|array|min:1|max:40',
            'steps.*.type' => 'required|in:'.implode(',', array_keys(Engine::STEP_TYPES)),
            'stop_on_human_reply' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);
        $own = WaLiteAccount::where('admin_id', Access::adminId())->pluck('id')->all();
        $d['account_ids'] = array_values(array_intersect(array_map('intval', $d['account_ids'] ?? []), $own)) ?: null;
        $cfg = (array) ($d['trigger_config'] ?? []);
        $d['trigger_config'] = [
            'keywords' => mb_substr((string) ($cfg['keywords'] ?? ''), 0, 500),
            'match' => ($cfg['match'] ?? 'contains') === 'exact' ? 'exact' : 'contains',
            'cooldown_hours' => max(1, min(720, (int) ($cfg['cooldown_hours'] ?? 24))),
            'stage_ids' => array_values(array_map('intval', (array) ($cfg['stage_ids'] ?? []))),
        ];
        if ($d['trigger'] === 'keyword' && trim($d['trigger_config']['keywords']) === '') {
            abort(response()->json(['message' => 'Add at least one keyword for the trigger.'], 422));
        }
        if ($d['trigger'] === 'stage' && ! $d['trigger_config']['stage_ids']) {
            abort(response()->json(['message' => 'Pick at least one stage for the trigger.'], 422));
        }
        $allowed = ['type', 'text', 'template_id', 'branches', 'else_to', 'timeout_minutes', 'timeout_to', 'minutes', 'tags', 'stage_id', 'user_id', 'due_minutes', 'to'];
        // Clean the steps as posted, not $d['steps']: validate() keeps only each step's validated
        // "type" (Laravel drops unvalidated array keys), which lost every step's text and branches.
        $d['steps'] = array_map(function ($s) {
            $s = array_intersect_key((array) $s, array_flip(['type', 'text', 'template_id', 'branches', 'else_to', 'timeout_minutes', 'timeout_to', 'minutes', 'tags', 'stage_id', 'user_id', 'due_minutes', 'to']));
            if (isset($s['text'])) {
                $s['text'] = mb_substr((string) $s['text'], 0, 4096);
            }
            if (isset($s['branches'])) {
                $s['branches'] = array_slice(array_values(array_map(fn ($b) => ['keywords' => mb_substr((string) ($b['keywords'] ?? ''), 0, 300), 'to' => (string) ($b['to'] ?? 'next')], (array) $s['branches'])), 0, 10);
            }

            return $s;
        }, array_values((array) $request->input('steps', [])));
        $d['stop_on_human_reply'] = (bool) ($d['stop_on_human_reply'] ?? true);
        $d['is_active'] = (bool) ($d['is_active'] ?? false);
        unset($allowed);

        return $d;
    }

    private function own(Bot $bot): void
    {
        abort_unless((int) $bot->admin_id === Access::adminId(), 404);
    }
}
