<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WhatsappApiTemplate;
use App\Models\WhatsAppAccount;
use App\Services\WhatsappApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WhatsappApiTemplateController extends Controller
{
    private function adminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    private function getWhatsappService(): ?WhatsappApiService
    {
        $whatsappAccount = WhatsAppAccount::where('admin_id', $this->adminId())
            ->where('is_active', true)
            ->first();

        if (!$whatsappAccount) {
            return null;
        }

        return new WhatsappApiService($whatsappAccount->auth_key, $whatsappAccount->integrated_number);
    }

    public function index()
    {
        $templates = WhatsappApiTemplate::where('admin_id', $this->adminId())->orderBy('name')->get();
        return view('admin.whatsapp_api_template.index', compact('templates'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|max:255',
            'template_name' => 'required|string|max:255',
        ]);

        $template = WhatsappApiTemplate::create([
            'admin_id'      => $this->adminId(),
            'name'          => $request->name,
            'template_name' => $request->template_name,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'template' => $template]);
        }

        return redirect()->route('admin.whatsapp-api-templates.index')->with('success', 'Template added.');
    }

    private const ACTIVE_STATUSES = ['approved', 'enabled', 'active', '1', 'true'];

    private function isActiveTemplate(array $tpl): bool
    {
        $status = strtolower((string) ($tpl['status'] ?? ''));
        if ($status === '') return true;
        return in_array($status, self::ACTIVE_STATUSES, true);
    }

    private function syncFromApi(): int
    {
        $whatsapp = $this->getWhatsappService();
        if (!$whatsapp) {
            Log::warning("WhatsappApiTemplateController: No active WhatsApp account for admin {$this->adminId()}");
            return 0;
        }

        $rows    = $whatsapp->fetchTemplates();
        $adminId = $this->adminId();
        $count   = 0;

        if (!is_array($rows)) return 0;

        if (!empty($rows[0])) {
            Log::debug('WhatsappApiTemplate sync row sample: ' . json_encode($rows[0]));
        }

        $seenNames = []; // every template name MSG91 returned — used to prune deletions

        foreach ($rows as $tpl) {
            $templateName = $tpl['name'] ?? $tpl['template_name'] ?? null;
            if (!$templateName) continue;

            // Template still exists in MSG91 — remember it so it survives the prune
            // below, even if it's currently disabled/unapproved (and skipped for upsert).
            $seenNames[$templateName] = true;

            // MSG91 nests language-specific data inside languages[]
            // Components (code), status, and namespace all live there
            $language  = $tpl['languages'][0] ?? null;

            // Skip disabled or unapproved
            if ($language) {
                $langStatus = strtolower($language['status'] ?? '');
                if ($langStatus && !in_array($langStatus, self::ACTIVE_STATUSES, true)) continue;
                if (!empty($language['is_disabled'])) continue;
            } elseif (!$this->isActiveTemplate($tpl)) {
                continue;
            }

            $namespace  = $tpl['namespace'] ?? $tpl['waba_namespace'] ?? $tpl['fb_namespace'] ?? null;
            // Components live inside languages[0]['code']
            $components = $language['code'] ?? $tpl['components'] ?? null;

            WhatsappApiTemplate::updateOrCreate(
                ['admin_id' => $adminId, 'template_name' => $templateName],
                ['name' => $templateName, 'namespace' => $namespace, 'template_components' => $components]
            );
            $count++;
        }

        // Prune local templates that no longer exist in MSG91 so ones deleted upstream
        // stop appearing in the dropdown. Guarded on a non-empty $seenNames so a malformed
        // or empty API response can never wipe every template at once. Rule steps that
        // referenced a pruned template get whatsapp_template_id nulled via the FK.
        if (!empty($seenNames)) {
            WhatsappApiTemplate::where('admin_id', $adminId)
                ->whereNotIn('template_name', array_keys($seenNames))
                ->delete();
        }

        return $count;
    }

    /**
     * Called by the modal dropdown on click — syncs from MSG91, returns templates with parsed variables.
     */
    public function fetchForDropdown()
    {
        $this->syncFromApi();

        $templates = WhatsappApiTemplate::where('admin_id', $this->adminId())
            ->orderBy('name')
            ->get(['id', 'name', 'template_name', 'template_components']);

        $whatsapp = $this->getWhatsappService();

        // Component parsing needs no MSG91 credentials, so a bare instance covers
        // the header-format lookup even when this admin has no active account.
        $parser = $whatsapp ?: new WhatsappApiService('', '');

        $result = $templates->map(function ($t) use ($parser) {
            $components = is_array($t->template_components) ? $t->template_components : [];

            return [
                'id'            => $t->id,
                'name'          => $t->name,
                'template_name' => $t->template_name,
                'variables'     => $components ? $parser->parseTemplateVariables($components) : [],
                // IMAGE/VIDEO/DOCUMENT when the template opens with a media header —
                // the step then demands a media URL before it can be saved.
                'header_format' => $components ? $parser->headerMediaFormat($components) : null,
            ];
        });

        return response()->json(['success' => true, 'templates' => $result]);
    }

    public function syncFromMsg91()
    {
        $imported = $this->syncFromApi();

        if ($imported === 0) {
            return response()->json([
                'success' => false,
                'message' => 'No active templates found in MSG91. Check Laravel logs for the raw response.',
            ], 422);
        }

        return response()->json([
            'success'  => true,
            'message'  => "Synced {$imported} template(s) from MSG91.",
            'imported' => $imported,
        ]);
    }

    public function destroy(WhatsappApiTemplate $whatsappApiTemplate)
    {
        abort_if($whatsappApiTemplate->admin_id !== $this->adminId(), 403);
        $whatsappApiTemplate->delete();

        if (request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('admin.whatsapp-api-templates.index')->with('success', 'Template deleted.');
    }
}
