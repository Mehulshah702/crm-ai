<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SmsProvider;
use App\Models\SmsTemplate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SmsTemplateController extends Controller
{
    private function adminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    private function authorizePermission(string $permission): void
    {
        if (!auth()->user()->can($permission)) {
            abort(403);
        }
    }

    public static function leadVariables(): array
    {
        return [
            ['key' => 'lead_title',    'label' => 'Lead Title'],
            ['key' => 'lead_value',    'label' => 'Lead Value'],
            ['key' => 'lead_status',   'label' => 'Lead Status'],
            ['key' => 'lead_priority', 'label' => 'Lead Priority'],
            ['key' => 'lead_source',   'label' => 'Lead Source'],
            ['key' => 'pipeline_name', 'label' => 'Pipeline'],
            ['key' => 'stage_name',    'label' => 'Stage'],
            ['key' => 'assigned_to',   'label' => 'Assigned User'],
            ['key' => 'created_at',    'label' => 'Created Date'],
        ];
    }

    public static function contactVariables(): array
    {
        return [
            ['key' => 'contact_name',    'label' => 'Contact Name'],
            ['key' => 'contact_phone',   'label' => 'Contact Phone'],
            ['key' => 'contact_email',   'label' => 'Contact Email'],
            ['key' => 'contact_address', 'label' => 'Address'],
            ['key' => 'contact_city',    'label' => 'City'],
            ['key' => 'contact_taluka',  'label' => 'Taluka'],
            ['key' => 'contact_district','label' => 'District'],
            ['key' => 'contact_state',   'label' => 'State'],
            ['key' => 'contact_country', 'label' => 'Country'],
            ['key' => 'contact_zip',     'label' => 'Zip Code'],
            ['key' => 'contact_pan',     'label' => 'PAN No'],
            ['key' => 'contact_source',  'label' => 'Contact Source'],
        ];
    }

    public function index()
    {
        $this->authorizePermission('sms.view');

        $templates = SmsTemplate::where('admin_id', $this->adminId())
            ->latest()
            ->get();
        $ai = null;
        $link = null;
        if (\App\SetuSms\SetuSms::enabled()) {
            $adminId = $this->adminId();
            $link = \App\SetuSms\Sync\Status::forCompany($adminId);
            $ai = [
                'settings'   => \App\SetuSms\SmsAiSettings::forAdmin($adminId),
                'library'    => \App\SetuSms\SmsAutoReply::library($adminId)->count(),
                'configured' => \App\Services\AiReplyResolver::isConfigured(),
                'recent'     => \App\SetuSms\SmsInboundEvent::where('admin_id', $adminId)->whereNotNull('ai_outcome')->latest('id')->limit(10)->get(),
            ];
            $ai['titles'] = \App\Models\Lead::whereIn('id', $ai['recent']->pluck('lead_id')->filter()->all())->pluck('title', 'id');
        }

        return view('admin.sms_template.index', compact('templates', 'ai', 'link'));
    }

    /** Save "AI replies by SMS" (the Messenger tab's AI draft and auto-reply). Same permission as editing a template. */
    public function saveAiSettings(Request $request)
    {
        $this->authorizePermission('sms.edit');
        $v = $request->validate([
            'auto_max_per_day'        => 'required|integer|min:0|max:10',
            'auto_delay_seconds'      => 'required|integer|min:10|max:900',
            'human_cooldown_minutes'  => 'required|integer|min:0|max:1440',
            'instructions'            => 'nullable|string|max:2000',
        ]);
        \App\SetuSms\SmsAiSettings::updateOrCreate(['admin_id' => $this->adminId()], $v + [
            'draft_enabled' => $request->boolean('draft_enabled'),
            'auto_reply'    => $request->boolean('auto_reply'),
        ]);

        return redirect()->route('admin.sms-template.index')->with('success', 'AI replies by SMS saved.');
    }

    public function create()
    {
        $this->authorizePermission('sms.create');

        return view('admin.sms_template.create', $this->formData());
    }

    public function store(Request $request)
    {
        $this->authorizePermission('sms.create');

        $data = $this->validateTemplate($request, false);
        $data['admin_id'] = $this->adminId();

        SmsTemplate::create($data);

        return redirect()->route('admin.sms-template.index')
            ->with('success', 'SMS Template created successfully.');
    }

    public function edit(SmsTemplate $template)
    {
        $this->authorizePermission('sms.edit');
        $this->authorizeTemplate($template);
        return view('admin.sms_template.create', $this->formData($template));
    }

    public function update(Request $request, SmsTemplate $template)
    {
        $this->authorizePermission('sms.edit');
        $this->authorizeTemplate($template);

        $template->update($this->validateTemplate($request, true));

        return redirect()->route('admin.sms-template.index')
            ->with('success', 'SMS Template updated successfully.');
    }

    public function destroy(SmsTemplate $template)
    {
        $this->authorizePermission('sms.delete');
        $this->authorizeTemplate($template);
        $template->delete();

        return redirect()->route('admin.sms-template.index')
            ->with('success', 'SMS Template deleted successfully.');
    }

    private function validateTemplate(Request $request, bool $isUpdate = false): array
    {
        return $request->validate([
            'name'        => 'required|string|max:255',
            'provider'    => 'required|string|max:255',
            // a template sent through Setu-SMS goes out from a SIM, so it has no gateway Template ID
            'template_id' => [$isUpdate && ! \App\SetuSms\SetuSms::isProvider($request->input('provider')) ? 'required' : 'nullable', 'string', 'max:255'],
            'message'     => 'required|string',
            'ai_hint'     => 'nullable|string|max:300',
        ], [
            'provider.required'    => 'Please select an SMS provider.',
            'template_id.required' => 'Template ID is required. Copy it from your SMS provider and paste it here.',
        ]);
    }

    private function formData(?SmsTemplate $template = null): array
    {
        return [
            'template'         => $template,
            'providers'        => array_merge(
                SmsProvider::where('admin_id', $this->adminId())
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name')
                    ->all(),
                // sent from the employees' own phones through Setu-SMS (only when the link is set up)
                \App\SetuSms\SetuSms::enabled() ? [\App\SetuSms\SetuSms::PROVIDER] : []
            ),
            'leadVariables'    => self::leadVariables(),
            'contactVariables' => self::contactVariables(),
        ];
    }

    private function authorizeTemplate(SmsTemplate $template): void
    {
        if ($template->admin_id !== $this->adminId()) {
            abort(403);
        }
    }

    public function providerIndex()
    {
        $this->authorizePermission('sms.view');

        $providers = SmsProvider::where('admin_id', $this->adminId())
            ->latest()
            ->get();
        return view('admin.sms_template.providers', compact('providers'));
    }

    public function providerCreate()
    {
        $this->authorizePermission('sms.create');

        return view('admin.sms_template.provider_create');
    }

    public function providerStore(Request $request)
    {
        $this->authorizePermission('sms.create');

        $adminId = $this->adminId();

        $data = $request->validate([
            'name'       => ['required', 'string', 'max:255', Rule::unique('sms_providers', 'name')->where('admin_id', $adminId)],
            'api_secret' => 'nullable|string|max:255',
            'sender_id'  => 'nullable|string|max:100',
            'is_active'  => 'nullable|boolean',
        ]);

        $data['admin_id']  = $adminId;
        $data['is_active'] = $request->boolean('is_active');

        SmsProvider::create($data);

        return redirect()->route('admin.sms-provider.index')
            ->with('success', 'SMS Provider added successfully.');
    }

    public function providerEdit(SmsProvider $provider)
    {
        $this->authorizePermission('sms.edit');
        $this->authorizeProvider($provider);
        return view('admin.sms_template.provider_edit', compact('provider'));
    }

    public function providerUpdate(Request $request, SmsProvider $provider)
    {
        $this->authorizePermission('sms.edit');
        $this->authorizeProvider($provider);
        $adminId = $this->adminId();

        $data = $request->validate([
            'name'       => ['required', 'string', 'max:255', Rule::unique('sms_providers', 'name')->where('admin_id', $adminId)->ignore($provider->id)],
            'api_secret' => 'nullable|string|max:255',
            'sender_id'  => 'nullable|string|max:100',
            'is_active'  => 'nullable|boolean',
        ]);

        $data['is_active'] = $request->boolean('is_active');

        $provider->update($data);

        return redirect()->route('admin.sms-provider.index')
            ->with('success', 'SMS Provider settings saved successfully.');
    }

    public function providerDestroy(SmsProvider $provider)
    {
        $this->authorizePermission('sms.delete');
        $this->authorizeProvider($provider);
        $provider->delete();

        return redirect()->route('admin.sms-provider.index')
            ->with('success', 'SMS Provider deleted successfully.');
    }

    private function authorizeProvider(SmsProvider $provider): void
    {
        if ($provider->admin_id !== $this->adminId()) {
            abort(403);
        }
    }
}
