<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\User;
use App\Models\WebsiteEventLog;
use App\Models\WebsiteIntegration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WebsiteIntegrationController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()->can('website_integration.view'), 403);

        $websites = WebsiteIntegration::visibleTo(auth()->user())
            ->with('pipeline')
            ->latest()
            ->get();

        return view('admin.website_integration.index', compact('websites'));
    }

    public function create()
    {
        abort_unless(auth()->user()->can('website_integration.create'), 403);

        return view('admin.website_integration.create', $this->formOptions());
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->can('website_integration.create'), 403);

        $data = $this->validated($request);

        $integration = DB::transaction(function () use ($data) {
            $integration = WebsiteIntegration::create($data + [
                'admin_id'       => $this->adminId(),
                'created_by'     => auth()->id(),
                'webhook_token'  => WebsiteIntegration::generateToken(),
                'webhook_secret' => WebsiteIntegration::generateSecret(),
            ]);

            // Creates a row per catalogue event, already pointed at the stage
            // of the chosen pipeline whose name matches — so the next screen
            // is a finished setup to review, not sixteen empty dropdowns.
            $integration->syncEventsWithCatalogue();

            return $integration;
        });

        return redirect()
            ->route('admin.website-integrations.show', $integration->id)
            ->with('success', 'Website added. Check the stage against each event, then send the code to your website developer.');
    }

    /** The working page: webhook details, event/stage mapping, and activity. */
    public function show(int $id)
    {
        abort_unless(auth()->user()->can('website_integration.view'), 403);

        $integration = $this->findOrFail($id);

        // Picks up any event added to the catalogue since this website was
        // created, so a new event needs no migration and no backfill.
        $integration->syncEventsWithCatalogue();

        $integration->load(['events.stage', 'pipeline']);

        $stages = $integration->pipeline_id
            ? PiplelineStages::where('pipeline_id', $integration->pipeline_id)->orderBy('position')->get()
            : collect();

        $logs = WebsiteEventLog::with('contact')
            ->where('website_integration_id', $integration->id)
            ->latest('id')
            ->limit(100)
            ->get();

        // Events are processed in the request that receives them, so anything
        // still unfinished after a couple of minutes is worth showing rather
        // than leaving the admin to wonder why a lead did not move.
        $health = [
            'pending' => WebsiteEventLog::where('website_integration_id', $integration->id)
                ->whereIn('status', ['queued', 'processing'])
                ->where('created_at', '<=', now()->subMinutes(2))
                ->count(),
            'failed' => WebsiteEventLog::where('website_integration_id', $integration->id)
                ->where('status', 'failed')
                ->count(),
        ];

        return view('admin.website_integration.show', compact('integration', 'stages', 'logs', 'health'));
    }

    public function edit(int $id)
    {
        abort_unless(auth()->user()->can('website_integration.edit'), 403);

        return view('admin.website_integration.edit', array_merge(
            $this->formOptions(),
            ['integration' => $this->findOrFail($id)]
        ));
    }

    public function update(Request $request, int $id)
    {
        abort_unless(auth()->user()->can('website_integration.edit'), 403);

        $integration = $this->findOrFail($id);
        $previousPipeline = $integration->pipeline_id;

        $integration->update($this->validated($request));

        // Stages belong to a pipeline, so a mapping to the old one is now
        // meaningless. Clear it and re-match by name against the new pipeline
        // rather than leaving rows pointing at another board's stages.
        if ($previousPipeline !== $integration->pipeline_id) {
            $integration->events()->delete();
            $integration->syncEventsWithCatalogue();

            return redirect()
                ->route('admin.website-integrations.show', $integration->id)
                ->with('success', 'Settings saved. The pipeline changed, so events were re-matched to its stages — check them below.');
        }

        return redirect()
            ->route('admin.website-integrations.show', $integration->id)
            ->with('success', 'Settings saved.');
    }

    public function destroy(int $id)
    {
        abort_unless(auth()->user()->can('website_integration.delete'), 403);

        $integration = $this->findOrFail($id);
        $name = $integration->name;
        $integration->delete();

        return redirect()
            ->route('admin.website-integrations.index')
            ->with('success', '"' . $name . '" removed. Its webhook URL now returns 404.');
    }

    /**
     * Save the whole event → stage table in one submit. The only thing an
     * admin ever configures about an event, so it is the only thing here.
     */
    public function saveMapping(Request $request, int $id)
    {
        abort_unless(auth()->user()->can('website_integration.edit'), 403);

        $integration = $this->findOrFail($id);

        // Only stages of this website's own pipeline are acceptable — the form
        // offers nothing else, so anything else was tampered with.
        $allowed = PiplelineStages::where('pipeline_id', $integration->pipeline_id)->pluck('id')->all();

        foreach ($integration->events as $event) {
            $stageId = $request->input('stages.' . $event->id);
            $event->update([
                'stage_id' => in_array((int) $stageId, $allowed, true) ? (int) $stageId : null,
            ]);
        }

        return back()->with('success', 'Events saved.');
    }

    public function clearLogs(int $id)
    {
        abort_unless(auth()->user()->can('website_integration.edit'), 403);

        $deleted = WebsiteEventLog::where('website_integration_id', $this->findOrFail($id)->id)->delete();

        return back()->with('success', $deleted . ' log entr' . ($deleted === 1 ? 'y' : 'ies') . ' cleared.');
    }

    // ----------------------------------------------------------------- helpers

    private function adminId(): int
    {
        $user = auth()->user();

        return $user->admin_id ?? $user->id;
    }

    private function findOrFail(int $id): WebsiteIntegration
    {
        $integration = WebsiteIntegration::findOrFail($id);

        if ($integration->admin_id !== $this->adminId()) {
            abort(403);
        }

        return $integration;
    }

    private function validated(Request $request): array
    {
        $adminId = $this->adminId();

        $data = $request->validate([
            'name'                => ['required', 'string', 'max:120'],
            'pipeline_id'         => ['required', 'integer', 'exists:pipelines,id'],
            'source_id'           => ['nullable', 'integer', 'exists:sources,id'],
            'default_assignee_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        // Never trust an id from the form to belong to this tenant.
        if (!Pipeline::where('id', $data['pipeline_id'])->where('admin_id', $adminId)->exists()) {
            abort(403);
        }
        if (!empty($data['source_id']) && !Source::where('id', $data['source_id'])->where('admin_id', $adminId)->exists()) {
            $data['source_id'] = null;
        }
        if (!empty($data['default_assignee_id'])) {
            $owned = User::where('id', $data['default_assignee_id'])
                ->where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))
                ->exists();

            if (!$owned) {
                $data['default_assignee_id'] = null;
            }
        }

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    private function formOptions(): array
    {
        $adminId = $this->adminId();

        return [
            'pipelines' => Pipeline::where('admin_id', $adminId)->orderBy('name')->get(),
            'sources'   => Source::where('admin_id', $adminId)->orderBy('name')->get(),
            'users'     => User::where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))
                ->orderBy('name')->get(),
        ];
    }
}
