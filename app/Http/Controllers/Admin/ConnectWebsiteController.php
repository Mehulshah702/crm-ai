<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConnectWebsiteRequest;
use App\Models\ConnectWebsite;
use App\Models\EmailMarketingTemplate;
use App\Models\FormulaRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ConnectWebsiteController extends Controller
{
    private function getAdminId(): int
    {
        $user = auth()->user();
        return $user->admin_id ?? $user->id;
    }

    public function index()
    {
        if (!auth()->user()->can('email_marketing.view')) {
            abort(403);
        }
        $adminId = $this->getAdminId();
        $websites = ConnectWebsite::with(['creator', 'templates'])
            ->where('admin_id', $adminId)
            ->latest()
            ->get();

        return view('admin.connect_website.index', compact('websites'));
    }

    public function create()
    {
        if (!auth()->user()->can('email_marketing.create')) {
            abort(403);
        }
        return view('admin.connect_website.create');
    }

    public function store(ConnectWebsiteRequest $request)
    {
        if (!auth()->user()->can('email_marketing.create')) {
            abort(403);
        }

        $templates = $this->fetchTemplatesOrFail($request->url);

        $adminId = $this->getAdminId();

        DB::transaction(function () use ($request, $adminId, $templates) {
            $website = ConnectWebsite::create([
                'url'        => $request->url,
                'created_by' => auth()->id(),
                'admin_id'   => $adminId,
            ]);

            if (!empty($templates)) {
                $now  = now();
                $rows = [];
                foreach ($templates as $tpl) {
                    $rows[] = [
                        'connect_website_id' => $website->id,
                        'admin_id'           => $adminId,
                        'external_id'        => $tpl['external_id'],
                        'name'               => $tpl['name'],
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ];
                }
                EmailMarketingTemplate::insert($rows);
            }
        });

        return redirect()->route('admin.connect-websites.index')
            ->with('success', 'Email Marketing URL added and ' . count($templates) . ' template(s) imported.');
    }

    public function edit(ConnectWebsite $connect_website)
    {
        if (!auth()->user()->can('email_marketing.edit')) {
            abort(403);
        }
        if ($connect_website->admin_id !== $this->getAdminId()) {
            abort(403);
        }

        return view('admin.connect_website.edit', ['website' => $connect_website]);
    }

    public function update(ConnectWebsiteRequest $request, ConnectWebsite $connect_website)
    {
        if (!auth()->user()->can('email_marketing.edit')) {
            abort(403);
        }
        if ($connect_website->admin_id !== $this->getAdminId()) {
            abort(403);
        }

        $templates = $this->fetchTemplatesOrFail($request->url);

        DB::transaction(function () use ($request, $connect_website, $templates) {
            $connect_website->update([
                'url' => $request->url,
            ]);

            EmailMarketingTemplate::where('connect_website_id', $connect_website->id)->delete();

            if (!empty($templates)) {
                $now  = now();
                $rows = [];
                foreach ($templates as $tpl) {
                    $rows[] = [
                        'connect_website_id' => $connect_website->id,
                        'admin_id'           => $connect_website->admin_id,
                        'external_id'        => $tpl['external_id'],
                        'name'               => $tpl['name'],
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ];
                }
                EmailMarketingTemplate::insert($rows);
            }
        });

        return redirect()->route('admin.connect-websites.index')
            ->with('success', 'Email Marketing URL updated and ' . count($templates) . ' template(s) imported.');
    }

    public function destroy(ConnectWebsite $connect_website)
    {
        if (!auth()->user()->can('email_marketing.delete')) {
            abort(403);
        }
        if ($connect_website->admin_id !== $this->getAdminId()) {
            abort(403);
        }

        DB::transaction(function () use ($connect_website) {
            $templateIds = EmailMarketingTemplate::where('connect_website_id', $connect_website->id)->pluck('id');

            if ($templateIds->isNotEmpty()) {
                // Delete all formula rules referencing these templates
                FormulaRule::whereIn('action_true_email_marketing_template_id', $templateIds)->delete();

                // Delete the templates
                EmailMarketingTemplate::where('connect_website_id', $connect_website->id)->delete();
            }

            // Soft-delete the website URL itself
            $connect_website->delete();
        });

        return redirect()->route('admin.connect-websites.index')
            ->with('success', 'Email Marketing URL removed successfully. All associated templates and formula rules have been deleted.');
    }

    /**
     * Call the URL, validate the JSON response, and return parsed templates.
     * Throws ValidationException (attached to `url` field) on any failure so
     * the form re-displays with the error and nothing is saved.
     *
     * @return array<int, array{external_id: ?int, name: string}>
     */
    private function fetchTemplatesOrFail(string $url): array
    {
        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->get($url);
        } catch (\Throwable $e) {
            Log::error('ConnectWebsite template fetch failed', [
                'url'   => $url,
                'error' => $e->getMessage(),
            ]);
            $this->failWithUrlError('Could not reach the URL: ' . $e->getMessage());
        }

        if (!$response->successful()) {
            $this->failWithUrlError('Remote URL responded with HTTP ' . $response->status() . '.');
        }

        $payload = $response->json();

        if (!is_array($payload)) {
            $this->failWithUrlError('Remote URL did not return valid JSON.');
        }

        if (empty($payload['success'])) {
            $this->failWithUrlError('Remote response indicates failure ("success" is false or missing).');
        }

        if (!isset($payload['data']) || !is_array($payload['data'])) {
            $this->failWithUrlError('Remote response is missing the "data" array.');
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

        if (empty($templates)) {
            $this->failWithUrlError('Remote response did not contain any templates with a name.');
        }

        return $templates;
    }

    /**
     * Re-display the form with the given message attached to the `url` field.
     */
    private function failWithUrlError(string $message): void
    {
        throw ValidationException::withMessages([
            'url' => $message,
        ]);
    }
}
