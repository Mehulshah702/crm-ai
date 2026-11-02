<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ExportsListCsv;
use App\Events\ContactDatasourceStageChanged;
use App\Models\Source;
use App\Models\Pipeline;
use App\Models\DataSourcePipeline;
use App\Models\Contact;
use App\Models\ContactImportBatch;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\DataSourceStage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DataSourceController extends Controller
{
    use ExportsListCsv;

    /**
     * Export the filtered data-source contact list to CSV. The client posts the
     * ids of the currently-filtered rows, so the file matches what is on screen.
     */
    public function export(Request $request)
    {
        if (!auth()->user()->can('datasource.view')) {
            abort(403);
        }
        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;

        $ids = $this->parseExportIds($request->input('ids'));

        $contacts = Contact::with(['emails', 'phones', 'source', 'contactType', 'transport', 'brandings', 'creator'])
            ->where('admin_id', $adminId)
            ->whereIn('id', $ids)
            ->get();

        return $this->streamContactsCsv($this->orderByIds($contacts, $ids), 'datasource_contacts');
    }

    public function index(Request $request)
    {
        if (!auth()->user()->can('datasource.view')) {
            abort(403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;
        
        // Each company is allowed exactly 1 datasource pipeline
        $dsPipelines = DataSourcePipeline::where('admin_id', $adminId)->get();

        $activeDsPipelineId = $request->get('ds_pipeline_id') ?? ($dsPipelines->first()->id ?? null);
        $activeDsPipeline = $dsPipelines->where('id', $activeDsPipelineId)->first();
        
        if (!$activeDsPipeline) {
             return redirect()->route('admin.sources.index');
        }

        $dsStages = $activeDsPipeline->stages;
        $dsStageIds = $dsStages->pluck('id')->toArray();
        
        // Fetch contacts that are NOT leads yet and belong to the active pipeline's stages
        $unconvertedContacts = Contact::where('admin_id', $adminId)
            ->whereIn('datasource_stage_id', $dsStageIds)
            ->whereDoesntHave('leads')
            ->with('source', 'brandings')
            ->latest()
            ->get()
            ->groupBy('datasource_stage_id');

        $sources = Source::where('admin_id', $adminId)->latest()->get();
        $pipelines = Pipeline::where('admin_id', $adminId)->latest()->get();

        // Reference lists for the list-view "Refine Audience" filters.
        $contactTypes = \App\Models\ContactType::where('admin_id', $adminId)->orderBy('name')->get();
        $transports   = \App\Models\Transport::where('admin_id', $adminId)->orderBy('name')->get();
        $brandings    = \App\Models\Branding::where('admin_id', $adminId)->orderBy('name')->get();

        // The Import dialog (shared with the Contacts page): tag suggestions, and
        // the last import into this pipeline's stages for its revert button.
        $tags       = \App\Models\Tag::where('admin_id', $adminId)->orderBy('name')->get();
        $lastImport = ContactImportBatch::lastRevertable($adminId, $dsStageIds);

        return view('admin.sources.index', compact(
            'sources',
            'pipelines',
            'dsPipelines',
            'activeDsPipeline',
            'dsStages',
            'unconvertedContacts',
            'contactTypes',
            'transports',
            'brandings',
            'tags',
            'lastImport'
        ));
    }

    public function moveContact(Request $request, Contact $contact)
    {
        if (!auth()->user()->can('datasource.contact.move')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;
        if ($contact->admin_id !== $adminId) abort(403);

        $contact->update([
            'datasource_stage_id' => $request->stage_id
        ]);

        event(new ContactDatasourceStageChanged($contact->fresh()));

        return response()->json(['success' => true]);
    }

    public function convertToLead(Request $request, Contact $contact)
    {
        if (!auth()->user()->can('datasource.contact.convert')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;
        if ($contact->admin_id !== $adminId) abort(403);

        $request->validate([
            'title' => 'required|string|max:255',
            'pipeline_id' => 'required|exists:pipelines,id',
            'stage_id' => 'required|exists:pipleline_stages,id',
        ]);

        $pipeline = Pipeline::find($request->pipeline_id);
        $responsibleId = $pipeline->responsibleUsers()->first()?->id ?? $pipeline->admin_id;

        $lead = Lead::create([
            'contact_id' => $contact->id,
            'source_id' => $contact->source_id,
            'title' => $request->title,
            'assigned_to' => $responsibleId,
            'pipeline_id' => $request->pipeline_id,
            'stage_id' => $request->stage_id,
            'status' => 'open',
            'admin_id' => $adminId,
        ]);

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => auth()->id(),
            'action' => 'created',
            'description' => 'Lead converted from Data Source',
        ]);

        event(new \App\Events\LeadStageChanged($lead));

        return response()->json(['success' => true]);
    }

    public function bulkConvertToLead(Request $request)
    {
        if (!auth()->user()->can('datasource.contact.convert')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;

        $this->normalizeContactIds($request);

        $request->validate([
            'contact_ids' => 'required|array',
            'contact_ids.*' => 'integer',
            'pipeline_id' => 'required|exists:pipelines,id',
            'stage_id' => 'required|exists:pipleline_stages,id',
        ]);

        try {
            DB::beginTransaction();

            $pipeline = Pipeline::find($request->pipeline_id);
            $responsibleId = $pipeline->responsibleUsers()->first()?->id ?? $pipeline->admin_id;

            $contacts = Contact::whereIn('id', $request->contact_ids)
                ->where('admin_id', $adminId)
                ->get();

            foreach ($contacts as $contact) {
                // Check if already a lead to avoid duplicates
                if ($contact->leads()->exists()) continue;

                $lead = Lead::create([
                    'contact_id' => $contact->id,
                    'source_id' => $contact->source_id,
                    'title' => 'Lead: ' . $contact->name,
                    'assigned_to' => $responsibleId,
                    'pipeline_id' => $request->pipeline_id,
                    'stage_id' => $request->stage_id,
                    'status' => 'open',
                    'admin_id' => $adminId,
                ]);

                LeadHistory::create([
                    'lead_id' => $lead->id,
                    'user_id' => auth()->id(),
                    'action' => 'created',
                    'description' => 'Lead converted from Data Source (bulk)',
                ]);

                event(new \App\Events\LeadStageChanged($lead));
            }

            DB::commit();
            return response()->json(['success' => true, 'message' => 'Contacts converted successfully']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function bulkDelete(Request $request)
    {
        // Assuming there's a permission for deleting datasource contacts
        if (!auth()->user()->can('datasource.contact.delete')) {
            // Check if user has general contact delete permission as fallback
            if (!auth()->user()->can('contact.delete')) {
                return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
            }
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;

        $this->normalizeContactIds($request);

        $request->validate([
            'contact_ids' => 'required|array',
            'contact_ids.*' => 'integer',
        ]);

        try {
            DB::beginTransaction();

            $deletedCount = Contact::whereIn('id', $request->contact_ids)
                ->where('admin_id', $adminId)
                ->delete();

            DB::commit();
            return response()->json(['success' => true, 'message' => $deletedCount . ' contacts deleted successfully']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Accept `contact_ids` either as an array or as a comma-joined string.
     *
     * The list view's "select all" spans every filtered row, so the front-end
     * sends the ids joined into a single field — an array of a few thousand
     * inputs would be silently truncated by PHP's max_input_vars (default 1000).
     * Ids are only validated as integers here; the queries that consume them are
     * scoped by admin_id, so unknown ids are simply no-ops rather than a
     * per-id `exists` lookup for every row in the selection.
     */
    private function normalizeContactIds(Request $request): void
    {
        $ids = $request->input('contact_ids');

        if (is_string($ids)) {
            $ids = array_filter(explode(',', $ids), fn($id) => trim($id) !== '');
        }

        if (is_array($ids)) {
            $request->merge([
                'contact_ids' => array_values(array_unique(array_map('intval', $ids))),
            ]);
        }
    }

    public function getPipeline(DataSourcePipeline $pipeline)
    {
        if (!auth()->user()->can('datasource.pipeline.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;
        if ($pipeline->admin_id !== $adminId) abort(403);

        return response()->json([
            'success' => true,
            'pipeline' => $pipeline->load('stages')
        ]);
    }

    public function updatePipeline(Request $request, DataSourcePipeline $pipeline)
    {
        if (!auth()->user()->can('datasource.pipeline.edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;
        if ($pipeline->admin_id !== $adminId) abort(403);

        $request->validate([
            'name' => 'required|string|max:255',
            'stages' => 'required|array',
            'stages.*.name' => 'required|string|max:255',
        ]);

        try {
            DB::beginTransaction();

            $pipeline->update(['name' => $request->name]);

            $existingStageIds = $pipeline->stages->pluck('id')->toArray();
            $newStageIds = collect($request->stages)->pluck('id')->filter()->toArray();

            // Delete stages not in request
            $stagesToDelete = array_diff($existingStageIds, $newStageIds);
            if (!empty($stagesToDelete)) {
                DataSourceStage::whereIn('id', $stagesToDelete)->delete();
            }

            foreach ($request->stages as $index => $stageData) {
                if (!empty($stageData['id'])) {
                    DataSourceStage::where('id', $stageData['id'])->update([
                        'name' => $stageData['name'],
                        'position' => $index
                    ]);
                } else {
                    DataSourceStage::create([
                        'datasource_pipeline_id' => $pipeline->id,
                        'name' => $stageData['name'],
                        'position' => $index
                    ]);
                }
            }

            DB::commit();
            return response()->json(['success' => true, 'message' => 'Pipeline updated successfully']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    public function updateConnection(Request $request, DataSourceStage $stage)
    {
        if (!auth()->user()->can('datasource.stage.edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;
        
        // Ensure stage belongs to active pipeline which belongs to admin
        if ($stage->pipeline->admin_id !== $adminId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'connection_type' => 'required|in:google_sheet,webhook,api',
            'source_id' => 'nullable|exists:sources,id',
            'google_spreadsheet_id' => 'required_if:connection_type,google_sheet',
            'google_sheet_name' => 'required_if:connection_type,google_sheet',
            'google_service_account_json' => 'required_if:connection_type,google_sheet',
            'webhook_url' => 'required_if:connection_type,webhook',
            'webhook_secret' => 'required_if:connection_type,webhook',
        ]);

        $data = $request->only([
            'connection_type',
            'source_id',
            'google_spreadsheet_id',
            'google_sheet_name',
            'google_service_account_json',
            'webhook_url',
            'webhook_secret',
        ]);

        if ($request->connection_type === 'webhook') {
            $data['meta_detail_key'] = $request->has('meta_detail_enabled') ? $request->input('meta_detail_key', 'meta_detail') : null;
        } else {
            $data['meta_detail_key'] = null;
        }

        if ($request->connection_type === 'google_sheet' && $request->has('column_mapping')) {
            $mapping = $request->input('column_mapping');
            if (is_array($mapping)) {
                $cleanMapping = [];
                foreach ($mapping as $field => $colName) {
                    if (!empty($colName)) {
                        $cleanMapping[$field] = $colName;
                    }
                }
                $data['google_column_mapping'] = $cleanMapping;
            }
        }

        if ($request->connection_type === 'webhook' && $request->has('column_mapping')) {
            $mapping = $request->input('column_mapping');
            if (is_array($mapping)) {
                $cleanMapping = [];
                foreach ($mapping as $field => $payloadKey) {
                    if (!empty($payloadKey)) {
                        $cleanMapping[$field] = $payloadKey;
                    }
                }
                $data['webhook_column_mapping'] = $cleanMapping;
            }
        }

        $stage->update($data);

        return response()->json(['success' => true, 'message' => 'Connection settings saved successfully']);
    }

    public function getConnection(DataSourceStage $stage)
    {
        if (!auth()->user()->can('datasource.stage.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;
        if ($stage->pipeline->admin_id !== $adminId) abort(403);

        return response()->json([
            'success' => true,
            'connection' => $stage->only([
                'connection_type',
                'source_id',
                'google_spreadsheet_id',
                'google_sheet_name',
                'google_service_account_json',
                'google_column_mapping',
                'webhook_url',
                'webhook_secret',
                'webhook_column_mapping',
                'meta_detail_key',
            ])
        ]);
    }

    public function showContact(Contact $contact)
    {
        if (!auth()->user()->can('datasource.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = auth()->user()->hasRole('Admin') ? auth()->id() : auth()->user()->admin_id;
        if ($contact->admin_id !== $adminId) abort(403);

        return response()->json([
            'success' => true,
            'contact' => $contact->load(['phones', 'emails', 'source', 'datasourceStage', 'transport', 'brandings'])
        ]);
    }
}
