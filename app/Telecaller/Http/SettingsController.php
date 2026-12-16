<?php

namespace App\Telecaller\Http;

use App\CallFollowups\Telecaller\LeadPusher;
use App\CallFollowups\Telecaller\LeadStatusMap;
use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\User;
use App\Telecaller\Models\TelecallerCall;
use App\Telecaller\Models\TelecallerEvent;
use App\Telecaller\Models\TelecallerSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Throwable;

/** Integrations → Telecaller sync: connection, where new leads go, result → stage rules, event log. */
class SettingsController extends Controller
{
    public function show()
    {
        $adminId = $this->adminId();
        $settings = TelecallerSetting::forAdmin($adminId);
        $rulePipeline = TelecallerSetting::rulePipeline($adminId);

        return view('telecaller.settings', [
            'settings' => $settings,
            'webhookUrl' => url('api/v1/telecaller/webhook'),
            'secretSet' => (string) config('telecaller.webhook_secret') !== '',
            'apiSet' => config('telecaller.api_url') && config('telecaller.api_token'),
            'adminEmail' => User::find($adminId)?->email,
            'pipelines' => Pipeline::where('admin_id', $adminId)->orderByDesc('is_master')->orderBy('id')->get(['id', 'name', 'is_master']),
            'rulePipeline' => $rulePipeline,
            'ruleStages' => $rulePipeline ? PiplelineStages::where('pipeline_id', $rulePipeline->id)->orderBy('position')->get(['id', 'name']) : collect(),
            'users' => User::where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))->orderBy('name')->get(['id', 'name', 'email', 'phone']),
            'leadStatuses' => LeadStatusMap::table($adminId, $settings->lead_status_map),
            'leadSync' => [
                'counts' => DB::table('telecaller_lead_sync')->where('admin_id', $adminId)->groupBy('status')->selectRaw('status, COUNT(*) AS c')->pluck('c', 'status'),
                'last_error' => DB::table('telecaller_lead_sync')->where('admin_id', $adminId)->where('status', 'failed')->orderByDesc('updated_at')->value('last_error'),
            ],
            'events' => TelecallerEvent::where('admin_id', $adminId)->latest('id')->limit(50)->get(),
            'unfiled' => TelecallerEvent::whereNull('admin_id')->where('status', TelecallerEvent::FAILED)->latest('id')->limit(10)->get(),
            'counts' => [
                'calls' => TelecallerCall::where('admin_id', $adminId)->count(),
                'today' => TelecallerCall::where('admin_id', $adminId)->where('started_at', '>=', now()->startOfDay())->count(),
                'failed' => TelecallerEvent::where('admin_id', $adminId)->where('status', TelecallerEvent::FAILED)->count(),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $adminId = $this->adminId();
        $pipelineIds = Pipeline::where('admin_id', $adminId)->pluck('id');
        $stageIds = PiplelineStages::whereIn('pipeline_id', $pipelineIds)->pluck('id');
        $userIds = User::where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))->pluck('id');

        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'pipeline_id' => ['nullable', Rule::in($pipelineIds->all())],
            'new_lead_stage_id' => ['nullable', Rule::in($stageIds->all())],
            'default_assignee_id' => ['nullable', Rule::in($userIds->all())],
            'rules' => 'nullable|array',
            'rules.*.stage_id' => ['nullable', Rule::in($stageIds->all())],
            'rules.*.forward_only' => 'nullable|boolean',
            'push_leads' => 'nullable|boolean',
            'lead_status' => 'nullable|array',
            'lead_status.*.key' => 'required_with:lead_status|string|max:255',
            'lead_status.*.status' => ['required_with:lead_status', Rule::in([...array_keys(LeadStatusMap::STATUSES), LeadStatusMap::KEEP])],
        ]);

        // Only the stages the company really has, and only the choices that differ from the built-in mapping.
        $known = collect(LeadStatusMap::table($adminId))->keyBy('key');
        $statusMap = [];
        foreach ($data['lead_status'] ?? [] as $row) {
            $key = LeadStatusMap::key($row['key']);
            if ($known->has($key) && $row['status'] !== $known[$key]['status']) {
                $statusMap[$key] = $row['status'];
            }
        }

        $triggers = collect(TelecallerSetting::TRIGGERS)->flatMap(fn ($group) => array_keys($group))->all();
        $rules = [];
        foreach ($triggers as $trigger) {
            $r = $data['rules'][$trigger] ?? [];
            if (! empty($r['stage_id'])) {
                $rules[$trigger] = ['stage_id' => (int) $r['stage_id'], 'forward_only' => (bool) ($r['forward_only'] ?? false)];
            }
        }

        TelecallerSetting::forAdmin($adminId)->update([
            'enabled' => (bool) ($data['enabled'] ?? false),
            'pipeline_id' => $data['pipeline_id'] ?? null,
            'new_lead_stage_id' => $data['new_lead_stage_id'] ?? null,
            'default_assignee_id' => $data['default_assignee_id'] ?? null,
            'stage_rules' => $rules,
            'push_leads' => (bool) ($data['push_leads'] ?? false),
            'lead_status_map' => $statusMap ?: null,
        ]);
        LeadPusher::forgetCache();

        return redirect()->route('telecaller.settings')->with('success', 'Telecaller sync settings saved.');
    }

    /** Asks Telecaller's read API whether the token works and which companies it sends. */
    public function check(): JsonResponse
    {
        $url = (string) config('telecaller.api_url');
        $token = (string) config('telecaller.api_token');
        if ($url === '' || $token === '') {
            return response()->json(['ok' => false, 'message' => 'Set TELECALLER_API_URL and TELECALLER_API_TOKEN in SetuCRM\'s .env to check from here. Events still arrive without them.']);
        }
        try {
            $r = Http::timeout(15)->withToken($token)->acceptJson()->get($url.'/api/v1/crm/ping');
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Telecaller is unreachable: '.$e->getMessage()]);
        }
        if (! $r->successful()) {
            return response()->json(['ok' => false, 'message' => 'Telecaller answered HTTP '.$r->status().': '.mb_substr(strip_tags($r->body()), 0, 200)]);
        }
        $mine = User::find($this->adminId())?->email;
        $list = rescue(fn () => Http::timeout(15)->withToken($token)->acceptJson()->get($url.'/api/v1/crm/companies')->json('data'), [], false);
        $companies = collect(is_array($list) ? $list : [])
            ->map(fn ($c) => ($c['name'] ?? '?').' → '.(($c['setucrm_admin_email'] ?? null) ?: 'no SetuCRM email')
                .(strcasecmp((string) ($c['setucrm_admin_email'] ?? ''), (string) $mine) === 0 ? ' (this workspace)' : ''))
            ->implode('; ');

        return response()->json(['ok' => true, 'message' => 'Connected to Telecaller. It '.($r->json('sends_events') ? 'sends events to SetuCRM' : 'does NOT send events yet (SETUCRM_WEBHOOK_URL is empty there)')
            .'. Companies: '.($companies ?: (int) $r->json('companies').' active').'.']);
    }

    /** The call's transcript and summary text, for the "Transcript" button on a call card. */
    public function transcript(int $call): JsonResponse
    {
        $row = TelecallerCall::where('telecaller_call_id', $call)->where('admin_id', $this->adminId())->firstOrFail();
        $summary = $row->payload['summary'] ?? [];

        return response()->json([
            'transcript' => $summary['transcript'] ?? null,
            'summary_text' => $summary['text'] ?? null,
            'language' => $summary['language'] ?? null,
        ]);
    }

    private function adminId(): int
    {
        $user = auth()->user();

        return (int) ($user->admin_id ?? $user->id);
    }
}
