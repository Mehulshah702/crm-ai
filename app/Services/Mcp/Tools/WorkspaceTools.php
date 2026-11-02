<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\TeamNoteController;
use App\Models\Notification;
use App\Models\TeamNote;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Mcp\Tools\Concerns\FetchesRemoteFiles;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * The admin's daily workspace: the Dashboard's numbers, Team Notes (one
 * shared note per day, only today's editable) and the navbar notification
 * bell.
 *
 * The dashboard runs DashboardController::index as the admin and reads the
 * data it hands its view, so the figures are the page's own queries. Team
 * notes and the bell's actions run their controllers too; only the lists are
 * queried here, with the same tenant scope (Notification::visibleTo) the
 * pages use. Read state is per user, so marking a notification read here
 * marks it for the admin only.
 */
class WorkspaceTools implements ToolModule
{
    use ActsAsAdmin, FetchesRemoteFiles;

    private const CHART_RANGES = ['day', 'week', 'month', 'year'];

    public function tools(): array
    {
        $id  = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];

        return [
            'get_dashboard' => [
                'description' => "The Dashboard page's figures: total and new (Initial Contact) leads, pipeline and contact counts, the pipeline-stage overview, lead activity (leads created vs call/WhatsApp follow-ups completed, for today / this week / month / year), Callyzer call stats for today, yesterday and last week (durations in seconds), and today's team note.",
                'schema'      => $this->schema([
                    'chart_range' => ['type' => 'string', 'enum' => self::CHART_RANGES, 'description' => 'Only this lead-activity range. Default: all four.'],
                ]),
                'handler'     => fn (User $admin, array $args) => $this->dashboard($admin, $args),
            ],

            // --- Team notes (Dashboard → Team Notes)
            'list_team_notes' => [
                'description' => "List the account's team notes, newest first (Dashboard → Team Notes). There is at most one note per day and only today's can be edited.",
                'schema'      => $this->schema([
                    'from'   => $str('Notes created on or after this date, e.g. 2026-10-01.'),
                    'to'     => $str('Notes created on or before this date.'),
                    'search' => $str('Matches the note text.'),
                    'limit'  => $id('Page size. Default 20, max 100.'),
                    'page'   => $id('1-based page. Default 1.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->listNotes($admin, $args),
            ],
            'create_team_note' => [
                'description' => "Post today's team note, shown on every user's dashboard. Only one note per day: if today's exists, edit it with update_team_note. Images can be attached from public links.",
                'schema'      => $this->schema([
                    'content'         => $str('The note text.'),
                    'pinned'          => ['type' => 'boolean', 'description' => 'Pin the note. Default false.'],
                    'attachment_urls' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to 10 public https links to images (5 MB each), attached like uploads.'],
                ], ['content']),
                'handler'     => fn (User $admin, array $args) => $this->createNote($admin, $args),
            ],
            'update_team_note' => [
                'description' => "Edit today's team note (past notes are read-only). Only the fields passed change.",
                'schema'      => $this->schema([
                    'team_note_id'       => $id('From list_team_notes.'),
                    'content'            => $str('New text.'),
                    'pinned'             => ['type' => 'boolean'],
                    'remove_attachments' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => "Attachment paths to delete, from the note's attachments[].path."],
                    'attachment_urls'    => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Images to add, as up to 10 public https links (5 MB each).'],
                ], ['team_note_id']),
                'handler'     => fn (User $admin, array $args) => $this->updateNote($admin, $args),
            ],
            'delete_team_note' => [
                'description' => 'Delete a team note (today\'s or a past one).',
                'schema'      => $this->schema(['team_note_id' => $id('From list_team_notes.')], ['team_note_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteNote($admin, $args),
            ],

            // --- Notification bell
            'list_notifications' => [
                'description' => "The admin's in-app notifications, newest first (navbar bell → View all), e.g. WhatsApp replies from leads. Includes the unread count and the lead ids with an unread WhatsApp reply. Open a lead with get_lead.",
                'schema'      => $this->schema([
                    'unread_only' => ['type' => 'boolean', 'description' => 'Only unread ones.'],
                    'channel'     => $str('Only this channel, e.g. whatsapp.'),
                    'limit'       => $id('Page size. Default 30, max 100.'),
                    'page'        => $id('1-based page. Default 1.'),
                ]),
                'handler'     => fn (User $admin, array $args) => $this->listNotifications($admin, $args),
            ],
            'mark_notifications_read' => [
                'description' => 'Mark notifications read for the admin: the given notification_ids, or all:true for every unread one.',
                'schema'      => $this->schema([
                    'notification_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'From list_notifications.'],
                    'all'              => ['type' => 'boolean', 'description' => 'true to mark every unread notification read.'],
                ]),
                'handler'     => fn (User $admin, array $args) => $this->markRead($admin, $args),
            ],
        ];
    }

    // --- Dashboard

    private function dashboard(User $admin, array $args): array
    {
        $range = $args['chart_range'] ?? null;
        if ($range !== null && !in_array($range, self::CHART_RANGES, true)) {
            throw new McpToolException('chart_range must be one of: ' . implode(', ', self::CHART_RANGES) . '.');
        }

        $data = $this->actingAs($admin, fn () => app(DashboardController::class)->index())->getData();

        // The page shows the company-wide figures only to Admin / Manager.
        if (!$data['canViewTotalLeadCount']) {
            return ['message' => 'This account sees the personal dashboard, which has no company figures.'];
        }

        $activity = collect($data['leadActivityChart'])
            ->only($range ? [$range] : self::CHART_RANGES)
            ->map(fn (array $chart) => [
                // The figures above the chart are the series' sums.
                'totals' => [
                    'leads_created'                => array_sum($chart['series']['totalLeads']),
                    'call_followups_completed'     => array_sum($chart['series']['callFollowups']),
                    'whatsapp_followups_completed' => array_sum($chart['series']['whatsappFollowups']),
                ],
                'labels' => $chart['labels'],
                'series' => [
                    'leads_created'                => $chart['series']['totalLeads'],
                    'call_followups_completed'     => $chart['series']['callFollowups'],
                    'whatsapp_followups_completed' => $chart['series']['whatsappFollowups'],
                ],
            ]);

        $periods = [
            'today'     => [now()->startOfDay(), now()->endOfDay()],
            'yesterday' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()],
            'last_week' => [now()->subWeek()->startOfWeek(), now()->subWeek()->endOfWeek()],
        ];

        return [
            'date'              => now()->toDateString(),
            'leads'             => ['total' => $data['totalLeadCount'], 'new_initial_contact' => $data['newLeadCount']],
            'pipelines'         => $data['totalPipelineCount'],
            'contacts'          => $data['totalContactCount'],
            'pipeline_overview' => [
                'total'  => $data['pipelineOverview']['total'],
                'stages' => collect($data['pipelineOverview']['stages'])
                    ->map(fn ($s) => ['name' => $s['name'], 'count' => $s['count'], 'percentage' => $s['percentage']])->values(),
            ],
            'lead_activity'     => $activity,
            'call_activity'     => collect($data['callStats'])->map(fn ($stats, $key) => [
                'from' => $periods[$key][0]->toDateString(),
                'to'   => $periods[$key][1]->toDateString(),
            ] + $stats),
            'todays_team_note'  => $data['todayTeamNote'] ? $this->noteRow($data['todayTeamNote']) : null,
        ];
    }

    // --- Team notes

    /** The Team Notes page shows today's note and the history; this pages through both. */
    private function listNotes(User $admin, array $args): array
    {
        $this->authorize($admin, 'team_notes.view');
        $from  = $this->date($args['from'] ?? null, 'from');
        $to    = $this->date($args['to'] ?? null, 'to');
        $limit = max(1, min(100, (int) ($args['limit'] ?? 20)));
        $page  = max(1, (int) ($args['page'] ?? 1));

        $query = TeamNote::with('creator:id,name')
            ->where('admin_id', $this->adminIdOf($admin))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from->copy()->startOfDay()))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to->copy()->endOfDay()))
            ->when(trim((string) ($args['search'] ?? '')) !== '', fn ($q) => $q->where('content', 'like', '%' . trim((string) $args['search']) . '%'))
            ->orderByDesc('created_at')->orderByDesc('id');

        $total = (clone $query)->count();

        return [
            'total'         => $total,
            'page'          => $page,
            'today_note_id' => TeamNote::where('admin_id', $this->adminIdOf($admin))
                ->whereDate('created_at', now()->toDateString())->orderByDesc('created_at')->value('id'),
            'notes'         => $query->forPage($page, $limit)->get()->map(fn (TeamNote $n) => $this->noteRow($n))->values(),
        ];
    }

    private function createNote(User $admin, array $args): array
    {
        $payload = ['content' => $args['content'] ?? null];
        if (array_key_exists('pinned', $args)) {
            $payload['pinned'] = $args['pinned'];
        }

        $files = $this->attachmentFiles($args);
        try {
            $this->callJson($admin, fn (Request $r) => app(TeamNoteController::class)->store($r), $payload, function (string $message) use ($admin) {
                $todayId = TeamNote::where('admin_id', $this->adminIdOf($admin))->whereDate('created_at', now()->toDateString())->value('id');

                return $todayId ? "{$message} Use update_team_note with team_note_id {$todayId}." : $message;
            }, $files ? ['attachments' => $files] : []);
        } finally {
            $this->discardUploads(...$files);
        }

        $note = TeamNote::with('creator:id,name')->where('admin_id', $this->adminIdOf($admin))
            ->whereDate('created_at', now()->toDateString())->latest('id')->firstOrFail();

        return $this->noteRow($note);
    }

    private function updateNote(User $admin, array $args): array
    {
        $note = $this->ownedNote($admin, $args);

        if (!array_intersect_key($args, array_flip(['content', 'pinned', 'remove_attachments', 'attachment_urls']))) {
            throw new McpToolException('Nothing to update — pass content, pinned, attachment_urls or remove_attachments.');
        }
        if (array_key_exists('remove_attachments', $args) && !is_array($args['remove_attachments'])) {
            throw new McpToolException('remove_attachments must be an array of attachment paths from list_team_notes.');
        }

        // The edit form always posts the text; keep the current one when none is given.
        $payload = ['content' => array_key_exists('content', $args) ? $args['content'] : $note->content];
        if (array_key_exists('pinned', $args)) {
            $payload['pinned'] = $args['pinned'];
        }
        if (!empty($args['remove_attachments'])) {
            $payload['remove_attachments'] = array_values($args['remove_attachments']);
        }

        $files = $this->attachmentFiles($args);
        try {
            $this->callJson($admin, fn (Request $r) => app(TeamNoteController::class)->update($r, $note), $payload, null, $files ? ['attachments' => $files] : []);
        } finally {
            $this->discardUploads(...$files);
        }

        return $this->noteRow($note->fresh('creator:id,name'));
    }

    /**
     * The note's image attachments, fetched from links: the website's own
     * 5 MB image rule applies when the controller validates them.
     *
     * @return UploadedFile[]
     */
    private function attachmentFiles(array $args): array
    {
        $urls = $args['attachment_urls'] ?? [];
        if (!is_array($urls)) {
            throw new McpToolException('attachment_urls must be an array of public image links.');
        }
        if (count($urls) > 10) {
            throw new McpToolException('At most 10 attachment_urls per call.');
        }

        $files = [];
        try {
            foreach (array_values($urls) as $i => $url) {
                $files[] = $this->fetchAsUpload($url, 'attachment_urls[' . ($i + 1) . ']', 5120);
            }
        } catch (\Throwable $e) {
            $this->discardUploads(...$files);
            throw $e;
        }

        return $files;
    }

    private function deleteNote(User $admin, array $args): array
    {
        $note = $this->ownedNote($admin, $args);

        $this->actingAs($admin, fn () => app(TeamNoteController::class)->destroy($note));

        return ['deleted_team_note_id' => $note->id, 'date' => $note->created_at->toDateString()];
    }

    private function ownedNote(User $admin, array $args): TeamNote
    {
        $id = (int) ($args['team_note_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('team_note_id is required. Use list_team_notes.');
        }

        return TeamNote::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("Team note {$id} was not found for this tenant. Use list_team_notes.");
    }

    private function noteRow(TeamNote $n): array
    {
        return [
            'id'          => $n->id,
            'content'     => $n->content,
            'pinned'      => (bool) $n->pinned,
            'attachments' => collect($n->attachments ?? [])->map(fn ($a) => [
                'name' => $a['name'] ?? null,
                'path' => $a['path'] ?? null,
                'url'  => isset($a['path']) ? asset($a['path']) : ($a['url'] ?? null),
            ])->values(),
            'created_by'  => $n->creator ? ['id' => $n->creator->id, 'name' => $n->creator->name] : null,
            'created_at'  => $n->created_at?->format('Y-m-d H:i'),
            'updated_at'  => $n->updated_at?->format('Y-m-d H:i'),
            'editable'    => (bool) $n->created_at?->isToday(),
        ];
    }

    // --- Notifications

    /** The "View all notifications" page's query, filterable and paged. */
    private function listNotifications(User $admin, array $args): array
    {
        $this->assertBellAccess($admin);
        $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));
        $page  = max(1, (int) ($args['page'] ?? 1));

        $unread = fn ($q) => $q->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $admin->id));

        $query = Notification::visibleTo($admin)
            ->with(['lead:id,pipeline_id', 'reads' => fn ($q) => $q->where('user_id', $admin->id)])
            ->when(($args['unread_only'] ?? false) === true, $unread)
            ->when(trim((string) ($args['channel'] ?? '')) !== '', fn ($q) => $q->where('channel', trim((string) $args['channel'])))
            ->latest()->orderByDesc('id');

        $total = (clone $query)->count();

        return [
            'total'                    => $total,
            'page'                     => $page,
            'unread_count'             => $unread(Notification::visibleTo($admin))->count(),
            // Same as the pipeline board's live highlight.
            'whatsapp_unread_lead_ids' => $unread(Notification::visibleTo($admin))
                ->where('channel', 'whatsapp')->whereNotNull('lead_id')
                ->distinct()->pluck('lead_id')->values(),
            'notifications'            => $query->forPage($page, $limit)->get()->map(fn (Notification $n) => [
                'id'         => $n->id,
                'channel'    => $n->channel,
                'type'       => $n->type,
                'title'      => $n->title,
                'body'       => $n->body,
                'lead_id'    => $n->lead_id,
                'contact_id' => $n->contact_id,
                'is_read'    => $n->reads->isNotEmpty(),
                'read_at'    => $n->reads->first()?->read_at?->format('Y-m-d H:i'),
                'created_at' => $n->created_at?->format('Y-m-d H:i'),
                'url'        => $n->deepLinkUrl(),
            ])->values(),
        ];
    }

    /**
     * Runs the bell's markRead / markAllRead. Every id is checked against the
     * tenant first (the route binding itself is unscoped), so one bad id marks
     * nothing.
     */
    private function markRead(User $admin, array $args): array
    {
        $this->assertBellAccess($admin);
        $all = ($args['all'] ?? false) === true;
        $ids = $args['notification_ids'] ?? [];

        if (!is_array($ids)) {
            throw new McpToolException('notification_ids must be an array of ids from list_notifications.');
        }
        if ($all === !empty($ids)) {
            throw new McpToolException('Pass either notification_ids (from list_notifications) or all: true.');
        }

        if ($all) {
            $response = $this->callJson($admin, fn (Request $r) => app(NotificationController::class)->markAllRead($r));
            $marked   = (int) ($response['marked'] ?? 0);
        } else {
            $ids     = array_values(array_unique(array_map('intval', $ids)));
            $visible = Notification::visibleTo($admin)->whereIn('id', $ids)->get()->keyBy('id');
            $missing = array_diff($ids, $visible->keys()->all());
            if ($missing) {
                throw new McpToolException('Notification ' . implode(', ', $missing) . ' was not found for this tenant. Use list_notifications.');
            }

            foreach ($visible as $notification) {
                $this->callJson($admin, fn (Request $r) => app(NotificationController::class)->markRead($r, $notification));
            }
            $marked = $visible->count();
        }

        return [
            'marked'       => $marked,
            'unread_count' => Notification::visibleTo($admin)
                ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $admin->id))->count(),
        ];
    }

    /** NotificationController::authorizeView: the account owner, or notification.view. */
    private function assertBellAccess(User $admin): void
    {
        if ($admin->id !== $this->adminIdOf($admin) && !$admin->can('notification.view')) {
            throw new McpToolException('The tenant admin account lacks the notification.view permission.');
        }
    }

    // --- Shared plumbing

    /**
     * Run a controller action that answers JSON when asked for it, as the
     * admin. A failure body ({success:false, message}) becomes a tool error;
     * $explain may add a next step to its message.
     */
    private function callJson(User $admin, Closure $action, array $payload = [], ?Closure $explain = null, array $files = []): array
    {
        $request = Request::create('/internal/mcp', 'POST', $payload, [], $files, ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $admin);

        /** @var JsonResponse $response */
        $response = $this->actingAs($admin, fn () => $action($request));
        $data     = json_decode($response->getContent(), true) ?: [];

        if ($response->getStatusCode() >= 400 || empty($data['success'])) {
            $message = $data['message'] ?? 'The request failed.';
            throw new McpToolException($explain ? $explain($message) : $message);
        }

        return $data;
    }

    private function authorize(User $admin, string $permission): void
    {
        if (!$admin->can($permission)) {
            throw new McpToolException("The tenant admin account lacks the {$permission} permission.");
        }
    }

    private function date(mixed $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            throw new McpToolException("{$field} must be a date, e.g. 2026-10-01.");
        }
    }

    private function schema(array $properties, array $required = []): array
    {
        return array_filter([
            'type'                 => 'object',
            'properties'           => $properties ?: (object) [],
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);
    }
}
