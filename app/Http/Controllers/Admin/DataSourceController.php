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

    /** Cards drawn per board column on first load and per "Load more". */
    private const BOARD_PAGE_SIZE = 20;

    /** Largest page the list view may ask for. */
    private const LIST_MAX_PAGE = 200;

    /**
     * Export Data Source contacts to CSV. With `ids` it exports exactly those
     * (legacy callers); otherwise it rebuilds the result set from the search +
     * "Refine Audience" filters, so the list view's export matches what it
     * shows without the browser having to hold every row.
     */
    public function export(Request $request)
    {
        if (!auth()->user()->can('datasource.view')) {
            abort(403);
        }
        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee

        $with = ['emails', 'phones', 'source', 'contactType', 'transport', 'brandings', 'creator'];

        if ($request->filled('ids')) {
            $ids = $this->parseExportIds($request->input('ids'));

            $contacts = Contact::with($with)
                ->where('admin_id', $adminId)
                ->whereIn('id', $ids)
                ->get();

            return $this->streamContactsCsv($this->orderByIds($contacts, $ids), 'datasource_contacts');
        }

        $dsPipeline = $this->resolvePipeline($request, $adminId);
        abort_unless($dsPipeline, 404);

        $query = $this->contactQuery($adminId, $dsPipeline->stages()->pluck('id')->all());
        if ($request->input('scope') !== 'board') {
            $this->applyListFilters($query, $request);
        }

        $contacts = $query->with($with)->latest()->get();

        return $this->streamContactsCsv($contacts, 'datasource_contacts');
    }

    public function index(Request $request)
    {
        if (!auth()->user()->can('datasource.view')) {
            abort(403);
        }

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        
        // Each company is allowed exactly 1 datasource pipeline
        $dsPipelines = DataSourcePipeline::where('admin_id', $adminId)->get();

        $activeDsPipelineId = $request->get('ds_pipeline_id') ?? ($dsPipelines->first()->id ?? null);
        $activeDsPipeline = $dsPipelines->where('id', $activeDsPipelineId)->first();
        
        if (!$activeDsPipeline) {
             return redirect()->route('admin.sources.index');
        }

        $activeDsPipeline->load('stages.targetPipeline', 'stages.targetStage');
        $dsStages = $activeDsPipeline->stages;
        $dsStageIds = $dsStages->pluck('id')->toArray();

        // Columns are newest arrival first: a repeat webhook / sheet row for a
        // waiting contact bumps datasource_received_at (DataSourceIntake).
        // The board shows only the first page of each column; the rest loads
        // on demand (boardColumn). Column totals come from one grouped COUNT.
        // The list view is not rendered here at all — it pages server-side
        // (listContacts) the first time it is opened.
        $stageCounts = $this->contactQuery($adminId, $dsStageIds)
            ->selectRaw('datasource_stage_id, COUNT(*) AS aggregate')
            ->groupBy('datasource_stage_id')
            ->pluck('aggregate', 'datasource_stage_id')
            ->map(fn ($n) => (int) $n)
            ->all();

        $stageContacts = [];
        foreach ($dsStageIds as $stageId) {
            $stageContacts[$stageId] = empty($stageCounts[$stageId])
                ? collect()
                : $this->contactQuery($adminId, [$stageId])
                    ->with('source', 'phones')
                    ->orderByDesc('contacts.datasource_received_at')->orderByDesc('contacts.id')
                    ->limit(self::BOARD_PAGE_SIZE)
                    ->get();
        }
        $boardPageSize = self::BOARD_PAGE_SIZE;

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

        // The full lead panel opens Data Source contacts as leads (DataSourceLeads).
        $panel = $this->leadPanelData($activeDsPipeline, $adminId);

        return view('admin.sources.index', $panel + compact(
            'sources',
            'pipelines',
            'dsPipelines',
            'activeDsPipeline',
            'dsStages',
            'stageCounts',
            'stageContacts',
            'boardPageSize',
            'contactTypes',
            'transports',
            'brandings',
            'tags',
            'lastImport'
        ));
    }

    /**
     * GET /datasource/board?ds_pipeline_id=&stage_id=&page= — one more page of
     * cards for a board column ("Load more").
     */
    public function boardColumn(Request $request)
    {
        if (!auth()->user()->can('datasource.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee

        $dsPipeline = $this->resolvePipeline($request, $adminId);
        $stageId    = (int) $request->input('stage_id');
        if (!$dsPipeline || !$dsPipeline->stages()->whereKey($stageId)->exists()) {
            return response()->json(['success' => false, 'message' => 'Stage not found'], 404);
        }

        $page  = max(1, (int) $request->input('page', 1));
        $query = $this->contactQuery($adminId, [$stageId]);
        $total = (clone $query)->count();

        $contacts = $query->with('source', 'phones')
            ->orderByDesc('contacts.datasource_received_at')->orderByDesc('contacts.id')
            ->skip(($page - 1) * self::BOARD_PAGE_SIZE)
            ->take(self::BOARD_PAGE_SIZE)
            ->get();

        $html = '';
        foreach ($contacts as $contact) {
            $html .= view('admin.sources.partials.contact_card', compact('contact'))->render();
        }

        return response()->json([
            'success'  => true,
            'html'     => $html,
            'total'    => $total,
            'has_more' => $total > $page * self::BOARD_PAGE_SIZE,
        ]);
    }

    /**
     * GET /datasource/list — server-side backing for the list view's DataTable:
     * one page of rows plus the totals its pager needs.
     */
    public function listContacts(Request $request)
    {
        if (!auth()->user()->can('datasource.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee

        $dsPipeline = $this->resolvePipeline($request, $adminId);
        abort_unless($dsPipeline, 404);

        $stageIds     = $dsPipeline->stages()->pluck('id')->all();
        $recordsTotal = $this->contactQuery($adminId, $stageIds)->count();

        $query = $this->contactQuery($adminId, $stageIds);
        $this->applyListFilters($query, $request);
        $recordsFiltered = (clone $query)->count();

        $this->applyListOrder($query, $request);

        $start  = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 20);
        $length = $length < 1 ? 20 : min($length, self::LIST_MAX_PAGE);

        $contacts = $query->with('source', 'datasourceStage')
            ->skip($start)
            ->take($length)
            ->get();

        $data = [];
        foreach ($contacts->values() as $i => $contact) {
            $data[] = [
                'DT_RowId'    => 'src-row-' . $contact->id,
                'DT_RowClass' => 'src-row',
                'DT_RowAttr'  => ['data-id' => $contact->id],
                'check'   => '<input type="checkbox" class="src-checkbox src-row-check" value="' . $contact->id . '">',
                'index'   => $start + $i + 1,
                'name'    => '<span class="src-name-cell">' . e($contact->name) . '</span>',
                'source'  => $contact->source
                    ? '<span class="badge bg-light text-dark border">' . e($contact->source->name) . '</span>'
                    : '-',
                'stage'   => e($contact->datasourceStage->name ?? '-'),
                'created' => '<span class="src-date-cell">' . ($contact->created_at ? $contact->created_at->format('d M Y, h:i A') : '-') . '</span>',
                'actions' => view('admin.sources.partials.list_actions', compact('contact'))->render(),
            ];
        }

        return response()->json([
            'draw'            => (int) $request->input('draw', 1),
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $data,
        ]);
    }

    /**
     * Unconverted contacts (not a lead yet) of the given Data Source stages.
     * Shared by the board, the list and the export so they always agree.
     */
    private function contactQuery(int $adminId, array $stageIds)
    {
        return Contact::where('contacts.admin_id', $adminId)
            ->whereIn('contacts.datasource_stage_id', $stageIds ?: [0])
            ->whereDoesntHave('leads');
    }

    /** The Data Source pipeline named by ds_pipeline_id (or the company's first one). */
    private function resolvePipeline(Request $request, int $adminId): ?DataSourcePipeline
    {
        $query = DataSourcePipeline::where('admin_id', $adminId);
        if ($request->filled('ds_pipeline_id')) {
            $query->whereKey((int) $request->input('ds_pipeline_id'));
        }

        return $query->orderBy('id')->first();
    }

    /**
     * The list view's search box (`q`) and "Refine Audience" filters. Country /
     * State / City are exact (case-insensitive) matches; Taluka, District, Zip
     * and Destination match by substring — same rules the old in-browser
     * filter used.
     */
    private function applyListFilters($query, Request $request): void
    {
        $like = fn (string $v) => '%' . addcslashes($v, '%_\\') . '%';

        $q = trim((string) $request->input('q', ''));
        if ($q !== '') {
            $query->where(function ($w) use ($q, $like) {
                $w->where('contacts.name', 'like', $like($q))
                    ->orWhereHas('phones', fn ($p) => $p->where('phone', 'like', $like($q)))
                    ->orWhereHas('source', fn ($s) => $s->where('name', 'like', $like($q)));
            });
        }

        $exactId = ['source' => 'source_id', 'contacttype' => 'contact_type_id', 'transport' => 'transport_id'];
        foreach ($exactId as $key => $column) {
            if ($request->filled($key)) {
                $query->where('contacts.' . $column, (int) $request->input($key));
            }
        }

        foreach (['country' => 'country', 'state' => 'state', 'city' => 'city'] as $key => $column) {
            $v = trim((string) $request->input($key, ''));
            if ($v !== '') {
                $query->whereRaw('LOWER(TRIM(contacts.' . $column . ')) = ?', [mb_strtolower($v)]);
            }
        }

        foreach (['taluka' => 'taluka', 'district' => 'district', 'zip' => 'zip_code', 'destination' => 'destination'] as $key => $column) {
            $v = trim((string) $request->input($key, ''));
            if ($v !== '') {
                $query->where('contacts.' . $column, 'like', $like($v));
            }
        }

        if ($request->filled('branding')) {
            $brandingId = (int) $request->input('branding');
            $query->whereHas('brandings', fn ($b) => $b->where('brandings.id', $brandingId));
        }
    }

    /** DataTables column order: 2 name, 3 source, 4 stage, 5 created (default, newest first). */
    private function applyListOrder($query, Request $request): void
    {
        $column    = (int) $request->input('order.0.column', 5);
        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        switch ($column) {
            case 2:
                $query->orderBy('contacts.name', $direction);
                break;
            case 3:
                $query->orderBy(Source::select('name')->whereColumn('sources.id', 'contacts.source_id'), $direction);
                break;
            case 4:
                $query->orderBy(DataSourceStage::select('name')->whereColumn('data_source_stages.id', 'contacts.datasource_stage_id'), $direction);
                break;
            default:
                $query->orderBy('contacts.created_at', $direction);
                break;
        }
        $query->orderBy('contacts.id', $direction);
    }

    public function moveContact(Request $request, Contact $contact)
    {
        if (!auth()->user()->can('datasource.contact.move')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        if ((int) $contact->admin_id !== $adminId) abort(403);

        $contact->update([
            'datasource_stage_id' => $request->stage_id
        ]);

        // Its Data Source lead (if it was opened) follows the card.
        if ($dsLead = \App\Services\DataSourceLeads::existingLead($contact)) {
            \App\Services\DataSourceLeads::placeAtContactStage($dsLead, $contact->fresh());
        }

        event(new ContactDatasourceStageChanged($contact->fresh()));

        return response()->json(['success' => true]);
    }

    public function convertToLead(Request $request, Contact $contact)
    {
        if (!auth()->user()->can('datasource.contact.convert')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        if ((int) $contact->admin_id !== $adminId) abort(403);

        $request->validate([
            'title' => 'required|string|max:255',
            'pipeline_id' => 'required|exists:pipelines,id',
            'stage_id' => 'required|exists:pipleline_stages,id',
        ]);

        $pipeline = Pipeline::find($request->pipeline_id);
        abort_unless($pipeline && (int) $pipeline->admin_id === (int) $adminId, 403);
        $responsibleId = $pipeline->responsibleUsers()->first()?->id ?? $pipeline->admin_id;

        // Opened before? Its Data Source lead moves to the pipeline, history and all.
        $converted = \App\Services\DataSourceLeads::convert($contact, (int) $request->pipeline_id, (int) $request->stage_id, $request->title, $responsibleId);
        if ($converted) {
            return response()->json(['success' => true, 'lead_id' => $converted->id]);
        }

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

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee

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

            $skipped = 0;
            foreach ($contacts as $contact) {
                // Check if already a lead to avoid duplicates
                if ($contact->leads()->exists()) continue;

                // Opened before? Its Data Source lead moves, history and all.
                if (\App\Services\DataSourceLeads::convert($contact, (int) $request->pipeline_id, (int) $request->stage_id, null, $responsibleId)) {
                    continue;
                }

                // Same mobile number / email is already a lead in this project.
                [$dup] = \App\Services\LeadDuplicateGuard::findForContact((int) $adminId, (int) $contact->id);
                if ($dup) {
                    $skipped++;
                    continue;
                }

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
            return response()->json(['success' => true, 'message' => 'Contacts converted successfully'
                . ($skipped ? '. ' . $skipped . ' skipped: their mobile number or email is already a lead in this project.' : '')]);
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

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee

        $this->normalizeContactIds($request);

        $request->validate([
            'contact_ids' => 'required|array',
            'contact_ids.*' => 'integer',
        ]);

        try {
            DB::beginTransaction();

            // Their Data Source leads (opened in the lead panel) go with them.
            Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)
                ->where('admin_id', $adminId)
                ->whereIn('contact_id', $request->contact_ids)
                ->whereIn('pipeline_id', \App\Services\DataSourceLeads::mirrorPipelineIds((int) $adminId))
                ->get()
                ->each->delete();

            $deleteIds = Contact::whereIn('id', $request->contact_ids)->where('admin_id', $adminId)->pluck('id');
            $deletedCount = \App\BulkGate\Changes\Raw::update(Contact::class, $deleteIds, fn () => Contact::whereIn('id', $deleteIds)->delete());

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

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        if ((int) $pipeline->admin_id !== $adminId) abort(403);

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

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        if ((int) $pipeline->admin_id !== $adminId) abort(403);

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

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        
        // Ensure stage belongs to active pipeline which belongs to admin
        if ((int) $stage->pipeline->admin_id !== $adminId) {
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
            'target_pipeline_id' => 'nullable|integer',
            'target_stage_id' => 'nullable|integer|required_with:target_pipeline_id',
        ]);

        // Optional: send every incoming contact straight to a sales pipeline stage.
        $targetPipelineId = $request->filled('target_pipeline_id') ? (int) $request->target_pipeline_id : null;
        $targetStageId = $targetPipelineId && $request->filled('target_stage_id') ? (int) $request->target_stage_id : null;
        if ($targetPipelineId) {
            $targetPipeline = Pipeline::where('admin_id', $adminId)->find($targetPipelineId);
            $targetStage = $targetPipeline
                ? \App\Models\PiplelineStages::where('pipeline_id', $targetPipeline->id)->find($targetStageId)
                : null;
            if (!$targetPipeline || !$targetStage) {
                return response()->json(['success' => false, 'message' => 'Choose a stage of the selected pipeline.'], 422);
            }
        }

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

        $data['target_pipeline_id'] = $targetPipelineId;
        $data['target_stage_id'] = $targetStageId;

        $stage->update($data);

        return response()->json(['success' => true, 'message' => 'Connection settings saved successfully']);
    }

    public function getConnection(DataSourceStage $stage)
    {
        if (!auth()->user()->can('datasource.stage.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        if ((int) $stage->pipeline->admin_id !== $adminId) abort(403);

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
                'target_pipeline_id',
                'target_stage_id',
            ])
        ]);
    }

    /**
     * POST /datasource/contacts/{contact}/lead — the lead to open in the lead
     * panel for a Data Source contact (created on first open, in the hidden
     * Data Source mirror pipeline). If the contact's mobile number or email is
     * already a lead elsewhere in the project, that lead is returned instead.
     */
    public function openAsLead(Contact $contact)
    {
        if (!auth()->user()->can('datasource.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        if ((int) $contact->admin_id !== (int) $adminId) abort(403);

        [$lead, $elsewhere] = DB::transaction(fn () => \App\Services\DataSourceLeads::leadFor($contact, auth()->id()));
        $pipeline = $lead->pipeline;
        $stage = $lead->stage;

        return response()->json([
            'success'       => true,
            'lead_id'       => $lead->id,
            'pipeline_id'   => $lead->pipeline_id,
            'stage_id'      => $lead->stage_id,
            'stage_name'    => $stage->name ?? '',
            'is_datasource' => (bool) ($pipeline && $pipeline->datasource_pipeline_id),
            'elsewhere'     => $elsewhere,
            'notice'        => $elsewhere
                ? 'This mobile number / email is already a lead in ' . ($pipeline->name ?? 'another pipeline') . ' › ' . ($stage->name ?? '-') . '. Showing that lead.'
                : null,
            'pipeline_url'  => $elsewhere ? route('admin.pipelines.index', ['pipeline_id' => $lead->pipeline_id, 'lead_id' => $lead->id, 'open_tab' => 'timeline']) : null,
        ]);
    }

    /** Everything resources/views/admin/pipeline/partials/lead_panel.blade.php needs. */
    private function leadPanelData(DataSourcePipeline $dsPipeline, int $adminId): array
    {
        $user = auth()->user();
        $mirror = \App\Services\DataSourceLeads::mirror($dsPipeline);
        $mirror->load('responsibleUsers');

        // Pipeline picker: the Data Source itself plus every sales pipeline the
        // user can see — picking a sales pipeline + stage converts the lead.
        $panelPipelines = collect([$mirror])->concat(Pipeline::visibleTo($user)->with('stages')->get());

        return [
            'pipeline'         => $mirror,
            'panelPipelines'   => $panelPipelines,
            'users'            => \App\Models\User::where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))->get(),
            'isAdmin'          => (int) $user->id === (int) $adminId,
            'contact_types'    => \App\Models\ContactType::where('admin_id', $adminId)->orderBy('name')->get(),
            'hiddenFormFields' => \App\Models\PipelineFormSetting::hiddenFieldsForAdmin($adminId),
            'callOutcomeTypes' => \App\Models\CallOutcomeType::where('admin_id', $adminId)->orderBy('name')->get(),
            'followupTypes'    => \App\Models\CallFollowupType::where('admin_id', $adminId)->orderBy('name')->get(),
            'priorities'       => \App\Models\CallFollowupTemplateItem::PRIORITIES,
        ];
    }

    public function showContact(Contact $contact)
    {
        if (!auth()->user()->can('datasource.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = (int) (auth()->user()->admin_id ?? auth()->id());   // the company, for its admin and every employee
        if ((int) $contact->admin_id !== $adminId) abort(403);

        return response()->json([
            'success' => true,
            'contact' => $contact->load(['phones', 'emails', 'source', 'datasourceStage', 'transport', 'brandings'])
        ]);
    }
}
