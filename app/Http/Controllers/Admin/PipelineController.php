<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ExportsListCsv;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Pipeline;
use App\Models\PipelineResponsible;
use App\Models\PiplelineStages;
use App\Models\Tag;
use App\Models\User;
use App\Models\CallFollowupTemplate;
use App\Models\WhatsappFollowupTemplate;
use App\Models\CallFollowupTemplateItem;
use App\Models\WhatsappFollowupTemplateItem;
use App\Models\FormulaRule;
use App\Models\PipelineFormSetting;
use App\Models\CallOutcomeType;
use Illuminate\Support\Facades\DB;

use App\Http\Requests\Admin\PipelineRequest;
use App\Http\Requests\Admin\StageSettingsRequest;
use App\Models\StageFollowupSetting;
use App\Events\TemplateCreated;
use App\Services\PipelineVacationService;

class PipelineController extends Controller
{
    use ExportsListCsv;

    /**
     * Export the filtered pipeline list to CSV. The client posts the ids of the
     * currently-filtered lead rows, so the file matches what is on screen.
     */
    public function export(Request $request)
    {
        if (!auth()->user()->can('pipeline.view')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $ids = $this->parseExportIds($request->input('ids'));

        $leads = \App\Models\Lead::visibleTo($currentUser)
            ->whereIn('id', $ids)
            ->with([
                'contact.emails', 'contact.phones', 'contact.source', 'contact.contactType',
                'contact.transport', 'contact.brandings',
                'assignee', 'stage', 'pipeline', 'source',
            ])
            ->get();

        return $this->streamLeadsCsv($this->orderByIds($leads, $ids), 'pipeline_leads');
    }

    /**
     * Ensure the given pipeline belongs to the authenticated user's tenant
     * AND is visible to them per role/responsibility rules. If the check
     * fails, a JSON 403 response (for API-style endpoints) is returned.
     */
    private function ensurePipelineAccessible(Pipeline $pipeline)
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $adminId = $user->admin_id ?? $user->id;
        if ((int) $pipeline->admin_id !== (int) $adminId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $visible = Pipeline::visibleTo($user)
            ->whereKey($pipeline->id)
            ->exists();

        if (!$visible) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        return null;
    }

    public function index(Request $request)
    {
        if (!auth()->user()->can('pipeline.view')) {
            abort(403);
        }

        $currentUser    = auth()->user();
        $adminId        = $currentUser->admin_id ?? $currentUser->id;
        $currentUserId  = $currentUser->id;
        $isAdmin        = ($currentUser->id === $adminId); // true when the logged-in user IS the admin

        // Stages and responsibles feed the bulk "Change Pipeline" picker.
        $pipelines = Pipeline::visibleTo($currentUser)->with(['stages', 'responsibles'])->get();

        $requestedPipelineId = $request->get('pipeline_id');
        if ($requestedPipelineId && !$pipelines->contains('id', (int) $requestedPipelineId)) {
            abort(403, 'You do not have access to this pipeline.');
        }
        $activePipelineId = $requestedPipelineId ?? ($pipelines->first()->id ?? null);

        $pipeline = null;
        if ($activePipelineId && $pipelines->contains('id', (int) $activePipelineId)) {
            $pipeline = Pipeline::with(['stages', 'responsibleUsers'])->find($activePipelineId);
        }

        // Only the first page of each column is rendered into the HTML — a
        // pipeline can hold tens of thousands of leads, and shipping them all
        // at once is what made this page fall over. "Load more" (board) and
        // paging (list) pull the rest through boardLeads()/listLeads().
        $stageLeads  = [];
        $stageTotals = [];
        $totalLeads  = 0;

        if ($pipeline && $pipeline->stages->isNotEmpty()) {
            // Unfiltered board: the search box and the "Refine Audience" panel
            // apply from the client, so the first paint is the plain stage
            // contents.
            [$stageLeads, $stageTotals] = $this->boardColumnLeads(new Request(), $pipeline);
            $totalLeads = array_sum($stageTotals);
        }

        $users = User::where(function ($q) use ($adminId) {
            $q->where('id', $adminId)->orWhere('admin_id', $adminId);
        })->get();

        $tags = Tag::where('admin_id', $adminId)->get();
        $sources = \App\Models\Source::where('admin_id', $adminId)->orderBy('name')->get();
        $contact_types = \App\Models\ContactType::where('admin_id', $adminId)->orderBy('name')->get();
        $transports = \App\Models\Transport::where('admin_id', $adminId)->orderBy('name')->get();
        $brandings = \App\Models\Branding::where('admin_id', $adminId)->orderBy('name')->get();

        $callTemplates = CallFollowupTemplate::where('admin_id', $adminId)->where('is_default', 1)->get();
        $whatsappTemplates = WhatsappFollowupTemplate::where('admin_id', $adminId)->where('is_default', 1)->get();
        $priorities = CallFollowupTemplateItem::PRIORITIES;

        $hiddenFormFields = PipelineFormSetting::hiddenFieldsForAdmin($adminId);
        $callOutcomeTypes = CallOutcomeType::where('admin_id', $adminId)->orderBy('name')->get();
        // Outcomes offered when reporting on a followup; the lead panel's Report
        // composer picks from the same list so both write comparable outcomes.
        $followupTypes = \App\Models\CallFollowupType::where('admin_id', $adminId)->orderBy('name')->get();

        $unreadWaLeadIds = $this->unreadWhatsappLeadIds();

        $boardPageSize = self::BOARD_PAGE_SIZE;
        $listPageSize  = self::LIST_PAGE_SIZE;

        return view('admin.pipeline.index', compact('pipelines', 'pipeline', 'users', 'tags', 'isAdmin', 'callTemplates', 'whatsappTemplates', 'priorities', 'sources', 'contact_types', 'transports', 'brandings', 'hiddenFormFields', 'callOutcomeTypes', 'followupTypes', 'unreadWaLeadIds', 'stageLeads', 'stageTotals', 'totalLeads', 'boardPageSize', 'listPageSize'));
    }

    /* ── Paged lead loading ────────────────────────────────────────────────
       The board and the list both read leads a page at a time through the
       three endpoints below. Every one of them builds its query with
       leadQuery(), so what the board shows, what the list pages through, what
       a bulk action hits and what an export writes can never drift apart. */

    /** Leads rendered per kanban column, and per "Load more" click. */
    private const BOARD_PAGE_SIZE = 20;

    /** Rows per page in the list view. */
    private const LIST_PAGE_SIZE = 20;

    /** Board ordering: priority buckets first, newest first inside each. */
    private const PRIORITY_ORDER = "FIELD(priority, 'urgent_high', 'very_high', 'high', 'medium', 'low', 'very_low')";

    /**
     * Card order inside a board column. The id tie-break keeps it total, so
     * "Load more" (an offset query) continues exactly where the first page
     * (a ranked query) stopped, without repeating or skipping a card.
     */
    private const BOARD_ORDER = 'COALESCE(last_activity_at, created_at) DESC, id DESC';   // Setu Pro: any activity moves a lead to the top

    /**
     * Relations every card and row touches. Kept in one place because the
     * board, the list and the first paint render the same fields — a relation
     * missing here becomes one extra query *per lead*, which is exactly how
     * this page ended up firing thousands of them per load.
     */
    private function leadRelations(): array
    {
        return [
            'contact.companies',
            'contact.brandings',
            'contact.phones',
            'contact.emails',
            'contact.source',
            'contact.contactType',
            'assignee',
            'source',
            'setuReminders',
            'setuOpenFollowups',
            'tags',
        ];
    }

    /**
     * Leads with an unread WhatsApp notification for the current user; their
     * card/row gets flagged. Reuses the exact "unread" definition the navbar
     * bell uses (a notification with no notification_reads row for this user)
     * and the same visibility gating, so the highlight and the bell can never
     * disagree. Returned id-keyed for O(1) `isset()` lookups in the view.
     */
    private function unreadWhatsappLeadIds(): array
    {
        $user    = auth()->user();
        $adminId = $user->admin_id ?? $user->id;

        if ($user->id !== $adminId && !$user->can('notification.view')) {
            return [];
        }

        return array_fill_keys(
            \App\Models\Notification::visibleTo($user)
                ->where('channel', 'whatsapp')
                ->whereNotNull('lead_id')
                ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->id))
                ->distinct()
                ->pluck('lead_id')
                ->all(),
            true
        );
    }

    /** master pipeline id => [master stage id => [employee-pipeline stage ids]], once per request. */
    private array $childStageMaps = [];

    /**
     * Stage ids a board column draws from. On the master (Default) pipeline a column also shows the leads in the
     * EMPLOYEE pipeline stages linked to it (master_stage_id), so the Default board is the whole team's view.
     * Sub pipelines (any stage of their own) are not shown there: each keeps its leads on its own board only.
     * Any other pipeline's board shows only its own stages.
     */
    private function stageSourceIds(PiplelineStages $stage): array
    {
        return array_merge([$stage->id], $this->childStageMap((int) $stage->pipeline_id)[$stage->id] ?? []);
    }

    private function childStageMap(int $pipelineId): array
    {
        if (! array_key_exists($pipelineId, $this->childStageMaps)) {
            $pipeline = Pipeline::find($pipelineId);
            $this->childStageMaps[$pipelineId] = $pipeline && $pipeline->is_master
                ? PiplelineStages::whereIn('master_stage_id', PiplelineStages::where('pipeline_id', $pipelineId)->pluck('id'))
                    ->whereIn('pipeline_id', Pipeline::employeePipelineIds((int) $pipeline->admin_id))
                    ->get(['id', 'master_stage_id'])
                    ->groupBy('master_stage_id')
                    ->map(fn ($rows) => $rows->pluck('id')->all())
                    ->all()
                : [];
        }

        return $this->childStageMaps[$pipelineId];
    }

    /** Every stage id on the board: its own stages, plus the linked employee-pipeline stages on the master board. */
    private function boardStageIds(Pipeline $pipeline): array
    {
        $ids = [];
        foreach ($pipeline->stages as $stage) {
            $ids = array_merge($ids, $this->stageSourceIds($stage));
        }

        return $ids;
    }

    /**
     * Stage ids the "Refine Audience" Stage filter allows: the whole board, or
     * one column when a stage is picked, so the filter returns exactly the
     * leads that stage's board column shows.
     */
    private function filteredStageIds(Request $request, Pipeline $pipeline): array
    {
        $stage = $pipeline->stages->firstWhere('id', (int) $request->input('stage'));

        return $stage
            ? $this->stageSourceIds($stage)
            : $this->boardStageIds($pipeline);
    }

    /**
     * The first page of every board column and each column's total, honouring
     * the search box and the "Refine Audience" filters, as
     * [stage id => leads, stage id => total].
     *
     * One ranked query does it all. The filters' contact subqueries are the
     * expensive part and MySQL builds them once per query, so the old count +
     * page per column (24 queries on a 12-stage board) paid for them 24 times.
     * Servers without window functions fall back to that per-column loop.
     */
    private function boardColumnLeads(Request $request, Pipeline $pipeline): array
    {
        $allowed  = $this->filteredStageIds($request, $pipeline);

        $leads    = [];
        $totals   = [];
        $columnOf = []; // stage id a lead sits in => board column it is drawn in

        foreach ($pipeline->stages as $stage) {
            $leads[$stage->id]  = new EloquentCollection();
            $totals[$stage->id] = 0;

            foreach (array_intersect($this->stageSourceIds($stage), $allowed) as $stageId) {
                $columnOf[$stageId] = $stage->id;
            }
        }

        if (!$columnOf) {
            return [$leads, $totals];
        }

        if ($this->supportsWindowFunctions()) {
            $column = 'CASE stage_id';
            foreach ($columnOf as $stageId => $columnId) {
                $column .= ' WHEN ' . (int) $stageId . ' THEN ' . (int) $columnId;
            }
            $column .= ' END';

            // Rank a narrow projection, then join back for the few rows that
            // made a first page: sorting every matching lead's full row is
            // what makes a wide window slow.
            $ranked = $this->leadQuery($request, array_keys($columnOf))
                ->select('leads.id')
                ->selectRaw("{$column} AS board_column")
                ->selectRaw("ROW_NUMBER() OVER (PARTITION BY {$column} ORDER BY " . self::BOARD_ORDER . ') AS board_rank')
                ->selectRaw("COUNT(*) OVER (PARTITION BY {$column}) AS board_total");

            $rows = Lead::joinSub($ranked, 'ranked', 'ranked.id', '=', 'leads.id')
                ->where('ranked.board_rank', '<=', self::BOARD_PAGE_SIZE)
                ->orderBy('ranked.board_rank')
                ->select('leads.*', 'ranked.board_column', 'ranked.board_total')
                ->get();

            foreach ($rows->groupBy('board_column') as $columnId => $columnLeads) {
                $leads[$columnId]  = $columnLeads->values();
                $totals[$columnId] = (int) $columnLeads->first()->board_total;
            }
        } else {
            foreach ($pipeline->stages as $stage) {
                $stageIds = array_keys($columnOf, $stage->id);
                if (!$stageIds) {
                    continue;
                }

                $query = $this->leadQuery($request, $stageIds);
                $totals[$stage->id] = (clone $query)->count();
                $leads[$stage->id]  = $query->orderByRaw(self::BOARD_ORDER)->limit(self::BOARD_PAGE_SIZE)->get();
            }
        }

        // v5 shared leads: in the stage of this person's pipeline where they keep them
        if (class_exists(\App\SetuGroups\Services\Shares::class) && ! $request->filled('q')) {
            \App\SetuGroups\Services\Shares::inject($leads, $totals, $pipeline, $columnOf);
        }

        // One eager-load pass over every column at once; the column
        // collections share these model instances, so they are filled too.
        (new EloquentCollection(array_merge(...array_map(fn ($c) => $c->all(), array_values($leads)))))
            ->load($this->leadRelations());

        return [$leads, $totals];
    }

    /**
     * One page of a lead query plus the total it pages through. Where the
     * server has window functions the total rides along on the page query
     * (COUNT(*) OVER ()) instead of costing a second pass over the filters.
     */
    private function pageWithTotal($query, int $offset, int $limit): array
    {
        if (!$this->supportsWindowFunctions()) {
            $total = (clone $query)->count();

            return [$query->skip($offset)->take($limit)->get(), $total];
        }

        // Narrow first (see boardColumnLeads), then load the page's rows.
        $page = (clone $query)
            ->select('leads.id')
            ->selectRaw('COUNT(*) OVER () AS page_total')
            ->skip($offset)
            ->take($limit)
            ->get();

        $position = $page->pluck('id')->flip();
        $rows     = Lead::whereKey($position->keys())->get()
            ->sortBy(fn ($lead) => $position[$lead->id])
            ->values();

        // Past the last page there is no row to carry the total.
        $total = $page->isNotEmpty() ? (int) $page->first()->page_total : ($offset > 0 ? $query->count() : 0);

        return [$rows, $total];
    }

    private ?bool $windowFunctions = null;

    /** Window functions arrived in MySQL 8.0 and MariaDB 10.2. */
    private function supportsWindowFunctions(): bool
    {
        if ($this->windowFunctions === null) {
            $connection = DB::connection();
            $version    = (string) $connection->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);

            $this->windowFunctions = $connection->getDriverName() === 'mysql' && (str_contains($version, 'MariaDB')
                ? version_compare(preg_replace('/^5\.5\.5-/', '', $version), '10.2', '>=')
                : version_compare($version, '8.0', '>='));
        }

        return $this->windowFunctions;
    }

    /**
     * The one query behind every paged read: visibility-scoped, restricted to
     * the given stages, then narrowed by the search box and the "Refine
     * Audience" filters the client passes through.
     */
    private function leadQuery(Request $request, array $stageIds)
    {
        $query = Lead::visibleTo(auth()->user())->whereIn('stage_id', $stageIds);
        if (class_exists(\App\SetuGroups\Services\Shares::class) && ($sharedOnly = \App\SetuGroups\Services\Shares::sharedOnlyIds(auth()->user()))) {
            $query->whereNotIn('leads.id', $sharedOnly);   // v5: these are drawn in the stage the person chose (Shares::inject)
        }

        $term = trim((string) $request->input('q', ''));
        if ($term !== '') {
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhereHas('contact', function ($cq) use ($like) {
                        $cq->where('name', 'like', $like)
                            ->orWhereHas('companies', fn ($q2) => $q2->where('name', 'like', $like))
                            ->orWhereHas('phones', fn ($q2) => $q2->where('phone', 'like', $like))
                            ->orWhereHas('emails', fn ($q2) => $q2->where('email', 'like', $like));
                    });
            });
        }

        $this->applyContactFilters($query, $request);
        \App\SetuUi\Search\LeadSearch::apply($query, $request);

        return $query;
    }

    /**
     * "Refine Audience": contact-level narrowing, AND-combined. Selects match
     * exactly; the free-text fields match on substring, the same way the old
     * client-side row filter behaved.
     */
    private function applyContactFilters($query, Request $request): void
    {
        $filters = [
            'source'      => ['source_id', '='],
            'contacttype' => ['contact_type_id', '='],
            'transport'   => ['transport_id', '='],
            'country'     => ['country', '='],
            'state'       => ['state', '='],
            'city'        => ['city', '='],
            'taluka'      => ['taluka', 'like'],
            'district'    => ['district', 'like'],
            'zip'         => ['zip_code', 'like'],
            'destination' => ['destination', 'like'],
        ];

        $active = [];
        foreach ($filters as $key => [$column, $operator]) {
            $value = trim((string) $request->input($key, ''));
            if ($value !== '') {
                $active[] = [$column, $operator, $value];
            }
        }

        $branding = trim((string) $request->input('branding', ''));

        if (!$active && $branding === '') {
            return;
        }

        $query->whereHas('contact', function ($cq) use ($active, $branding) {
            foreach ($active as [$column, $operator, $value]) {
                $operator === 'like'
                    ? $cq->where($column, 'like', '%' . $value . '%')
                    : $cq->where($column, $value);
            }

            // A contact can carry several brandings; matching any one is a hit.
            if ($branding !== '') {
                $cq->whereHas('brandings', fn ($bq) => $bq->where('brandings.id', $branding));
            }
        });
    }

    /**
     * Every column's first page in one request: what the board redraws from
     * after a search or a filter change. ("Load more" still pages a single
     * column through boardLeads().)
     */
    public function boardColumns(Request $request, Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.view')) {
            abort(403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        $pipeline->loadMissing('stages');

        [$stageLeads, $stageTotals] = $this->boardColumnLeads($request, $pipeline);
        $unreadWaLeadIds = $this->unreadWhatsappLeadIds();

        $columns = [];
        foreach ($pipeline->stages as $stage) {
            $html = '';
            foreach ($stageLeads[$stage->id] as $lead) {
                $html .= view('admin.pipeline.partials.kanban_card', compact('lead', 'stage', 'unreadWaLeadIds'))->render();
            }

            $columns[] = [
                'stage_id' => $stage->id,
                'html'     => $html,
                'total'    => $stageTotals[$stage->id],
                'has_more' => $stageTotals[$stage->id] > self::BOARD_PAGE_SIZE,
            ];
        }

        return response()->json([
            'success' => true,
            'columns' => $columns,
            'total'   => array_sum($stageTotals),
        ]);
    }

    /**
     * One column's worth of cards, rendered server-side so the markup lives in
     * exactly one place (the kanban_card partial the first paint also uses).
     */
    public function boardLeads(Request $request, Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.view')) {
            abort(403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        $stage = PiplelineStages::where('pipeline_id', $pipeline->id)
            ->findOrFail((int) $request->input('stage_id'));

        $pipeline->loadMissing('stages');

        // With the Stage filter set, every other column comes back empty.
        $stageIds = array_values(array_intersect(
            $this->stageSourceIds($stage),
            $this->filteredStageIds($request, $pipeline)
        ));

        $page  = max(1, (int) $request->input('page', 1));
        $query = $this->leadQuery($request, $stageIds)->orderByRaw(self::BOARD_ORDER);

        [$leads, $total] = $this->pageWithTotal($query, ($page - 1) * self::BOARD_PAGE_SIZE, self::BOARD_PAGE_SIZE);
        $leads->load($this->leadRelations());

        $unreadWaLeadIds = $this->unreadWhatsappLeadIds();

        $html = '';
        foreach ($leads as $lead) {
            $html .= view('admin.pipeline.partials.kanban_card', compact('lead', 'stage', 'unreadWaLeadIds'))->render();
        }

        return response()->json([
            'success'  => true,
            'html'     => $html,
            'total'    => $total,
            'has_more' => $total > $page * self::BOARD_PAGE_SIZE,
        ]);
    }

    /**
     * GET /pipelines/{pipeline}/recent-activity?since=… — leads of this board with activity
     * (WhatsApp, call, email, note, stage move, any timeline entry) after `since`, oldest first,
     * each with its rendered card and the board column it belongs in. The open board polls this
     * and moves those cards to the top of their stage, so the top card is always the latest activity.
     */
    public function recentActivity(Request $request, Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.view')) {
            abort(403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        $now = now();
        try {
            $since = \Illuminate\Support\Carbon::parse((string) $request->input('since'));
        } catch (\Throwable $e) {
            $since = $now->copy()->subMinute();
        }
        // Never reach further back than a day (a laptop woken from sleep).
        $since = $since->max($now->copy()->subDay())->min($now);

        $pipeline->loadMissing('stages');
        $allowed  = $this->filteredStageIds($request, $pipeline);
        $columnOf = [];
        $columns  = [];
        foreach ($pipeline->stages as $stage) {
            $columns[$stage->id] = $stage;
            foreach (array_intersect($this->stageSourceIds($stage), $allowed) as $stageId) {
                $columnOf[$stageId] = $stage->id;
            }
        }

        // only_lead: the board asks for one lead's card whatever its age, to show a lead just saved in the panel
        // when it is not on the first page of its column. Same visibility rules as the board; no time window.
        $onlyLead = (int) $request->input('only_lead');

        $leads = collect();
        if ($columnOf) {
            $query = $this->leadQuery($request, array_keys($columnOf));
            $leads = ($onlyLead
                ? $query->where('leads.id', $onlyLead)->limit(1)
                : $query->where('leads.last_activity_at', '>', $since)->orderBy('leads.last_activity_at')->limit(50)
            )->get();
            $leads->load($this->leadRelations());
        }

        $unreadWaLeadIds = $this->unreadWhatsappLeadIds();
        $out = [];
        foreach ($leads as $lead) {
            $stage = $columns[$columnOf[$lead->stage_id] ?? 0] ?? null;
            if (!$stage) {
                continue;
            }
            $out[] = [
                'id'        => $lead->id,
                'column_id' => $stage->id,
                'at'        => \Illuminate\Support\Carbon::parse($lead->last_activity_at)->toIso8601String(),
                'html'      => view('admin.pipeline.partials.kanban_card', compact('lead', 'stage', 'unreadWaLeadIds'))->render(),
            ];
        }

        return response()->json(['success' => true, 'server_time' => $now->toIso8601String(), 'leads' => $out]);
    }

    /**
     * Server-side backing for the list view's DataTable: one page of rows plus
     * the filtered/unfiltered totals it needs to draw its pager.
     */
    public function listLeads(Request $request, Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.view')) {
            abort(403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        $pipeline->loadMissing('stages');

        $recordsTotal = $this->leadQuery(new Request(), $this->boardStageIds($pipeline))->count();
        $query        = $this->leadQuery($request, $this->filteredStageIds($request, $pipeline));

        $this->applyListOrder($query, $request);

        $start  = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', self::LIST_PAGE_SIZE);
        $length = $length < 1 ? self::LIST_PAGE_SIZE : min($length, 200);

        [$leads, $recordsFiltered] = $this->pageWithTotal($query, $start, $length);
        $leads->load($this->leadRelations());

        $stageLabels     = $this->stageLabelMap($pipeline);
        $unreadWaLeadIds = $this->unreadWhatsappLeadIds();

        return response()->json([
            'draw'            => (int) $request->input('draw', 1),
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $leads->map(
                fn (Lead $lead) => $this->listRow($lead, $stageLabels, $unreadWaLeadIds)
            )->all(),
        ]);
    }

    /**
     * Every lead id matching the current search + filters. Backs the header
     * "select all" checkbox and the filtered export: both act on the whole
     * result set, not on the page that happens to be drawn.
     */
    public function leadIds(Request $request, Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.view')) {
            abort(403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        $pipeline->loadMissing('stages');

        $ids = $this->leadQuery($request, $this->filteredStageIds($request, $pipeline))
            ->orderByDesc('created_at')
            ->pluck('id')
            ->all();

        return response()->json([
            'success' => true,
            'ids'     => $ids,
            'total'   => count($ids),
        ]);
    }

    /**
     * Ordering for the list view. Only the columns that can be ordered without
     * joining are offered (the client marks the rest unsortable) — correlated
     * subqueries keep visibleTo()'s unqualified `admin_id` filter unambiguous.
     */
    private function applyListOrder($query, Request $request): void
    {
        // No column chosen (the list's default): latest activity first, same as the board.
        if (!$request->has('order.0.column')) {
            $query->orderByRaw(self::BOARD_ORDER);

            return;
        }

        $column    = (int) $request->input('order.0.column', 5);
        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        switch ($column) {
            case 1: // Lead
                $query->orderBy('title', $direction);
                break;
            case 2: // Contact
                $query->orderBy(
                    Contact::select('name')->whereColumn('contacts.id', 'leads.contact_id'),
                    $direction
                );
                break;
            case 4: // Stage
                $query->orderBy(
                    PiplelineStages::select('name')->whereColumn('pipleline_stages.id', 'leads.stage_id'),
                    $direction
                );
                break;
            case 14: // Responsible
                $query->orderBy(
                    User::select('name')->whereColumn('users.id', 'leads.assigned_to'),
                    $direction
                );
                break;
            default: // Created
                $query->orderBy('created_at', $direction);
                break;
        }
    }

    /**
     * stage id => the column heading it appears under. On the master board an employee-pipeline stage maps to the
     * master stage it is linked to, the same label the board column carries.
     */
    private function stageLabelMap(Pipeline $pipeline): array
    {
        $labels   = [];

        foreach ($pipeline->stages as $stage) {
            foreach ($this->stageSourceIds($stage) as $stageId) {
                $labels[$stageId] = ['id' => $stage->id, 'name' => $stage->name];
            }
        }

        return $labels;
    }

    /** One list-view row, in the column order the table's <thead> declares. */
    private function listRow(Lead $lead, array $stageLabels, array $unreadWaLeadIds): array
    {
        $contact = $lead->contact;
        $company = $contact && $contact->companies->isNotEmpty() ? $contact->companies->first() : null;
        $stage   = $stageLabels[$lead->stage_id] ?? ['id' => $lead->stage_id, 'name' => ''];

        $priorityStyles = [
            'urgent_high' => ['Urgent', '153,0,0', '#900'],
            'very_high'   => ['V.High', '204,0,0', '#c00'],
            'high'        => ['High', '231,76,60', '#e74c3c'],
            'medium'      => ['Med', '243,156,18', '#d68910'],
            'low'         => ['Low', '241,196,15', '#9a7d0a'],
            'very_low'    => ['V.Low', '52,152,219', '#3498db'],
        ];

        $priorityBadge = '';
        if (isset($priorityStyles[$lead->priority])) {
            [$label, $rgb, $color] = $priorityStyles[$lead->priority];
            $priorityBadge = sprintf(
                '<span class="badge ms-2" style="font-size:0.6rem;background-color:rgba(%s,0.1);color:%s;border:1px solid rgba(%s,0.2);padding:2px 4px;">%s</span>',
                $rgb, $color, $rgb, $label
            );
        }

        $tagBadges = '';
        foreach ($lead->tags as $tag) {
            $color = $tag->color ?? '#5955d1';
            $tagBadges .= sprintf(
                '<span class="lead-tag-badge" style="background-color: %s1a; color: %s; border: 1px solid %s33;">%s</span>',
                $color, $color, $color, e($tag->name)
            );
        }

        $waDot = isset($unreadWaLeadIds[$lead->id])
            ? '<span class="lmc-wa-dot" title="New WhatsApp reply"><i class="fab fa-whatsapp"></i></span>'
            : '';

        if (\App\SetuSms\SmsUnread::has($lead->id)) {
            $waDot .= '<span class="lmc-sms-dot" title="New SMS reply (Messenger tab)"><i class="fi fi-rr-comment-sms"></i></span>';
        }

        $muted = fn ($value) => '<small class="text-muted">' . e($value !== null && $value !== '' ? $value : '-') . '</small>';

        return [
            'DT_RowId'    => 'lv-lead-' . $lead->id,
            'DT_RowClass' => 'lv-row' . (isset($unreadWaLeadIds[$lead->id]) ? ' has-unread-wa' : '') . (\App\SetuSms\SmsUnread::has($lead->id) ? ' has-unread-sms' : ''),
            'DT_RowAttr'  => [
                'data-lead-id'    => $lead->id,
                'data-stage-id'   => $stage['id'],
                'data-stage-name' => $stage['name'],
                'data-lead-title' => $lead->title,
            ],
            'check'      => '<input type="checkbox" class="lv-checkbox lv-row-check" value="' . $lead->id . '">',
            'lead'       => '<span class="lv-open-lead" data-action="open-lead" style="cursor:pointer;">' . e($lead->title) . '</span> '
                . $priorityBadge . $waDot
                . ($tagBadges !== '' ? '<div class="mt-1">' . $tagBadges . '</div>' : ''),
            'contact'    => e($contact?->name ?? ''),
            'company'    => e($company?->name ?? ''),
            'stage'      => '<span class="lv-stage-badge">' . e($stage['name']) . '</span>',
            'created'    => e($lead->created_at->format('d.m.Y, h:i A')),
            'tasks'      => 'No Tasks',
            'source'     => $muted($lead->source->name ?? $contact?->source->name ?? null),
            'phone'      => $muted($contact?->phones->first()?->phone),
            'email'      => $muted($contact?->emails->first()?->email),
            'pan'        => $muted($contact?->pan_no),
            'adhaar'     => $muted($contact?->adhaar_no),
            'type'       => $muted($contact?->contactType->name ?? null),
            'address'    => $muted($contact?->address),
            'responsible'=> $muted($lead->assignee->name ?? null),
        ];
    }

    public function automationOverview(Request $request)
    {
        if (!auth()->user()->can('pipeline.automation.view')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId     = $currentUser->admin_id ?? $currentUser->id;

        $pipelines = Pipeline::visibleTo($currentUser)->get();

        $requestedPipelineId = $request->get('pipeline_id');
        if ($requestedPipelineId && !$pipelines->contains('id', (int) $requestedPipelineId)) {
            abort(403, 'You do not have access to this pipeline.');
        }
        $activePipelineId = $requestedPipelineId ?? ($pipelines->first()->id ?? null);

        $pipeline = null;
        if ($activePipelineId && $pipelines->contains('id', (int) $activePipelineId)) {
            $pipeline = Pipeline::with([
                'stages',
                'stages.formulaRules' => function ($q) {
                    $q->where('status', 'active')->with([
                        'actionTruePipeline',
                        'actionTrueStage',
                        'actionTrueLabel',
                        'actionTrueUser',
                        'actionTrueEmailTemplate',
                    ]);
                },
                'stages.followupSetting',
                'stages.followupSetting.callTemplate.items',
                'stages.followupSetting.whatsappTemplate.items',
            ])->find($activePipelineId);

            if ($pipeline && !$pipeline->is_master) {
                foreach ($pipeline->stages as $stage) {
                    if ($stage->master_stage_id) {
                        $stage->setRelation('formulaRules',
                            FormulaRule::where('trigger_stage_id', $stage->master_stage_id)
                                ->where('status', 'active')
                                ->with([
                                    'actionTruePipeline',
                                    'actionTrueStage',
                                    'actionTrueLabel',
                                    'actionTrueUser',
                                    'actionTrueEmailTemplate',
                                ])
                                ->get()
                        );
                    }
                }
            }
        }

        $defaultCallTemplate     = CallFollowupTemplate::with('items')
            ->where('admin_id', $adminId)
            ->where('is_default', 1)
            ->first();

        $defaultWhatsappTemplate = WhatsappFollowupTemplate::with('items')
            ->where('admin_id', $adminId)
            ->where('is_default', 1)
            ->first();

        $callTemplates     = CallFollowupTemplate::where('admin_id', $adminId)->where('is_default', 1)->get();
        $whatsappTemplates = WhatsappFollowupTemplate::where('admin_id', $adminId)->where('is_default', 1)->get();
        $priorities        = CallFollowupTemplateItem::PRIORITIES;

        return view('admin.automation.overview', compact(
            'pipelines',
            'pipeline',
            'defaultCallTemplate',
            'defaultWhatsappTemplate',
            'callTemplates',
            'whatsappTemplates',
            'priorities'
        ));
    }

    public function store(PipelineRequest $request)
    {
        if (!auth()->user()->can('pipeline.create')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            DB::beginTransaction();

            $adminId = auth()->user()->admin_id ?? auth()->id();

            $isMaster = (bool) $request->boolean('is_master');

            if ($isMaster) {
                $masterExists = Pipeline::where('admin_id', $adminId)
                    ->where('is_master', true)
                    ->exists();

                if ($masterExists) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'A master pipeline already exists.',
                        'errors'  => ['is_master' => ['A master pipeline already exists.']],
                    ], 422);
                }
            }

            $pipeline = Pipeline::create([
                'name' => $request->name,
                'is_master' => $isMaster,
                'created_by' => auth()->id(),
                'admin_id' => $adminId,
            ]);

            // Stage creation strategy:
            // - Explicit stages in the request always win (admin is defining a custom stage set).
            // - Master pipeline (no explicit stages): seed from config defaults.
            // - Non-master pipeline (no explicit stages): copy from existing master pipeline (if any),
            //   otherwise fall back to config defaults.
            $customStages = collect($request->stages ?? [])
                ->map(fn ($s) => trim((string) $s))
                ->filter(fn ($s) => $s !== '')
                ->values();

            if ($customStages->isNotEmpty()) {
                foreach ($customStages as $index => $stageName) {
                    PiplelineStages::create([
                        'pipeline_id'     => $pipeline->id,
                        'master_stage_id' => null,
                        'name'            => $stageName,
                        'position'        => $index,
                    ]);
                }
            } elseif ($isMaster) {
                $stages = config('pipeline.default_stages');
                foreach ($stages as $index => $stageName) {
                    PiplelineStages::create([
                        'pipeline_id'     => $pipeline->id,
                        'master_stage_id' => null,
                        'name'            => $stageName,
                        'position'        => $index,
                    ]);
                }
            } else {
                $masterPipeline = Pipeline::where('admin_id', $adminId)
                    ->where('is_master', true)
                    ->with(['stages' => fn ($q) => $q->orderBy('position')])
                    ->first();

                if ($masterPipeline && $masterPipeline->stages->isNotEmpty()) {
                    foreach ($masterPipeline->stages as $masterStage) {
                        $childStage = PiplelineStages::create([
                            'pipeline_id'     => $pipeline->id,
                            'master_stage_id' => $masterStage->id,
                            'name'            => $masterStage->name,
                            'position'        => $masterStage->position,
                        ]);

                        // Copy any follow-up settings configured on the master stage
                        $this->copyStageSettingsToChild($masterStage, $childStage);
                    }
                } else {
                    $stages = config('pipeline.default_stages');
                    foreach ($stages as $index => $stageName) {
                        PiplelineStages::create([
                            'pipeline_id'     => $pipeline->id,
                            'master_stage_id' => null,
                            'name'            => $stageName,
                            'position'        => $index,
                        ]);
                    }
                }
            }

            $responsibleIds = collect($request->input('responsibles', []))
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            if ($responsibleIds->isNotEmpty() && !$isMaster) {
                $validResponsibleIds = User::whereIn('id', $responsibleIds)
                    ->where(function ($q) use ($adminId) {
                        $q->where('id', $adminId)->orWhere('admin_id', $adminId);
                    })
                    ->pluck('id');

                foreach ($validResponsibleIds as $userId) {
                    PipelineResponsible::create([
                        'pipeline_id'    => $pipeline->id,
                        'responsible_id' => $userId,
                        'assigned_by'    => auth()->id(),
                    ]);
                }
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Pipeline created successfully',
                'pipeline' => $pipeline,
                'redirect_url' => route('admin.pipelines.index', ['pipeline_id' => $pipeline->id])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to create pipeline: ' . $e->getMessage()
            ], 500);
        }
    }

    public function update(PipelineRequest $request, Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        $pipeline->update([
            'name' => $request->name,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pipeline updated successfully',
            'pipeline' => $pipeline,
        ]);
    }

    public function updateResponsibles(Request $request, Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.edit')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        if ($pipeline->is_master) {
            return response()->json([
                'success' => false,
                'message' => 'Responsibles cannot be modified for the master pipeline.',
            ], 403);
        }

        $adminId = auth()->user()->admin_id ?? auth()->id();

        $request->validate([
            'responsibles'   => 'nullable|array',
            'responsibles.*' => 'integer|exists:users,id',
        ]);

        try {
            DB::beginTransaction();

            $ids = collect($request->input('responsibles', []))
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $validIds = $ids->isEmpty()
                ? collect()
                : User::whereIn('id', $ids)
                    ->where(function ($q) use ($adminId) {
                        $q->where('id', $adminId)->orWhere('admin_id', $adminId);
                    })
                    ->pluck('id');

            $existingIds = PipelineResponsible::where('pipeline_id', $pipeline->id)
                ->pluck('responsible_id');

            $toAdd = $validIds->diff($existingIds);
            $toRemove = $existingIds->diff($validIds);

            if ($toRemove->isNotEmpty()) {
                PipelineResponsible::where('pipeline_id', $pipeline->id)
                    ->whereIn('responsible_id', $toRemove)
                    ->delete();
            }

            foreach ($toAdd as $userId) {
                PipelineResponsible::create([
                    'pipeline_id'    => $pipeline->id,
                    'responsible_id' => $userId,
                    'assigned_by'    => auth()->id(),
                ]);
            }

            DB::commit();

            return response()->json([
                'success'      => true,
                'message'      => 'Responsibles updated successfully',
                'responsibles' => $validIds->values(),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update responsibles: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * What turning vacation mode on (or off) would do to this pipeline, so the
     * confirm dialog can state it in numbers before anything is committed.
     */
    public function vacationPreview(Pipeline $pipeline, PipelineVacationService $vacations)
    {
        if (!auth()->user()->can('pipeline.manage')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        $vacation = $pipeline->currentVacation();

        return response()->json([
            'success'    => true,
            'is_paused'  => (bool) $pipeline->is_paused,
            'paused_at'  => $vacation?->paused_at?->format('j M Y, g:i A'),
            'preview'    => $pipeline->is_paused
                ? $vacations->previewResume($pipeline)
                : $vacations->previewPause($pipeline),
        ]);
    }

    /**
     * Flip vacation mode for a sub-pipeline.
     *
     * Pausing freezes the pipeline's follow-up work where it stands; resuming
     * moves it all forward by the length of the break and ladders the leads
     * that arrived meanwhile. PipelineVacationService owns both, including the
     * transaction and the idempotency that stops a double submit shifting
     * dates twice — this method only does the authorising.
     */
    public function toggleVacation(Request $request, Pipeline $pipeline, PipelineVacationService $vacations)
    {
        if (!auth()->user()->can('pipeline.manage')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        if (!$pipeline->canTakeVacation()) {
            return response()->json([
                'success' => false,
                'message' => 'The master pipeline cannot be put into vacation mode.',
            ], 422);
        }

        try {
            if ($pipeline->is_paused) {
                $result = $vacations->resume($pipeline, auth()->id());

                $message = $result['days'] > 0
                    ? "Vacation mode off. {$result['followups_shifted']} follow-up(s) moved forward {$result['days']} day(s)."
                    : 'Vacation mode off. Nothing needed shifting.';

                if ($result['leads_backfilled'] > 0) {
                    $message .= " {$result['leads_backfilled']} lead(s) that arrived during the break were given follow-ups.";
                }
            } else {
                $vacations->pause($pipeline, auth()->id(), $request->input('note'));
                $result  = $vacations->previewPause($pipeline);
                $message = "Vacation mode on. {$result['followups']} follow-up(s) frozen.";
            }
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to change vacation mode: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'success'   => true,
            'is_paused' => (bool) $pipeline->fresh()->is_paused,
            'result'    => $result,
            'message'   => $message,
        ]);
    }

    public function destroy(Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.delete')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        if ($pipeline->is_master) {
            return response()->json([
                'success' => false,
                'message' => 'The master pipeline cannot be deleted.',
            ], 403);
        }

        $pipeline->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pipeline deleted successfully',
            'redirect_url' => route('admin.pipelines.index')
        ]);
    }

    public function updateStages(Request $request, Pipeline $pipeline)
    {
        // Initial check: must have at least one stage management permission
        if (!\Illuminate\Support\Facades\Gate::any(['pipeline.stage.create', 'pipeline.stage.update', 'pipeline.stage.delete', 'pipeline.stage.change-position'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }
        if ($denied = $this->ensurePipelineAccessible($pipeline)) {
            return $denied;
        }

        $request->validate([
            'stages' => 'required|array',
            'stages.*.id' => 'nullable|exists:pipleline_stages,id',
            'stages.*.name' => 'required|string|max:255',
        ]);

        try {
            DB::beginTransaction();

            $existingStageIds = $pipeline->stages->pluck('id')->toArray();
            $newStageIds = collect($request->stages)->pluck('id')->filter()->toArray();

            // Delete stages not in the request
            $stagesToDelete = array_diff($existingStageIds, $newStageIds);
            $deletedMasterStageIds = [];
            if (!empty($stagesToDelete)) {
                if (!auth()->user()->can('pipeline.stage.delete')) {
                    throw new \Exception('You do not have permission to delete stages.');
                }

                // If this is the master pipeline, remove the corresponding child
                // stages from every non-master pipeline FIRST, while the
                // master_stage_id link is still intact (FK uses nullOnDelete,
                // which would otherwise wipe the linkage).
                if ($pipeline->is_master) {
                    $deletedMasterStageIds = array_values($stagesToDelete);
                    $this->removeChildStagesForDeletedMasterStages($pipeline, $deletedMasterStageIds);
                }

                PiplelineStages::whereIn('id', $stagesToDelete)->delete();
            }

            foreach ($request->stages as $index => $stageData) {
                if (isset($stageData['id'])) {
                    // This could be an update or just a position change
                    $stage = PiplelineStages::find($stageData['id']);

                    $nameChanged = $stage->name !== $stageData['name'];
                    $positionChanged = $stage->position !== $index;

                    if ($nameChanged && !auth()->user()->can('pipeline.stage.update')) {
                        throw new \Exception('You do not have permission to update stage names.');
                    }

                    if ($positionChanged && !auth()->user()->can('pipeline.stage.change-position')) {
                        throw new \Exception('You do not have permission to change stage positions.');
                    }

                    $stage->update([
                        'name' => $stageData['name'],
                        'position' => $index,
                    ]);
                } else {
                    if (!auth()->user()->can('pipeline.stage.create')) {
                        throw new \Exception('You do not have permission to create new stages.');
                    }
                    PiplelineStages::create([
                        'pipeline_id' => $pipeline->id,
                        'name' => $stageData['name'],
                        'position' => $index,
                    ]);
                }
            }

            // If this is the master pipeline, propagate stage changes to all
            // non-master pipelines for the same admin.
            if ($pipeline->is_master) {
                $this->propagateMasterStagesToChildren($pipeline);
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Stages updated successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to update stages: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Copy a master stage's follow-up settings onto a child stage. The child
     * stage gets its own StageFollowupSetting row (one per stage_id) mirroring
     * the master stage's lead_limit and template ids.
     */
    protected function copyStageSettingsToChild(PiplelineStages $masterStage, PiplelineStages $childStage): ?StageFollowupSetting
    {
        $masterSetting = StageFollowupSetting::where('stage_id', $masterStage->id)->first();
        if (!$masterSetting) {
            return null;
        }

        return StageFollowupSetting::updateOrCreate(
            ['stage_id' => $childStage->id],
            [
                'lead_limit'                    => $masterSetting->lead_limit,
                'call_followup_template_id'     => $masterSetting->call_followup_template_id,
                'whatsapp_followup_template_id' => $masterSetting->whatsapp_followup_template_id,
                'admin_id'                      => $masterSetting->admin_id,
                'created_by'                    => $masterSetting->created_by,
            ]
        );
    }

    /**
     * Propagate a master stage's StageFollowupSetting (and template) to every
     * child stage linked via master_stage_id, then dispatch TemplateCreated
     * for each child setting so existing leads get the new follow-ups.
     */
    protected function propagateStageSettingsToChildren(PiplelineStages $masterStage, StageFollowupSetting $masterSetting, string $type, string $mode = 'replace'): void
    {
        $childStages = PiplelineStages::where('master_stage_id', $masterStage->id)->get();

        foreach ($childStages as $childStage) {
            $childSetting = StageFollowupSetting::updateOrCreate(
                ['stage_id' => $childStage->id],
                [
                    'lead_limit'                    => $masterSetting->lead_limit,
                    'call_followup_template_id'     => $masterSetting->call_followup_template_id,
                    'whatsapp_followup_template_id' => $masterSetting->whatsapp_followup_template_id,
                    'admin_id'                      => $masterSetting->admin_id,
                    'created_by'                    => $masterSetting->created_by,
                ]
            );

            event(new TemplateCreated($childSetting, $type, $mode));
        }
    }

    /**
     * Remove child stages whose master_stage_id matches any of the master
     * stage ids that are about to be deleted. Leads on those stages are
     * migrated to the first remaining stage of the same child pipeline so
     * cascading deletes do not destroy lead data.
     */
    protected function removeChildStagesForDeletedMasterStages(Pipeline $masterPipeline, array $deletedMasterStageIds): void
    {
        if (empty($deletedMasterStageIds)) {
            return;
        }

        $childPipelines = Pipeline::where('admin_id', $masterPipeline->admin_id)
            ->where('is_master', false)
            ->get();

        foreach ($childPipelines as $childPipeline) {
            $orphans = PiplelineStages::where('pipeline_id', $childPipeline->id)
                ->whereIn('master_stage_id', $deletedMasterStageIds)
                ->get();

            if ($orphans->isEmpty()) {
                continue;
            }

            $orphanIds = $orphans->pluck('id')->all();

            $fallbackStage = PiplelineStages::where('pipeline_id', $childPipeline->id)
                ->whereNotIn('id', $orphanIds)
                ->orderBy('position')
                ->first();

            if ($fallbackStage) {
                $moved = \App\Models\Lead::whereIn('stage_id', $orphanIds)->pluck('id');
                \App\BulkGate\Changes\Raw::update(\App\Models\Lead::class, $moved, fn () => \App\Models\Lead::whereIn('id', $moved)
                    ->update(['stage_id' => $fallbackStage->id]));
            }

            PiplelineStages::whereIn('id', $orphanIds)->delete();
        }
    }

    /**
     * Sync the stages of every non-master pipeline (within the same tenant)
     * to mirror the given master pipeline's stages.
     *
     * - Existing child stages linked via master_stage_id are renamed/repositioned.
     * - New master stages get created on each child pipeline.
     * - Removed master stages: their child counterparts get their leads moved
     *   to the first child stage and are then deleted.
     */
    protected function propagateMasterStagesToChildren(Pipeline $masterPipeline): void
    {
        $masterStages = PiplelineStages::where('pipeline_id', $masterPipeline->id)
            ->orderBy('position')
            ->get();

        $masterStageIds = $masterStages->pluck('id')->all();

        $childPipelines = Pipeline::where('admin_id', $masterPipeline->admin_id)
            ->where('is_master', false)
            ->get();

        foreach ($childPipelines as $childPipeline) {
            $childStages = PiplelineStages::where('pipeline_id', $childPipeline->id)->get();

            // Upsert child stages from master
            foreach ($masterStages as $masterStage) {
                $childStage = $childStages->firstWhere('master_stage_id', $masterStage->id);

                if ($childStage) {
                    $childStage->update([
                        'name'     => $masterStage->name,
                        'position' => $masterStage->position,
                    ]);
                } else {
                    $newChildStage = PiplelineStages::create([
                        'pipeline_id'     => $childPipeline->id,
                        'master_stage_id' => $masterStage->id,
                        'name'            => $masterStage->name,
                        'position'        => $masterStage->position,
                    ]);

                    // Copy any follow-up settings the master stage already has
                    $this->copyStageSettingsToChild($masterStage, $newChildStage);
                }
            }

            // Refresh child stages after upsert
            $childStages = PiplelineStages::where('pipeline_id', $childPipeline->id)
                ->orderBy('position')
                ->get();

            // Identify orphan child stages (master_stage_id no longer maps to any
            // current master stage). Stages with NULL master_stage_id are left
            // untouched – they predate the master linkage.
            $orphanStages = $childStages->filter(function ($s) use ($masterStageIds) {
                return $s->master_stage_id !== null && !in_array($s->master_stage_id, $masterStageIds, true);
            });

            if ($orphanStages->isNotEmpty()) {
                $fallbackStage = $childStages->first(function ($s) use ($masterStageIds) {
                    return $s->master_stage_id !== null && in_array($s->master_stage_id, $masterStageIds, true);
                }) ?? $childStages->first();

                foreach ($orphanStages as $orphan) {
                    if ($fallbackStage && $fallbackStage->id !== $orphan->id) {
                        $moved = \App\Models\Lead::where('stage_id', $orphan->id)->pluck('id');
                        \App\BulkGate\Changes\Raw::update(\App\Models\Lead::class, $moved, fn () => \App\Models\Lead::whereIn('id', $moved)
                            ->update(['stage_id' => $fallbackStage->id]));
                    }
                    $orphan->delete();
                }
            }
        }
    }

    public function getStageSettings(Request $request, PiplelineStages $stage)
    {
        if (!auth()->user()->can('pipeline.automation.view')) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $pipeline = Pipeline::find($stage->pipeline_id);
        if (!$pipeline || ($denied = $this->ensurePipelineAccessible($pipeline))) {
            return $denied ?? response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $settings = StageFollowupSetting::where('stage_id', $stage->id)->first();
        $type = $request->query('type', 'call');

        $data = [
            'success' => true,
            'settings' => $settings,
            'template' => null,
            'template_items' => []
        ];

        if ($settings) {
            if ($type === 'call' && $settings->call_followup_template_id) {
                $data['template'] = CallFollowupTemplate::find($settings->call_followup_template_id);
                $data['template_items'] = CallFollowupTemplateItem::where('call_followup_template_id', $settings->call_followup_template_id)->get();
            } elseif ($type === 'whatsapp' && $settings->whatsapp_followup_template_id) {
                $data['template'] = WhatsappFollowupTemplate::find($settings->whatsapp_followup_template_id);
                $data['template_items'] = WhatsappFollowupTemplateItem::where('whatsapp_followup_template_id', $settings->whatsapp_followup_template_id)->get();
            }
        }

        return response()->json($data);
    }

    public function saveStageSettings(StageSettingsRequest $request, PiplelineStages $stage)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['pipeline.stage.create', 'pipeline.stage.update'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $pipeline = Pipeline::find($stage->pipeline_id);
        if (!$pipeline || ($denied = $this->ensurePipelineAccessible($pipeline))) {
            return $denied ?? response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            DB::beginTransaction();

            $adminId = auth()->user()->admin_id ?? auth()->id();
            $currentUserId = auth()->id();

            $settings = StageFollowupSetting::updateOrCreate(
                ['stage_id' => $stage->id],
                [
                    'lead_limit' => $request->lead_limit ?? 50,
                    'admin_id' => $adminId,
                    'created_by' => $currentUserId,
                ]
            );

            if ($request->use_default) {
                $type_id = str_replace(['call_', 'whatsapp_'], '', $request->template_id);
                if ($request->followup_type === 'call') {
                    $settings->call_followup_template_id = $type_id;
                } else {
                    $settings->whatsapp_followup_template_id = $type_id;
                }
            } else {
                // Create new custom template (is_default = 0)
                if ($request->followup_type == 'call') {
                    $template = CallFollowupTemplate::create([
                        'name' => $request->custom_template_name,
                        'admin_id' => $adminId,
                        'created_by' => $currentUserId,
                        'is_default' => 0
                    ]);
                    $settings->call_followup_template_id = $template->id;

                    foreach ($request->steps as $step) {
                        CallFollowupTemplateItem::create([
                            'call_followup_template_id' => $template->id,
                            'day_offset' => $step['day_offset'],
                            'title' => $step['title'],
                            'description' => $step['description'] ?? null,
                            'ai_notes' => $step['ai_notes'] ?? null,
                            'priority' => $step['priority'],
                        ]);
                    }
                } else {
                    $template = WhatsappFollowupTemplate::create([
                        'name' => $request->custom_template_name,
                        'admin_id' => $adminId,
                        'created_by' => $currentUserId,
                        'is_default' => 0
                    ]);
                    $settings->whatsapp_followup_template_id = $template->id;

                    foreach ($request->steps as $step) {
                        WhatsappFollowupTemplateItem::create([
                            'whatsapp_followup_template_id' => $template->id,
                            'day_offset' => $step['day_offset'],
                            'title' => $step['title'],
                            'description' => $step['description'] ?? null,
                            'ai_notes' => $step['ai_notes'] ?? null,
                            'priority' => $step['priority'],
                            'link' => $step['link'] ?? null,
                        ]);
                    }
                }
            }

            $settings->save();

            // Trigger follow-up automation for existing leads in this stage
            event(new TemplateCreated($settings, $request->followup_type, $request->sync_mode ?? 'replace'));

            // If this is the master pipeline's stage, propagate the settings
            // (and trigger automation) to every child stage that mirrors it.
            if ($pipeline->is_master) {
                $this->propagateStageSettingsToChildren(
                    $stage,
                    $settings,
                    $request->followup_type,
                    $request->sync_mode ?? 'replace'
                );
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Settings saved successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to save settings: ' . $e->getMessage()
            ], 500);
        }
    }

    protected function propagateStageFollowupRemovalToChildren(PiplelineStages $masterStage, string $type): void
    {
        $childStages = PiplelineStages::where('master_stage_id', $masterStage->id)->get();

        foreach ($childStages as $childStage) {
            $childSetting = StageFollowupSetting::where('stage_id', $childStage->id)->first();

            if ($childSetting) {
                if ($type === 'call') {
                    $childSetting->call_followup_template_id = null;
                } else {
                    $childSetting->whatsapp_followup_template_id = null;
                }
                $childSetting->save();
            }

            $childLeadIds = \App\Models\Lead::where('stage_id', $childStage->id)->pluck('id');
            if ($childLeadIds->isNotEmpty() && \App\Support\AiContext::followupChangesAllowed()) {
                \App\Models\Followup::whereIn('lead_id', $childLeadIds)
                    ->stageLadder()
                    ->where('type', $type)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->delete();
            }
        }
    }

    public function removeStageFollowup(Request $request, PiplelineStages $stage, $type)
    {
        if (!\Illuminate\Support\Facades\Gate::any(['pipeline.stage.create', 'pipeline.stage.update'])) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        if (!in_array($type, ['call', 'whatsapp'])) {
            return response()->json(['success' => false, 'message' => 'Invalid type'], 422);
        }

        $pipeline = Pipeline::find($stage->pipeline_id);
        if (!$pipeline || ($denied = $this->ensurePipelineAccessible($pipeline))) {
            return $denied ?? response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        try {
            DB::beginTransaction();

            $settings = StageFollowupSetting::where('stage_id', $stage->id)->first();

            if ($settings) {
                if ($type === 'call') {
                    $settings->call_followup_template_id = null;
                } else {
                    $settings->whatsapp_followup_template_id = null;
                }
                $settings->save();
            }

            $leadIds = \App\Models\Lead::where('stage_id', $stage->id)->pluck('id');
            if ($leadIds->isNotEmpty() && \App\Support\AiContext::followupChangesAllowed()) {
                \App\Models\Followup::whereIn('lead_id', $leadIds)
                    ->stageLadder()
                    ->where('type', $type)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->delete();
            }

            if ($pipeline->is_master) {
                $this->propagateStageFollowupRemovalToChildren($stage, $type);
            }

            DB::commit();

            return response()->json(['success' => true, 'message' => ucfirst($type) . ' followup removed from stage.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Failed to remove followup: ' . $e->getMessage()], 500);
        }
    }

    public function formCustomize(Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.manage')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        $master = PipelineFormSetting::masterPipelineForAdmin($adminId);
        if (!$master) {
            abort(404, 'Master pipeline not found.');
        }

        if ((int) $pipeline->id !== (int) $master->id) {
            return redirect()->route('admin.pipelines.form_customize', $master->id);
        }

        $guard = $this->ensurePipelineAccessible($master);
        if ($guard) {
            abort(403);
        }

        $fields = PipelineFormSetting::$fields;
        $settings = PipelineFormSetting::where('pipeline_id', $master->id)
            ->pluck('is_hidden', 'field_key')
            ->toArray();

        $pipelines = Pipeline::visibleTo($currentUser)->get();
        $pipeline = $master;

        return view('admin.pipeline.form_customize', compact('pipeline', 'fields', 'settings', 'pipelines'));
    }

    public function saveFormCustomize(Request $request, Pipeline $pipeline)
    {
        if (!auth()->user()->can('pipeline.manage')) {
            abort(403);
        }

        $currentUser = auth()->user();
        $adminId = $currentUser->admin_id ?? $currentUser->id;

        $master = PipelineFormSetting::masterPipelineForAdmin($adminId);
        if (!$master) {
            abort(404, 'Master pipeline not found.');
        }

        $guard = $this->ensurePipelineAccessible($master);
        if ($guard) {
            abort(403);
        }

        $fields = array_keys(PipelineFormSetting::$fields);
        $hiddenFields = $request->input('hidden_fields', []);

        foreach ($fields as $fieldKey) {
            PipelineFormSetting::updateOrCreate(
                ['pipeline_id' => $master->id, 'field_key' => $fieldKey],
                ['is_hidden' => in_array($fieldKey, $hiddenFields)]
            );
        }

        return redirect()
            ->route('admin.pipelines.form_customize', $master->id)
            ->with('success', 'Lead form settings saved. Applied to all pipelines.');
    }
}
