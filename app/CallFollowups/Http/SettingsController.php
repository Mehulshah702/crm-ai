<?php

namespace App\CallFollowups\Http;

use App\CallFollowups\Models\CallFollowupPin;
use App\CallFollowups\Models\CallFollowupPlanLog;
use App\CallFollowups\Models\CallFollowupRule;
use App\CallFollowups\Models\CallFollowupSetting;
use App\CallFollowups\Services\Assigner;
use App\CallFollowups\Services\Planner;
use App\Http\Controllers\Controller;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\User;
use App\Telecaller\Models\TelecallerSetting;
use App\Telecaller\Services\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Settings → Auto follow-ups: the built-in rules (read only), calling hours and assignment, pinned customers, the decision log. */
class SettingsController extends Controller
{
    private const UNITS = ['minutes' => 1, 'hours' => 60, 'days' => 1440];

    public function index()
    {
        $adminId = $this->adminId();
        $pipelines = Pipeline::where('admin_id', $adminId)->orderByDesc('is_master')->orderBy('id')->get(['id', 'name', 'is_master']);
        $stages = PiplelineStages::whereIn('pipeline_id', $pipelines->pluck('id'))->orderBy('pipeline_id')->orderBy('position')->get(['id', 'pipeline_id', 'name']);
        $people = app(Assigner::class)->people($adminId);

        return view('callfollowups::settings', [
            'rules' => CallFollowupRule::where('admin_id', $adminId)->orderBy('id')->get(),
            'settings' => CallFollowupSetting::forAdmin($adminId),
            'pipelines' => $pipelines,
            'stages' => $stages,
            'sources' => Source::where('admin_id', $adminId)->orderBy('name')->get(['id', 'name']),
            'people' => $people,
            'pins' => CallFollowupPin::where('admin_id', $adminId)->with('contact:id,name', 'user:id,name')->latest()->get(),
            'log' => CallFollowupPlanLog::where('admin_id', $adminId)->with('rule:id,name,channel', 'lead.contact:id,name')->latest('id')->limit(60)->get(),
            'open' => Followup::whereIn('source', [Followup::SOURCE_RULE, Followup::SOURCE_RETRY])->open()
                ->whereIn('lead_id', Lead::withoutGlobalScopes()->where('admin_id', $adminId)->select('id'))
                ->with('lead.contact:id,name', 'assignee:id,name')->orderBy('followup_date')->limit(50)->get(),
            'push' => [
                'on' => (bool) TelecallerSetting::forAdmin($adminId)->push_followups,
                'configured' => (string) config('telecaller.api_url') !== '' && (string) config('telecaller.api_token') !== '',
                'counts' => DB::table('telecaller_followup_sync')->where('admin_id', $adminId)->groupBy('status')->selectRaw('status, COUNT(*) AS c')->pluck('c', 'status'),
                'last_error' => DB::table('telecaller_followup_sync')->where('admin_id', $adminId)->where('status', 'failed')->orderByDesc('updated_at')->value('last_error'),
            ],
            'triggers' => CallFollowupRule::TRIGGERS,
            'channels' => CallFollowupRule::CHANNELS,
            'defaultMessage' => CallFollowupRule::DEFAULT_MESSAGE,
            'priorities' => Lead::PRIORITIES,
        ]);
    }

    // -------------------------------------------------------------------------------------- rules

    // The rules are built in (Services\BuiltInRules): the system writes them for every company, so nobody creates or edits one,
    // here or anywhere else; each one is only switched on or off per company (BuiltInRules::SETTINGS, MCP update_builtin_followup_rules).
    // The code that let a person write rules is kept, switched off,
    // until it is removed on purpose: ruleData() below and views/callfollowups/rule-form.blade.php.

    public function storeRule(Request $request)
    {
        abort(403, 'Auto follow-up rules are built in. They are written for every company by the system and cannot be created here.');
    }

    public function updateRule(Request $request, CallFollowupRule $rule)
    {
        abort(403, 'Auto follow-up rules are built in and cannot be edited.');
    }

    /**
     * A rule somebody wrote by hand before the rules were built in can still be switched off (and only off).
     * A built-in rule cannot here: it follows the company's switch (BuiltInRules::SETTINGS).
     */
    public function ruleState(Request $request, CallFollowupRule $rule)
    {
        $this->own($rule);
        abort_if($rule->is_system, 403, 'Built-in rules cannot be changed.');
        $request->validate(['mode' => 'required|in:pause']);

        $rule->update(['is_active' => false]);

        return redirect()->route('callfollowups.index')->with('success', 'Rule paused.');
    }

    /** Only a rule written by hand before the rules were built in can be deleted. */
    public function destroyRule(CallFollowupRule $rule)
    {
        $this->own($rule);
        abort_if($rule->is_system, 403, 'Built-in rules cannot be deleted.');
        $rule->delete();

        return redirect()->route('callfollowups.index')->with('success', 'Rule deleted. Follow-ups it already booked stay.');
    }

    /** Which open leads the rule would apply to right now, and who each would go to. */
    public function preview(CallFollowupRule $rule): JsonResponse
    {
        $this->own($rule);
        $settings = CallFollowupSetting::forAdmin($this->adminId());
        $assigner = app(Assigner::class);

        $query = $rule->filterLeads(Lead::where('admin_id', $this->adminId())->where('status', 'open'));
        $total = (clone $query)->count();
        $planner = app(Planner::class);
        $sample = $query->with('contact:id,name', 'pipeline:id,name', 'stage:id,name')->orderByDesc('id')->limit(8)->get()->map(function (Lead $lead) use ($assigner, $settings, $rule, $planner) {
            $a = $assigner->pick($lead, $settings);

            return [
                'lead' => $lead->contact?->name ?: $lead->title,
                'where' => trim(($lead->pipeline?->name ?? '').' › '.($lead->stage?->name ?? ''), ' ›'),
                'assignee' => $a->userId ? User::whereKey($a->userId)->value('name') : null,
                'reason' => $a->reason,
                // For a WhatsApp rule: the very text this person would be asked to send.
                'message' => $rule->isWhatsapp() ? $planner->composeMessage($rule, $lead, $a) : null,
            ];
        });

        return response()->json(['total' => $total, 'sample' => $sample]);
    }

    // ------------------------------------------------------------------------------------ settings

    public function saveSettings(Request $request)
    {
        $adminId = $this->adminId();
        $people = app(Assigner::class)->people($adminId)->keys()->all();

        $data = $request->validate([
            'hours_start' => ['required', 'regex:/^\d{1,2}:\d{2}$/'],
            'hours_end' => ['required', 'regex:/^\d{1,2}:\d{2}$/'],
            'work_days' => 'nullable|array',
            'work_days.*' => 'integer|between:1,7',
            'assign_enabled' => 'nullable|boolean',
            'use_history' => 'nullable|boolean',
            'history_days' => 'required|integer|between:7,730',
            'move_lead' => 'nullable|boolean',
            'rep_cap' => 'required|integer|between:1,500',
            'per_run_cap' => 'required|integer|between:1,300',
            'weights' => 'nullable|array',
            'weights.*' => 'nullable|numeric|between:0,100',
            'away_user_ids' => 'nullable|array',
            'away_user_ids.*' => [Rule::in($people)],
            'push_followups' => 'nullable|boolean',
        ]);

        CallFollowupSetting::forAdmin($adminId)->update([
            'hours_start' => $data['hours_start'],
            'hours_end' => $data['hours_end'],
            'work_days' => array_map('intval', $data['work_days'] ?? []) ?: [1, 2, 3, 4, 5, 6],
            'assign_enabled' => (bool) ($data['assign_enabled'] ?? false),
            'use_history' => (bool) ($data['use_history'] ?? false),
            'history_days' => $data['history_days'],
            'move_lead' => (bool) ($data['move_lead'] ?? false),
            'rep_cap' => $data['rep_cap'],
            'per_run_cap' => $data['per_run_cap'],
            'weights' => array_merge(CallFollowupSetting::DEFAULT_WEIGHTS, array_map('floatval', array_filter($data['weights'] ?? [], fn ($v) => $v !== null && $v !== ''))),
            'away_user_ids' => array_map('intval', $data['away_user_ids'] ?? []),
        ]);

        $tc = TelecallerSetting::forAdmin($adminId);
        $tc->forceFill(['push_followups' => (bool) ($data['push_followups'] ?? false)])->save();
        \App\CallFollowups\Telecaller\Pusher::forgetCache();

        return redirect()->route('callfollowups.index')->with('success', 'Settings saved.');
    }

    // ----------------------------------------------------------------------------- pins and reassign

    public function storePin(Request $request)
    {
        $adminId = $this->adminId();
        $data = $request->validate([
            'phone' => 'required|string|max:30',
            'user_id' => ['required', Rule::in(app(Assigner::class)->people($adminId)->keys()->all())],
        ]);
        $key = Workspace::phoneKey($data['phone']);
        $contactId = $key ? DB::table('contact_company_phones')
            ->join('contacts', 'contacts.id', '=', 'contact_company_phones.contact_id')
            ->where('contacts.admin_id', $adminId)->whereNull('contacts.deleted_at')
            ->whereRaw(Workspace::digitsSql('contact_company_phones.phone').' LIKE ?', ['%'.$key])
            ->value('contacts.id') : null;
        if (! $contactId) {
            return back()->withErrors(['phone' => 'No contact in this company has that phone number.'])->withInput();
        }

        CallFollowupPin::updateOrCreate(
            ['admin_id' => $adminId, 'contact_id' => $contactId],
            ['user_id' => $data['user_id'], 'created_by' => auth()->id()]
        );

        return redirect()->route('callfollowups.index')->with('success', 'Customer pinned. Their follow-ups now always go to that person.');
    }

    public function destroyPin(CallFollowupPin $pin)
    {
        abort_unless((int) $pin->admin_id === $this->adminId(), 404);
        $pin->delete();

        return redirect()->route('callfollowups.index')->with('success', 'Pin removed.');
    }

    /** A manager gives one follow-up to somebody else (optionally the lead too). */
    public function reassign(Request $request, Followup $followup)
    {
        $adminId = $this->adminId();
        $lead = Lead::withoutGlobalScopes()->where('admin_id', $adminId)->findOrFail($followup->lead_id);
        abort_unless(Lead::visibleTo(auth()->user())->whereKey($lead->id)->exists() || $this->isOwner(), 403);

        $data = $request->validate([
            'user_id' => ['required', Rule::in(app(Assigner::class)->people($adminId)->keys()->all())],
            'move_lead' => 'nullable|boolean',
        ]);
        $user = User::findOrFail($data['user_id']);

        $followup->update([
            'assigned_to' => $user->id, 'assigned_by' => 'manager',
            'assign_reason' => 'Reassigned to '.$user->name.' by '.auth()->user()->name.'.',
        ]);
        if (! empty($data['move_lead']) && (int) $lead->assigned_to !== (int) $user->id) {
            $lead->update(['assigned_to' => $user->id]);
        }
        LeadHistory::create([
            'lead_id' => $lead->id, 'user_id' => auth()->id(), 'action' => 'followup_reassigned',
            'description' => ($followup->type === 'whatsapp' ? 'WhatsApp' : 'Call').' follow-up reassigned to '.$user->name.'.', 'meta' => ['followup_id' => $followup->id],
        ]);

        return request()->expectsJson()
            ? response()->json(['success' => true, 'assignee' => $user->name])
            : back()->with('success', 'Follow-up reassigned to '.$user->name.'.');
    }

    // ---------------------------------------------------------------------------------------- helpers

    private function ruleData(Request $request): array
    {
        $adminId = $this->adminId();
        $pipelineIds = Pipeline::where('admin_id', $adminId)->pluck('id')->all();
        $stageIds = PiplelineStages::whereIn('pipeline_id', $pipelineIds)->pluck('id')->all();

        $d = $request->validate([
            'name' => 'required|string|max:120',
            'trigger' => ['required', Rule::in(array_keys(CallFollowupRule::TRIGGERS))],
            'channel' => ['nullable', Rule::in(array_keys(CallFollowupRule::CHANNELS))],
            'message' => 'nullable|string|max:1000',
            'pipeline_id' => ['nullable', Rule::in($pipelineIds)],
            'stage_id' => ['nullable', Rule::in($stageIds)],
            'source_id' => ['nullable', Rule::in(Source::where('admin_id', $adminId)->pluck('id')->all())],
            'priorities' => 'nullable|array',
            'priorities.*' => Rule::in(Lead::PRIORITIES),
            'delay_value' => 'required|integer|between:0,999',
            'delay_unit' => ['required', Rule::in(array_keys(self::UNITS))],
            'business_hours' => 'nullable|boolean',
            'max_attempts' => 'required|integer|between:1,10',
            'retry_delay_hours' => 'required|numeric|between:0.1,720',
            'idle_days' => 'nullable|integer|between:1,365',
            'title' => 'required|string|max:255',
            'priority' => ['required', Rule::in(Lead::PRIORITIES)],
            'daily_cap' => 'required|integer|between:1,20',
        ]);

        // "Not answered" is about phone calls: a WhatsApp rule cannot use it. No channel means a call (as before channels existed).
        $channel = ($d['channel'] ?? CallFollowupRule::CALL) === CallFollowupRule::WHATSAPP && $d['trigger'] !== CallFollowupRule::NOT_ANSWERED
            ? CallFollowupRule::WHATSAPP : CallFollowupRule::CALL;

        return [
            'name' => $d['name'],
            'trigger' => $d['trigger'],
            'channel' => $channel,
            'message' => $channel === CallFollowupRule::WHATSAPP ? (trim((string) ($d['message'] ?? '')) ?: null) : null,
            'pipeline_id' => $d['pipeline_id'] ?? null,
            'stage_id' => $d['stage_id'] ?? null,
            'source_id' => $d['source_id'] ?? null,
            'priorities' => $d['priorities'] ?? null,
            'delay_minutes' => min(43200, (int) $d['delay_value'] * self::UNITS[$d['delay_unit']]),
            'business_hours' => (bool) ($d['business_hours'] ?? false),
            'max_attempts' => $d['max_attempts'],
            'retry_delay_minutes' => (int) round($d['retry_delay_hours'] * 60),
            'idle_days' => $d['trigger'] === CallFollowupRule::IDLE ? ($d['idle_days'] ?? 7) : null,
            'title' => $d['title'],
            'priority' => $d['priority'],
            'daily_cap' => $d['daily_cap'],
        ];
    }

    private function own(CallFollowupRule $rule): void
    {
        abort_unless((int) $rule->admin_id === $this->adminId(), 404);
    }

    private function isOwner(): bool
    {
        $user = auth()->user();

        return (int) $user->id === (int) ($user->admin_id ?? $user->id);
    }

    private function adminId(): int
    {
        $user = auth()->user();

        return (int) ($user->admin_id ?? $user->id);
    }
}
