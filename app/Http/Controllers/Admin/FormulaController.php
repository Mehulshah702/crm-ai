<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FormulaRule;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\CallFollowupType;
use App\Models\ConnectWebsite;
use App\Models\EmailMarketingTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FormulaController extends Controller
{
    private function adminId()
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        if (!auth()->user()->can('formula.rule.view')) {
            abort(403);
        }

        $rules = FormulaRule::with([
            'triggerPipeline', 'triggerStage',
            'actionTruePipeline', 'actionTrueStage',
        ])->where('admin_id', $this->adminId())->latest()->get();

        return view('admin.formula.index', compact('rules'));
    }

    public function create(Request $request)
    {
        if (!auth()->user()->can('formula.rule.create')) {
            abort(403);
        }

        $pipelines      = Pipeline::with('stages')->where('admin_id', $this->adminId())->get();
        $masterPipeline = Pipeline::with('stages')->where('admin_id', $this->adminId())->where('is_master', true)->first();
        $followupTypes  = CallFollowupType::where('admin_id', $this->adminId())->get();
        $tags           = \App\Models\Tag::where('admin_id', $this->adminId())->get();
        $users          = \App\Models\User::where('admin_id', $this->adminId())->get();
        $emailTemplates = EmailMarketingTemplate::whereHas('connectWebsite')
            ->where('admin_id', $this->adminId())
            ->orderBy('name')
            ->get();
        $prePipelineId  = $request->pipeline_id;
        $preStageId     = $request->stage_id;
        return view('admin.formula.create', compact('pipelines', 'masterPipeline', 'followupTypes', 'tags', 'users', 'emailTemplates', 'prePipelineId', 'preStageId'));
    }

    public function store(Request $request)
    {
        if (!auth()->user()->can('formula.rule.create')) {
            abort(403);
        }

        $priorities = implode(',', \App\Models\Lead::PRIORITIES);

        $request->validate([
            'name'                    => 'required|string|max:255',
            'trigger_pipeline_id'     => 'required|exists:pipelines,id',
            'trigger_stage_id'        => 'required|exists:pipleline_stages,id',
            'condition_followup_type' => 'required|string|max:255',
            'condition_count'         => 'required|integer|min:1|max:100',
            'action_true_pipeline_id' => 'nullable|exists:pipelines,id',
            'action_true_stage_id'    => 'nullable|exists:pipleline_stages,id',
            'action_true_label_id'    => 'nullable|exists:tags,id',
            'action_true_user_id'     => 'nullable|exists:users,id',
            'action_true_priority'    => "nullable|in:$priorities",
            'action_true_priority_shift' => 'nullable|string|in:up,down',
            'action_true_email_marketing_template_id' => 'nullable|exists:email_marketing_templates,id',
            'action_false_type'       => 'required|in:skip,move,notify',
            'action_false_pipeline_id'=> 'nullable|required_if:action_false_type,move|exists:pipelines,id',
            'action_false_stage_id'   => 'nullable|required_if:action_false_type,move|exists:pipleline_stages,id',
        ]);

        FormulaRule::create([
            'name'                    => $request->name,
            'admin_id'                => $this->adminId(),
            'status'                  => $request->status ?? 'active',
            'trigger_pipeline_id'     => $request->trigger_pipeline_id,
            'trigger_stage_id'        => $request->trigger_stage_id,
            'condition_followup_type' => $request->condition_followup_type,
            'condition_count'         => $request->condition_count,
            'action_true_pipeline_id' => $request->action_true_pipeline_id,
            'action_true_stage_id'    => $request->action_true_stage_id,
            'action_true_label_id'    => $request->action_true_label_id,
            'action_true_user_id'     => $request->action_true_user_id,
            'action_true_priority'    => $request->action_true_priority,
            'action_true_priority_shift' => $request->action_true_priority_shift,
            'action_true_email_marketing_template_id' => $request->action_true_email_marketing_template_id ?: null,
            'action_false_type'       => $request->action_false_type,
            'action_false_pipeline_id'=> $request->action_false_pipeline_id,
            'action_false_stage_id'   => $request->action_false_stage_id,
        ]);

        return redirect()->route('admin.formula-rules.index')
            ->with('success', 'Formula rule created successfully.');
    }

    public function edit(FormulaRule $formulaRule)
    {
        if (!auth()->user()->can('formula.rule.edit')) {
            abort(403);
        }

        $this->authorizeRule($formulaRule);
        $pipelines      = Pipeline::with('stages')->where('admin_id', $this->adminId())->get();
        $masterPipeline = Pipeline::with('stages')->where('admin_id', $this->adminId())->where('is_master', true)->first();
        $followupTypes  = CallFollowupType::where('admin_id', $this->adminId())->get();
        $tags           = \App\Models\Tag::where('admin_id', $this->adminId())->get();
        $users          = \App\Models\User::where('admin_id', $this->adminId())->get();
        $emailTemplates = EmailMarketingTemplate::whereHas('connectWebsite')
            ->where('admin_id', $this->adminId())
            ->orderBy('name')
            ->get();
        return view('admin.formula.edit', compact('formulaRule', 'pipelines', 'masterPipeline', 'followupTypes', 'tags', 'users', 'emailTemplates'));
    }

    public function update(Request $request, FormulaRule $formulaRule)
    {
        if (!auth()->user()->can('formula.rule.edit')) {
            abort(403);
        }

        $this->authorizeRule($formulaRule);

        $priorities = implode(',', \App\Models\Lead::PRIORITIES);

        $request->validate([
            'name'                    => 'required|string|max:255',
            'trigger_pipeline_id'     => 'required|exists:pipelines,id',
            'trigger_stage_id'        => 'required|exists:pipleline_stages,id',
            'condition_followup_type' => 'required|string|max:255',
            'condition_count'         => 'required|integer|min:1|max:100',
            'action_true_pipeline_id' => 'nullable|exists:pipelines,id',
            'action_true_stage_id'    => 'nullable|exists:pipleline_stages,id',
            'action_true_label_id'    => 'nullable|exists:tags,id',
            'action_true_user_id'     => 'nullable|exists:users,id',
            'action_true_priority'    => "nullable|in:$priorities",
            'action_true_priority_shift' => 'nullable|string|in:up,down',
            'action_true_email_marketing_template_id' => 'nullable|exists:email_marketing_templates,id',
            'action_false_type'       => 'required|in:skip,move,notify',
            'action_false_pipeline_id'=> 'nullable|required_if:action_false_type,move|exists:pipelines,id',
            'action_false_stage_id'   => 'nullable|required_if:action_false_type,move|exists:pipleline_stages,id',
        ]);

        $formulaRule->update([
            'name'                    => $request->name,
            'status'                  => $request->status ?? 'active',
            'trigger_pipeline_id'     => $request->trigger_pipeline_id,
            'trigger_stage_id'        => $request->trigger_stage_id,
            'condition_followup_type' => $request->condition_followup_type,
            'condition_count'         => $request->condition_count,
            'action_true_pipeline_id' => $request->action_true_pipeline_id,
            'action_true_stage_id'    => $request->action_true_stage_id,
            'action_true_label_id'    => $request->action_true_label_id,
            'action_true_user_id'     => $request->action_true_user_id,
            'action_true_priority'    => $request->action_true_priority,
            'action_true_priority_shift' => $request->action_true_priority_shift,
            'action_true_email_marketing_template_id' => $request->action_true_email_marketing_template_id ?: null,
            'action_false_type'       => $request->action_false_type,
            'action_false_pipeline_id'=> $request->action_false_pipeline_id,
            'action_false_stage_id'   => $request->action_false_stage_id,
        ]);

        return redirect()->route('admin.formula-rules.index')
            ->with('success', 'Formula rule updated successfully.');
    }

    public function destroy(FormulaRule $formulaRule)
    {
        if (!auth()->user()->can('formula.rule.delete')) {
            abort(403);
        }

        $this->authorizeRule($formulaRule);
        $formulaRule->delete();

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }
        return redirect()->route('admin.formula-rules.index')
            ->with('success', 'Formula rule deleted.');
    }

    public function toggleStatus(FormulaRule $formulaRule)
    {
        $this->authorizeRule($formulaRule);
        $formulaRule->update([
            'status' => $formulaRule->status === 'active' ? 'draft' : 'active',
        ]);
        return response()->json(['success' => true, 'status' => $formulaRule->status]);
    }

    public function stagesByPipeline(Pipeline $pipeline)
    {
        $stages = $pipeline->stages()->select('id', 'name')->get();
        return response()->json($stages);
    }

    /**
     * Re-fetch templates from every Connect Website URL of the current admin,
     * sync them into the local DB (insert new, update renamed, delete removed),
     * and return the fresh template list as JSON for the create/edit form
     * dropdown.
     */
    public function syncEmailTemplates()
    {
        $adminId  = $this->adminId();
        $websites = ConnectWebsite::where('admin_id', $adminId)->get();

        $failed = [];

        foreach ($websites as $website) {
            try {
                $remote = $this->fetchRemoteTemplates($website->url);
            } catch (\Throwable $e) {
                Log::warning('FormulaController email template sync failed', [
                    'connect_website_id' => $website->id,
                    'url'                => $website->url,
                    'error'              => $e->getMessage(),
                ]);
                $failed[] = [
                    'url'   => $website->url,
                    'error' => $e->getMessage(),
                ];
                continue;
            }

            $this->syncWebsiteTemplates($website, $adminId, $remote);
        }

        $templates = EmailMarketingTemplate::whereHas('connectWebsite')
            ->where('admin_id', $adminId)
            ->orderBy('name')
            ->get()
            ->map(function ($tpl) {
                return [
                    'id'          => $tpl->id,
                    'name'        => $tpl->name,
                    'website_url' => optional($tpl->connectWebsite)->url,
                ];
            });

        return response()->json([
            'success'   => true,
            'templates' => $templates,
            'failed'    => $failed,
        ]);
    }

    /**
     * Hit the remote URL and parse out templates. Throws on any failure.
     *
     * @return array<int, array{external_id: ?int, name: string}>
     */
    private function fetchRemoteTemplates(string $url): array
    {
        $response = Http::timeout(15)->acceptJson()->get($url);

        if (!$response->successful()) {
            throw new \RuntimeException('HTTP ' . $response->status());
        }

        $payload = $response->json();

        if (!is_array($payload) || empty($payload['success']) || !isset($payload['data']) || !is_array($payload['data'])) {
            throw new \RuntimeException('Invalid response shape.');
        }

        $templates = [];
        foreach ($payload['data'] as $item) {
            if (!is_array($item) || empty($item['name'])) {
                continue;
            }
            $templates[] = [
                'external_id' => isset($item['id']) ? (int) $item['id'] : null,
                'name'        => (string) $item['name'],
            ];
        }

        return $templates;
    }

    /**
     * Sync the given remote template set into the local DB for one website.
     */
    private function syncWebsiteTemplates(ConnectWebsite $website, int $adminId, array $remote): void
    {
        DB::transaction(function () use ($website, $adminId, $remote) {
            $existing = EmailMarketingTemplate::where('connect_website_id', $website->id)
                ->whereNotNull('external_id')
                ->get()
                ->keyBy('external_id');

            $seenExternalIds = [];
            $now             = now();
            $toInsert        = [];

            foreach ($remote as $tpl) {
                if ($tpl['external_id'] === null) {
                    continue;
                }
                $extId             = $tpl['external_id'];
                $seenExternalIds[] = $extId;

                if (isset($existing[$extId])) {
                    $local = $existing[$extId];
                    if ($local->name !== $tpl['name']) {
                        $local->update(['name' => $tpl['name']]);
                    }
                } else {
                    $toInsert[] = [
                        'connect_website_id' => $website->id,
                        'admin_id'           => $adminId,
                        'external_id'        => $extId,
                        'name'               => $tpl['name'],
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ];
                }
            }

            if (!empty($toInsert)) {
                EmailMarketingTemplate::insert($toInsert);
            }

            EmailMarketingTemplate::where('connect_website_id', $website->id)
                ->whereNotNull('external_id')
                ->whereNotIn('external_id', $seenExternalIds ?: [0])
                ->delete();
        });
    }

    private function authorizeRule(FormulaRule $rule)
    {
        abort_if($rule->admin_id !== $this->adminId(), 403);
    }
}
