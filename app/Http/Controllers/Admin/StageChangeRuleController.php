<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataSourcePipeline;
use App\Models\EmailMarketingTemplate;
use App\Models\Pipeline;
use App\Models\SmsProvider;
use App\Models\SmsTemplate;
use App\Models\StageChangeRule;
use App\Models\StageChangeRuleStep;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsAppAccount;
use App\Services\WhatsappApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StageChangeRuleController extends Controller
{
    private function adminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        $adminId = $this->adminId();

        $rules = StageChangeRule::with(['emailSteps', 'smsSteps'])->where('admin_id', $adminId)->latest()->get();

        $salesPipelines = Pipeline::with('stages')->where('admin_id', $adminId)->get()
            ->keyBy('id');

        $dsPipelines = DataSourcePipeline::with('stages')->where('admin_id', $adminId)->get()
            ->keyBy('id');

        $stagesMap = $salesPipelines->flatMap(fn($p) => $p->stages->keyBy('id'))
            ->merge($dsPipelines->flatMap(fn($p) => $p->stages->keyBy('id')));

        return view('admin.stage_change_rule.index', compact('rules', 'salesPipelines', 'dsPipelines', 'stagesMap'));
    }

    public function create()
    {
        $pipelines      = Pipeline::with('stages')->where('admin_id', $this->adminId())->get();
        $dsPipelines    = DataSourcePipeline::with('stages')->where('admin_id', $this->adminId())->get();
        $masterPipeline = Pipeline::with('stages')->where('admin_id', $this->adminId())->where('is_master', true)->first();
        $tags           = \App\Models\Tag::where('admin_id', $this->adminId())->get();
        $users          = \App\Models\User::where('admin_id', $this->adminId())->get();
        $emailTemplates = EmailMarketingTemplate::with('connectWebsite')
            ->whereHas('connectWebsite')
            ->where('admin_id', $this->adminId())
            ->orderBy('name')
            ->get();

        $whatsappTemplates = WhatsappApiTemplate::where('admin_id', $this->adminId())->orderBy('name')->get();
        $hasWhatsappAccount = WhatsAppAccount::where('admin_id', $this->adminId())
            ->where('is_active', true)
            ->exists();

        $smsTemplates  = SmsTemplate::where('admin_id', $this->adminId())->orderBy('name')->get();
        $hasSmsProvider = SmsProvider::where('admin_id', $this->adminId())
            ->where('is_active', true)
            ->exists();

        return view('admin.stage_change_rule.create', compact(
            'pipelines', 'dsPipelines', 'masterPipeline', 'tags', 'users', 'emailTemplates', 'whatsappTemplates', 'hasWhatsappAccount', 'smsTemplates', 'hasSmsProvider'
        ));
    }

    public function store(Request $request)
    {
        $this->validateRuleRequest($request);

        // Check if trying to use WhatsApp action without configured credentials
        if ($request->action_whatsapp_api && !empty($request->whatsapp_steps)) {
            $hasWhatsappAccount = WhatsAppAccount::where('admin_id', $this->adminId())
                ->where('is_active', true)
                ->exists();

            if (!$hasWhatsappAccount) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', 'WhatsApp action is enabled but no active WhatsApp account is configured. Please add your WhatsApp credentials from Connect Website > WhatsApp Accounts first.');
            }
        }

        // Check if trying to use SMS action without a configured provider
        if ($request->action_sms && !empty($request->sms_steps)) {
            $hasSmsProvider = SmsProvider::where('admin_id', $this->adminId())
                ->where('is_active', true)
                ->exists();

            if (!$hasSmsProvider) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', 'SMS action is enabled but no active SMS provider is configured. Please add a provider from SMS Providers first.');
            }
        }

        DB::transaction(function () use ($request) {
            $rule = StageChangeRule::create([
                'admin_id'                => $this->adminId(),
                'name'                    => $request->name,
                'status'                  => $request->status,
                'trigger_pipeline_type'   => $request->trigger_pipeline_type,
                'trigger_pipeline_id'     => $request->trigger_pipeline_id ?: null,
                'trigger_stage_id'        => $request->trigger_stage_id ?: null,
                'action_move_lead'        => (bool) $request->action_move_lead,
                'action_move_pipeline_id' => $request->action_move_lead ? ($request->action_move_pipeline_id ?: null) : null,
                'action_move_stage_id'    => $request->action_move_lead ? ($request->action_move_stage_id ?: null) : null,
                'action_label_change'     => (bool) $request->action_label_change,
                'action_label_id'         => $request->action_label_id ?: null,
                'action_transfer_user'    => (bool) $request->action_transfer_user,
                'action_user_id'          => $request->action_user_id ?: null,
                'action_reminder'         => (bool) $request->action_reminder,
                'reminder_details'        => $request->reminder_details ?: null,
                'action_priority_change'  => (bool) $request->action_priority_change,
                'action_priority'         => $request->action_priority,
                'action_priority_shift'   => $request->action_priority_shift,
                'action_send_email'       => (bool) $request->action_send_email,
                'action_courier'          => (bool) $request->action_courier,
                'action_whatsapp_followup'=> (bool) $request->action_whatsapp_followup,
                'action_whatsapp_api'     => (bool) $request->action_whatsapp_api,
                'action_sms'              => (bool) $request->action_sms,
                'action_delete_contact'   => (bool) $request->action_delete_contact,
                'action_false_type'       => $request->action_false_type,
                'action_false_pipeline_id'=> $request->action_false_pipeline_id ?: null,
                'action_false_stage_id'   => $request->action_false_stage_id ?: null,
            ]);

            // Only persist steps for actions that are actually enabled. Passing null when an
            // action is off clears its steps, so a disabled action can't leave orphan steps
            // behind that would otherwise re-enable its toggle on the next edit.
            $this->syncEmailSteps($rule, $request->action_send_email ? $request->email_steps : null);
            $this->syncWhatsappSteps($rule, $request->action_whatsapp_api ? $request->whatsapp_steps : null);
            $this->syncSmsSteps($rule, $request->action_sms ? $request->sms_steps : null);
        });

        return redirect()->route('admin.stage-change-rules.index')
            ->with('success', 'Stage change rule created successfully.');
    }

    public function edit(StageChangeRule $stageChangeRule)
    {
        abort_if($stageChangeRule->admin_id !== $this->adminId(), 403);

        $pipelines      = Pipeline::with('stages')->where('admin_id', $this->adminId())->get();
        $dsPipelines    = DataSourcePipeline::with('stages')->where('admin_id', $this->adminId())->get();
        $masterPipeline = Pipeline::with('stages')->where('admin_id', $this->adminId())->where('is_master', true)->first();
        $tags           = \App\Models\Tag::where('admin_id', $this->adminId())->get();
        $users          = \App\Models\User::where('admin_id', $this->adminId())->get();
        $emailTemplates = EmailMarketingTemplate::with('connectWebsite')
            ->whereHas('connectWebsite')
            ->where('admin_id', $this->adminId())
            ->orderBy('name')
            ->get();

        $whatsappTemplates = WhatsappApiTemplate::where('admin_id', $this->adminId())->orderBy('name')->get();
        $hasWhatsappAccount = WhatsAppAccount::where('admin_id', $this->adminId())
            ->where('is_active', true)
            ->exists();

        $smsTemplates  = SmsTemplate::where('admin_id', $this->adminId())->orderBy('name')->get();
        $hasSmsProvider = SmsProvider::where('admin_id', $this->adminId())
            ->where('is_active', true)
            ->exists();

        $rule = $stageChangeRule->load(['emailSteps', 'whatsappSteps', 'smsSteps']);

        return view('admin.stage_change_rule.create', compact(
            'pipelines', 'dsPipelines', 'masterPipeline', 'tags', 'users', 'emailTemplates', 'whatsappTemplates', 'hasWhatsappAccount', 'smsTemplates', 'hasSmsProvider', 'rule'
        ));
    }

    public function update(Request $request, StageChangeRule $stageChangeRule)
    {
        abort_if($stageChangeRule->admin_id !== $this->adminId(), 403);

        $this->validateRuleRequest($request);

        // Check if trying to use WhatsApp action without configured credentials
        if ($request->action_whatsapp_api && !empty($request->whatsapp_steps)) {
            $hasWhatsappAccount = WhatsAppAccount::where('admin_id', $this->adminId())
                ->where('is_active', true)
                ->exists();

            if (!$hasWhatsappAccount) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', 'WhatsApp action is enabled but no active WhatsApp account is configured. Please add your WhatsApp credentials from Connect Website > WhatsApp Accounts first.');
            }
        }

        // Check if trying to use SMS action without a configured provider
        if ($request->action_sms && !empty($request->sms_steps)) {
            $hasSmsProvider = SmsProvider::where('admin_id', $this->adminId())
                ->where('is_active', true)
                ->exists();

            if (!$hasSmsProvider) {
                return redirect()->back()
                    ->withInput()
                    ->with('error', 'SMS action is enabled but no active SMS provider is configured. Please add a provider from SMS Providers first.');
            }
        }

        DB::transaction(function () use ($request, $stageChangeRule) {
            $stageChangeRule->update([
                'name'                    => $request->name,
                'status'                  => $request->status,
                'trigger_pipeline_type'   => $request->trigger_pipeline_type,
                'trigger_pipeline_id'     => $request->trigger_pipeline_id ?: null,
                'trigger_stage_id'        => $request->trigger_stage_id ?: null,
                'action_move_lead'        => (bool) $request->action_move_lead,
                'action_move_pipeline_id' => $request->action_move_lead ? ($request->action_move_pipeline_id ?: null) : null,
                'action_move_stage_id'    => $request->action_move_lead ? ($request->action_move_stage_id ?: null) : null,
                'action_label_change'     => (bool) $request->action_label_change,
                'action_label_id'         => $request->action_label_id ?: null,
                'action_transfer_user'    => (bool) $request->action_transfer_user,
                'action_user_id'          => $request->action_user_id ?: null,
                'action_reminder'         => (bool) $request->action_reminder,
                'reminder_details'        => $request->reminder_details ?: null,
                'action_priority_change'  => (bool) $request->action_priority_change,
                'action_priority'         => $request->action_priority,
                'action_priority_shift'   => $request->action_priority_shift,
                'action_send_email'       => (bool) $request->action_send_email,
                'action_courier'          => (bool) $request->action_courier,
                'action_whatsapp_followup'=> (bool) $request->action_whatsapp_followup,
                'action_whatsapp_api'     => (bool) $request->action_whatsapp_api,
                'action_sms'              => (bool) $request->action_sms,
                'action_delete_contact'   => (bool) $request->action_delete_contact,
                'action_false_type'       => $request->action_false_type,
                'action_false_pipeline_id'=> $request->action_false_pipeline_id ?: null,
                'action_false_stage_id'   => $request->action_false_stage_id ?: null,
            ]);

            // Only persist steps for actions that are actually enabled. Passing null when an
            // action is off clears its steps, so a disabled action can't leave orphan steps
            // behind that would otherwise re-enable its toggle on the next edit.
            $this->syncEmailSteps($stageChangeRule, $request->action_send_email ? $request->email_steps : null);
            $this->syncWhatsappSteps($stageChangeRule, $request->action_whatsapp_api ? $request->whatsapp_steps : null);
            $this->syncSmsSteps($stageChangeRule, $request->action_sms ? $request->sms_steps : null);
        });

        return redirect()->route('admin.stage-change-rules.index')
            ->with('success', 'Stage change rule updated successfully.');
    }

    public function toggleStatus(StageChangeRule $stageChangeRule)
    {
        abort_if($stageChangeRule->admin_id !== $this->adminId(), 403);
        $stageChangeRule->status = $stageChangeRule->status === 'active' ? 'draft' : 'active';
        $stageChangeRule->save();

        return response()->json(['status' => $stageChangeRule->status]);
    }

    public function destroy(StageChangeRule $stageChangeRule)
    {
        abort_if($stageChangeRule->admin_id !== $this->adminId(), 403);
        $stageChangeRule->delete();

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }
        return redirect()->route('admin.stage-change-rules.index')
            ->with('success', 'Stage change rule deleted.');
    }

    private function validateRuleRequest(Request $request): void
    {
        $request->validate([
            'name'                    => 'required|string|max:255',
            'status'                  => 'required|in:active,draft',
            'trigger_pipeline_type'   => 'nullable|string',
            'trigger_pipeline_id'     => 'nullable|integer',
            'trigger_stage_id'        => 'nullable|integer',
            // A move switched on with no target would save as a rule that silently does nothing.
            'action_move_pipeline_id' => 'nullable|required_if:action_move_lead,1|exists:pipelines,id',
            'action_move_stage_id'    => 'nullable|required_if:action_move_lead,1|exists:pipleline_stages,id',
            'action_label_id'         => 'nullable|exists:tags,id',
            'action_user_id'          => 'nullable|exists:users,id',
            'action_priority'         => 'nullable|string',
            'action_priority_shift'   => 'nullable|in:up,down',
            'action_false_type'       => 'required|in:skip,move,notify',
            'action_false_pipeline_id'=> 'nullable|required_if:action_false_type,move|exists:pipelines,id',
            'action_false_stage_id'   => 'nullable|required_if:action_false_type,move|exists:pipleline_stages,id',
            'email_steps'             => 'nullable|string',
            'whatsapp_steps'          => 'nullable|string',
            'sms_steps'               => 'nullable|string',
            'reminder_details'        => 'nullable|string',
        ], [
            'action_move_pipeline_id.required_if'  => 'Move Lead To Pipeline: choose the target pipeline.',
            'action_move_stage_id.required_if'     => 'Move Lead To Pipeline: choose the target stage.',
            'action_false_pipeline_id.required_if' => 'If Condition Not Met: choose the pipeline to move the lead to.',
            'action_false_stage_id.required_if'    => 'If Condition Not Met: choose the stage to move the lead to.',
        ]);

        if ($request->action_whatsapp_api) {
            $steps = json_decode($request->whatsapp_steps ?? '', true);

            if (empty($steps) || !is_array($steps)) {
                throw ValidationException::withMessages([
                    'whatsapp_steps' => ['At least one WhatsApp step is required when WhatsApp API Automation is enabled.'],
                ]);
            }

            foreach ($steps as $i => $step) {
                $num  = $i + 1;
                $unit = $step['delay_unit'] ?? '';

                if (empty($unit)) {
                    throw ValidationException::withMessages(['whatsapp_steps' => ["Step {$num}: Time delay unit is required."]]);
                }

                if ($unit !== 'instant' && (trim($step['delay_value'] ?? '') === '' || (int)($step['delay_value'] ?? -1) < 0)) {
                    throw ValidationException::withMessages(['whatsapp_steps' => ["Step {$num}: Time delay value is required."]]);
                }

                if (empty($step['whatsapp_template'])) {
                    throw ValidationException::withMessages(['whatsapp_steps' => ["Step {$num}: WhatsApp template is required."]]);
                }
            }

            // A step whose template opens with a media header can't be sent without
            // its media, so it's mandatory for those templates and ignored elsewhere.
            $this->assertWhatsappStepsMedia($steps);
        }

        if ($request->action_send_email) {
            $steps = json_decode($request->email_steps ?? '', true);

            if (empty($steps) || !is_array($steps)) {
                throw ValidationException::withMessages([
                    'email_steps' => ['At least one email step is required when Send Email is enabled.'],
                ]);
            }

            $stepErrors = [];
            foreach ($steps as $i => $step) {
                $num = $i + 1;
                $unit = $step['delay_unit'] ?? '';

                if (empty($unit)) {
                    $stepErrors[] = "Step {$num}: Time delay unit is required.";
                }

                if ($unit !== 'instant' && (trim($step['delay_value'] ?? '') === '' || (int)($step['delay_value'] ?? -1) < 0)) {
                    $stepErrors[] = "Step {$num}: Time delay value is required and must be 0 or greater.";
                }

                if (empty($step['email_template'])) {
                    $stepErrors[] = "Step {$num}: Email template is required.";
                }
            }

            if (!empty($stepErrors)) {
                throw ValidationException::withMessages([
                    'email_steps' => $stepErrors,
                ]);
            }
        }

        if ($request->action_sms) {
            $steps = json_decode($request->sms_steps ?? '', true);

            if (empty($steps) || !is_array($steps)) {
                throw ValidationException::withMessages([
                    'sms_steps' => ['At least one SMS step is required when SMS is enabled.'],
                ]);
            }

            foreach ($steps as $i => $step) {
                $num  = $i + 1;
                $unit = $step['delay_unit'] ?? '';

                if (empty($unit)) {
                    throw ValidationException::withMessages(['sms_steps' => ["Step {$num}: Time delay unit is required."]]);
                }

                if ($unit !== 'instant' && (trim($step['delay_value'] ?? '') === '' || (int)($step['delay_value'] ?? -1) < 0)) {
                    throw ValidationException::withMessages(['sms_steps' => ["Step {$num}: Time delay value is required."]]);
                }

                if (empty($step['sms_template'])) {
                    throw ValidationException::withMessages(['sms_steps' => ["Step {$num}: SMS template is required."]]);
                }
            }
        }
    }

    private function syncEmailSteps(StageChangeRule $rule, ?string $stepsJson): void
    {
        $rule->emailSteps()->delete();

        if (!$stepsJson) {
            return;
        }

        $steps = json_decode($stepsJson, true);
        if (!is_array($steps)) {
            return;
        }

        $rows = [];
        foreach (array_values($steps) as $i => $step) {
            $templateId = isset($step['email_template']) && $step['email_template'] !== ''
                ? (int) $step['email_template']
                : null;

            $isInstant  = ($step['delay_unit'] ?? '') === 'instant';

            $rows[] = [
                'stage_change_rule_id' => $rule->id,
                'action_type'          => 'email',
                'sort_order'           => $i,
                'delay_value'          => $isInstant ? null : (isset($step['delay_value']) && $step['delay_value'] !== '' ? (int) $step['delay_value'] : null),
                'delay_unit'           => $step['delay_unit'] ?? 'hours',
                'email_template_id'    => $templateId,
                'created_at'           => now(),
                'updated_at'           => now(),
            ];
        }

        if (!empty($rows)) {
            StageChangeRuleStep::insert($rows);
        }
    }

    private function syncWhatsappSteps(StageChangeRule $rule, ?string $stepsJson): void
    {
        $rule->whatsappSteps()->delete();

        if (!$stepsJson) {
            return;
        }

        $steps = json_decode($stepsJson, true);
        if (!is_array($steps)) {
            return;
        }

        // Header-media type is derived from the template (authoritative), not trusted
        // from the client — mirrors how the bulk batch stores type from the format.
        $templates = $this->whatsappTemplatesByStep($steps);
        $service   = new WhatsappApiService('', '');

        $rows = [];
        foreach (array_values($steps) as $i => $step) {
            $templateId = isset($step['whatsapp_template']) && $step['whatsapp_template'] !== ''
                ? (int) $step['whatsapp_template']
                : null;

            $isInstant = ($step['delay_unit'] ?? '') === 'instant';

            $variableMappings = isset($step['variable_mappings']) && is_array($step['variable_mappings'])
                ? json_encode($step['variable_mappings'])
                : null;

            // Media only sticks when the chosen template actually has a media header.
            $tpl          = $templateId ? $templates->get($templateId) : null;
            $headerFormat = $tpl ? $service->headerMediaFormat(is_array($tpl->template_components) ? $tpl->template_components : []) : null;
            $mediaUrl     = trim((string) ($step['header_media_url'] ?? ''));

            $rows[] = [
                'stage_change_rule_id'       => $rule->id,
                'action_type'                => 'whatsapp',
                'sort_order'                 => $i,
                'delay_value'                => $isInstant ? null : (isset($step['delay_value']) && $step['delay_value'] !== '' ? (int) $step['delay_value'] : null),
                'delay_unit'                 => $step['delay_unit'] ?? 'hours',
                'whatsapp_template_id'       => $templateId,
                'whatsapp_variable_mappings' => $variableMappings,
                'whatsapp_header_media_type' => $headerFormat ? strtolower($headerFormat) : null,
                'whatsapp_header_media_url'  => $headerFormat && $mediaUrl !== '' ? $mediaUrl : null,
                'whatsapp_header_media_name' => $headerFormat && $mediaUrl !== '' ? ($step['header_media_name'] ?? null) : null,
                'created_at'                 => now(),
                'updated_at'                 => now(),
            ];
        }

        if (!empty($rows)) {
            StageChangeRuleStep::insert($rows);
        }
    }

    private function syncSmsSteps(StageChangeRule $rule, ?string $stepsJson): void
    {
        $rule->smsSteps()->delete();

        if (!$stepsJson) {
            return;
        }

        $steps = json_decode($stepsJson, true);
        if (!is_array($steps)) {
            return;
        }

        $rows = [];
        foreach (array_values($steps) as $i => $step) {
            $templateId = isset($step['sms_template']) && $step['sms_template'] !== ''
                ? (int) $step['sms_template']
                : null;

            $isInstant = ($step['delay_unit'] ?? '') === 'instant';

            $rows[] = [
                'stage_change_rule_id' => $rule->id,
                'action_type'          => 'sms',
                'sort_order'           => $i,
                'delay_value'          => $isInstant ? null : (isset($step['delay_value']) && $step['delay_value'] !== '' ? (int) $step['delay_value'] : null),
                'delay_unit'           => $step['delay_unit'] ?? 'hours',
                'sms_template_id'      => $templateId,
                'created_at'           => now(),
                'updated_at'           => now(),
            ];
        }

        if (!empty($rows)) {
            StageChangeRuleStep::insert($rows);
        }
    }

    /* --- WhatsApp header media (image/video/document templates) --- */

    /**
     * Upload the header image for a media-header template and hand back its
     * public URL. MSG91 fetches the media itself when the message is sent, so
     * the file has to live somewhere publicly reachable — hence public/ rather
     * than storage/ (same pattern as the bulk WhatsApp composer).
     */
    public function whatsappMediaUpload(Request $request)
    {
        // WhatsApp only renders JPEG/PNG in an image header.
        $request->validate([
            'file' => 'required|file|image|mimes:jpg,jpeg,png|max:5120',
        ], [
            'file.mimes' => 'WhatsApp image headers accept JPG and PNG files only.',
            'file.max'   => 'The image must be 5 MB or smaller.',
        ]);

        $file = $request->file('file');

        $destDir = public_path('whatsapp-media');
        if (! file_exists($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $origName = $file->getClientOriginalName();
        $fileName = time() . '_' . mt_rand(1000, 9999) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName);
        $file->move($destDir, $fileName);

        return response()->json([
            'url'  => asset('whatsapp-media/' . $fileName),
            'name' => $origName,
        ]);
    }

    /** Templates referenced by a set of decoded WhatsApp steps, keyed by id. */
    private function whatsappTemplatesByStep(array $steps)
    {
        $ids = collect($steps)
            ->pluck('whatsapp_template')
            ->filter(fn ($v) => $v !== '' && $v !== null)
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->all();

        if (empty($ids)) {
            return collect();
        }

        return WhatsappApiTemplate::whereIn('id', $ids)
            ->where('admin_id', $this->adminId())
            ->get()
            ->keyBy('id');
    }

    /**
     * A step whose template opens with a media header (IMAGE/VIDEO/DOCUMENT) is
     * rejected by MSG91 without a media URL, so it is required for those steps.
     * When a URL is supplied it is preflighted the way Meta will fetch it.
     */
    private function assertWhatsappStepsMedia(array $steps): void
    {
        $templates = $this->whatsappTemplatesByStep($steps);
        if ($templates->isEmpty()) {
            return;
        }

        $service = new WhatsappApiService('', '');

        foreach (array_values($steps) as $i => $step) {
            $num   = $i + 1;
            $tplId = isset($step['whatsapp_template']) && $step['whatsapp_template'] !== '' ? (int) $step['whatsapp_template'] : 0;
            $tpl   = $tplId ? $templates->get($tplId) : null;
            if (!$tpl) {
                continue;
            }

            $format = $service->headerMediaFormat(is_array($tpl->template_components) ? $tpl->template_components : []);
            if (!$format) {
                continue;
            }

            $url = trim((string) ($step['header_media_url'] ?? ''));

            if ($url === '') {
                $label   = strtolower($format);
                $article = $format === 'IMAGE' ? 'an' : 'a';
                throw ValidationException::withMessages([
                    'whatsapp_steps' => ["Step {$num}: this template starts with {$article} {$label} header — add {$article} {$label} to send with it."],
                ]);
            }

            if ($problem = $this->verifyHeaderMediaUrl($url, $format)) {
                throw ValidationException::withMessages([
                    'whatsapp_steps' => ["Step {$num}: {$problem}"],
                ]);
            }
        }
    }

    /** Content types Meta accepts for each media header format. */
    private const HEADER_MEDIA_MIMES = [
        'IMAGE'    => ['image/jpeg', 'image/png'],
        'VIDEO'    => ['video/mp4', 'video/3gpp'],
        'DOCUMENT' => [], // Meta accepts many document types; leave the type unchecked.
    ];

    /**
     * Preflight the header media URL the way Meta will.
     *
     * Meta downloads the link itself and decodes it as a real media file; a share
     * page, a redirect to HTML, or a host it cannot reach all come back as
     * "131053 Media upload error". MSG91 accepts the send regardless and returns
     * 200, so without this check a step reports "sent" for messages that were
     * never delivered. Returns an error message, or null when the URL looks sendable.
     */
    private function verifyHeaderMediaUrl(string $url, string $format): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return 'that media link could not be read. Paste the full URL of the file, starting with https://.';
        }

        // A LAN/loopback address resolves fine from this server but not from Meta's.
        if ($this->isPrivateHost($host)) {
            return "Meta downloads the media from the internet, and {$host} is only reachable on this network. "
                 . 'Host the file on your public site or a CDN and paste that link instead.';
        }

        if (!$this->hostResolves($host)) {
            return "no server was found at {$host}. Check the link — Meta has to download the file from a public address.";
        }

        $response = $this->probeMediaUrl($url);

        // The probe itself failed (timeout, TLS, an edge that blocks unknown
        // clients). Meta fetches from its own network and may well succeed, so
        // this is logged rather than treated as a rejection.
        if ($response === null) {
            Log::warning("Stage rule WhatsApp: could not preflight header media {$url} — allowing the send.");
            return null;
        }

        if (in_array($response->status(), [404, 410], true)) {
            return "the media link returned HTTP {$response->status()} — there is no file at that address.";
        }

        // 401/403/5xx are ambiguous: many CDNs refuse HEAD or unknown user-agents
        // while serving Meta normally. Only a readable response is judged below.
        if (!$response->successful()) {
            Log::warning("Stage rule WhatsApp: header media {$url} answered HTTP {$response->status()} — allowing the send.");
            return null;
        }

        // The decisive check: Meta needs the file itself, not a page that displays it.
        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $allowed     = self::HEADER_MEDIA_MIMES[$format] ?? [];

        // A ranged GET or an edge that omits the type tells us nothing either way.
        if ($allowed && $contentType !== '' && !in_array($contentType, $allowed, true)) {
            $expected = implode(' or ', $allowed);
            $got      = $contentType;

            $hint = str_starts_with($contentType, 'text/')
                ? ' That link opens a web page rather than the file — open the image itself and copy its direct link (it usually ends in .jpg or .png).'
                : '';

            return "that link serves {$got}, but Meta needs {$expected}.{$hint}";
        }

        return null;
    }

    /**
     * HEAD the media URL to read its content type. Some CDNs reject HEAD, so fall
     * back to a GET that asks for only the first byte. Null means unreachable.
     *
     * A browser user-agent is sent because plenty of CDNs (Wikimedia among them)
     * refuse default HTTP-library agents outright, which would otherwise look
     * like a broken link.
     */
    private function probeMediaUrl(string $url): ?\Illuminate\Http\Client\Response
    {
        $client = fn () => Http::timeout(8)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; SetuCRM-MediaCheck/1.0)'])
            ->withOptions(['allow_redirects' => true]);

        try {
            $response = $client()->head($url);

            if (in_array($response->status(), [403, 405, 501], true)) {
                $response = $client()->withHeaders(['Range' => 'bytes=0-0'])->get($url);
            }

            return $response;
        } catch (\Throwable $e) {
            Log::warning("Stage rule WhatsApp: header media preflight failed for {$url}: " . $e->getMessage());
            return null;
        }
    }

    /** False when the hostname does not resolve at all. */
    private function hostResolves(string $host): bool
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        return gethostbyname($host) !== $host;   // unchanged return means lookup failed
    }

    /**
     * True when the host is loopback, a private/reserved IP, or a .local name —
     * i.e. resolvable here but not from Meta's servers.
     */
    private function isPrivateHost(string $host): bool
    {
        $host = strtolower($host);

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
            return true;
        }

        // Resolve names too: a domain pointed at 192.168.x.x is just as unreachable.
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false; // could not resolve — let the fetch below decide
        }

        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
}
