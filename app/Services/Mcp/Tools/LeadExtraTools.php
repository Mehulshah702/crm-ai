<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\FollowUpController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Requests\Admin\BulkActionLeadRequest;
use App\Http\Requests\Admin\UpdateLogRequest;
use App\Models\CallFollowupType;
use App\Models\CallOutcomeType;
use App\Models\CallReport;
use App\Models\Followup;
use App\Models\FollowupReport;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\LeadOrder;
use App\Models\LeadReminder;
use App\Models\Notes;
use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsappMessage;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\WhatsappSession;
use Carbon\Carbon;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Everything the lead side panel and the board's lead actions do that the
 * core lead tools (get/update/transfer) leave out: the full timeline, notes,
 * call and standalone reports, orders, the WhatsApp thread, the lead's whole
 * follow-up history and the follow-up card actions, plus delete and the
 * board's bulk actions.
 *
 * Writes run the web controller's own action as the admin, so validation,
 * timeline rows and events (ReportSubmitted, LeadStageChanged) match the UI.
 * Several of those actions take ids with no tenant check of their own, so
 * every id is resolved against the tenant here first. Reads are done directly
 * (the web returns whole lists unpaged) but reuse the controller's own row
 * presenters wherever it has one.
 */
class LeadExtraTools implements ToolModule
{
    use ActsAsAdmin;

    /** Timeline actions the Callyzer webhook writes; only these take a call report. */
    private const CALL_ACTIONS = ['call_answered', 'call_missed', 'incoming_missed'];

    /** Timeline entries the panel offers Edit / Delete on; everything else is audit trail. */
    private const EDITABLE_ENTRIES  = ['note_added', 'chat_added', 'task_added'];
    private const DELETABLE_ENTRIES = ['reminder_added', 'report_added', 'chat_added', 'task_added'];

    /** The call-report outcomes the panel offers when the tenant has defined none. */
    private const DEFAULT_CALL_OUTCOMES = ['interested', 'not_interested', 'callback', 'wrong_number', 'no_response', 'deal_closed'];

    private const FOLLOWUP_STATUSES = ['pending', 'in_progress', 'completed', 'missed', 'rescheduled', 'cancelled'];
    private const OPEN_FOLLOWUP     = ['pending', 'in_progress', 'missed'];

    /** Bulk action names as the MCP exposes them => as BulkActionLeadRequest expects them. */
    private const BULK_ACTIONS = ['won' => 'done', 'lost' => 'lost', 'reassign' => 'reassign', 'change_stage' => 'change_stage', 'delete' => 'delete'];

    public function tools(): array
    {
        $id    = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str   = fn (string $d) => ['type' => 'string', 'description' => $d];
        $lead  = $id('From list_leads, search_pipeline_leads or find_contact.');
        $page  = fn (int $default, int $max) => [
            'limit' => $id("Page size, default {$default}, max {$max}."),
            'page'  => $id('1-based page number.'),
        ];
        $obj = fn (array $props, array $required = []) => array_filter([
            'type'                 => 'object',
            'properties'           => $props,
            'required'             => $required,
            'additionalProperties' => false,
        ], fn ($v) => $v !== []);

        return [
            'get_lead_details' => [
                'description' => "The parts of the lead side panel get_lead leaves out: the contact's full profile (address, PAN/Aadhaar, source, type, transport, brandings, companies), what the customer's website reported (website_activity), the share link, and how many entries each panel tab holds.",
                'schema'      => $obj(['lead_id' => $lead], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->details($admin, $args),
            ],
            'delete_lead' => [
                'description' => "Move one lead to the trash (soft delete), like dropping its card on the board's Delete zone. It disappears from boards, lists and follow-up lists. For many leads use bulk_update_leads.",
                'schema'      => $obj(['lead_id' => $lead], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteLead($admin, $args),
            ],
            'bulk_update_leads' => [
                'description' => "The pipeline board/list bulk actions on up to 1000 leads: won or lost (closes the lead and completes its open follow-ups), reassign (the lead follows its new user into a pipeline they are responsible for), change_stage (a lead in a sub-pipeline goes to the stage linked to the picked master stage in its own pipeline; fires the stage-change automation), delete (soft delete; needs confirm: true). To move leads into another pipeline use change_leads_pipeline.",
                'schema'      => $obj([
                    'action'      => ['type' => 'string', 'enum' => array_keys(self::BULK_ACTIONS)],
                    'lead_ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'From list_leads or search_pipeline_leads (ids_only).'],
                    'stage_id'    => $id('Required for change_stage. From get_pipeline / list_pipelines.'),
                    'assigned_to' => $id('Required for reassign. User id, from list_rule_options.'),
                    'confirm'     => ['type' => 'boolean', 'description' => 'Must be true for delete.'],
                ], ['action', 'lead_ids']),
                'handler'     => fn (User $admin, array $args) => $this->bulk($admin, $args),
            ],
            'list_lead_timeline' => [
                'description' => "A lead's full activity timeline (the panel's feed): stage/status/priority changes, notes, reminders, reports, follow-up completions, calls (with their call report). Newest first by default. can_edit / can_delete mirror the panel's Edit and Delete links.",
                'schema'      => $obj([
                    'lead_id'       => $lead,
                    'action'        => $str('Only entries of this action, e.g. stage_changed, note_added, call_answered.'),
                    'exclude_notes' => ['type' => 'boolean', 'description' => 'Leave out note_added entries.'],
                    'order'         => ['type' => 'string', 'enum' => ['newest', 'oldest']],
                ] + $page(50, 200), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->timeline($admin, $args),
            ],
            'update_lead_timeline_entry' => [
                'description' => "Edit the text of a note entry on a lead's timeline (the panel's Edit link); the note itself changes too. Only note-type entries can be edited; change reminders with update_reminder.",
                'schema'      => $obj([
                    'entry_id' => $id('From list_lead_timeline.'),
                    'content'  => $str('New text, up to 5000 characters.'),
                ], ['entry_id', 'content']),
                'handler'     => fn (User $admin, array $args) => $this->updateEntry($admin, $args),
            ],
            'delete_lead_timeline_entry' => [
                'description' => "Delete a reminder or report entry from a lead's timeline (the panel's Delete link). Deleting a reminder entry deletes the reminder; deleting a report entry deletes the report, so it stops counting toward Submission Rules. Notes and system entries (stage changes, calls, ...) cannot be deleted.",
                'schema'      => $obj(['entry_id' => $id('From list_lead_timeline.')], ['entry_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteEntry($admin, $args),
            ],
            'list_lead_notes' => [
                'description' => "Every note on a lead (the panel's Notes), newest first. get_lead shows only the latest 10.",
                'schema'      => $obj(['lead_id' => $lead] + $page(50, 200), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->notes($admin, $args),
            ],
            'update_lead_note' => [
                'description' => 'Change the text of a lead note; its timeline entry is updated to match. Notes cannot be deleted.',
                'schema'      => $obj([
                    'note_id' => $id('From list_lead_notes.'),
                    'content' => $str('New text, up to 5000 characters.'),
                ], ['note_id', 'content']),
                'handler'     => fn (User $admin, array $args) => $this->updateNote($admin, $args),
            ],
            'submit_call_report' => [
                'description' => "Report the outcome of a logged phone call (a call_answered / call_missed / incoming_missed entry from list_lead_timeline), like the Report button on a call card. One report per call. outcome_type must be one of the tenant's call outcome types; the error lists them.",
                'schema'      => $obj([
                    'entry_id'     => $id('The call entry, from list_lead_timeline.'),
                    'outcome_type' => $str('A call outcome type name.'),
                    'notes'        => $str('Optional, up to 2000 characters.'),
                ], ['entry_id', 'outcome_type']),
                'handler'     => fn (User $admin, array $args) => $this->callReport($admin, $args),
            ],
            'list_lead_reports' => [
                'description' => "Every report on a lead, newest first (the panel's Reports tab): outcomes filed when completing call/WhatsApp follow-ups (source followup) and standalone ones (source manual). These are what Submission Rules count.",
                'schema'      => $obj([
                    'lead_id' => $lead,
                    'channel' => ['type' => 'string', 'enum' => FollowupReport::CHANNELS],
                    'source'  => ['type' => 'string', 'enum' => [FollowupReport::SOURCE_FOLLOWUP, FollowupReport::SOURCE_MANUAL]],
                ] + $page(20, 100), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->reports($admin, $args),
            ],
            'create_lead_report' => [
                'description' => "Log a standalone report on a lead with no follow-up behind it (the composer's Report). Adds a timeline entry and re-evaluates Submission Rules, which may move the lead. To report on an active follow-up use submit_followup_report.",
                'schema'      => $obj([
                    'lead_id'      => $lead,
                    'outcome_type' => $str('A follow-up type name, from list_followup_types.'),
                    'channel'      => ['type' => 'string', 'enum' => FollowupReport::CHANNELS, 'description' => 'Default call.'],
                    'note'         => $str('Optional, up to 2000 characters.'),
                    'reported_at'  => $str('When it happened, e.g. 2026-10-30 15:00. Default now.'),
                ], ['lead_id', 'outcome_type']),
                'handler'     => fn (User $admin, array $args) => $this->createReport($admin, $args),
            ],
            'list_lead_orders' => [
                'description' => "A lead's orders (the panel's Orders tab), newest first, with the lead's order total.",
                'schema'      => $obj(['lead_id' => $lead] + $page(50, 200), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->orders($admin, $args),
            ],
            'create_lead_order' => [
                'description' => 'Record an order (invoice) against a lead, as the Orders tab does.',
                'schema'      => $obj([
                    'lead_id'     => $lead,
                    'invoice_id'  => $str('Invoice / order number, up to 255 characters.'),
                    'order_value' => ['type' => 'number', 'description' => '0 or more.'],
                    'date'        => $str('Order date, e.g. 2026-10-30.'),
                ], ['lead_id', 'invoice_id', 'order_value', 'date']),
                'handler'     => fn (User $admin, array $args) => $this->createOrder($admin, $args),
            ],
            'delete_lead_order' => [
                'description' => 'Delete an order from a lead.',
                'schema'      => $obj(['order_id' => $id('From list_lead_orders.')], ['order_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteOrder($admin, $args),
            ],
            'list_lead_whatsapp_messages' => [
                'description' => "A lead's WhatsApp thread (the panel's WhatsApp tab): every template/automation/session message sent and every reply, page 1 being the most recent, each page in chronological order. Also returns whether the 24-hour session window is open (whatsapp_send_session_reply works only then). mark_read clears the admin's unread-reply notifications for this lead, as opening the tab does.",
                'schema'      => $obj([
                    'lead_id'   => $lead,
                    'mark_read' => ['type' => 'boolean', 'description' => 'Default false.'],
                ] + $page(30, 200), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->whatsapp($admin, $args),
            ],
            'list_lead_followups' => [
                'description' => "A lead's whole follow-up history (the panel's Followups tab), including completed, missed, rescheduled and cancelled ones, newest activity first, each with the report filed on it.",
                'schema'      => $obj([
                    'lead_id' => $lead,
                    'status'  => ['type' => 'string', 'enum' => self::FOLLOWUP_STATUSES],
                    'type'    => ['type' => 'string', 'enum' => ['call', 'whatsapp']],
                ] + $page(30, 100), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->followups($admin, $args),
            ],
            'reschedule_followup' => [
                'description' => 'Move an open (pending, active or missed) follow-up to another day: it is marked rescheduled and a copy is created for the new date, with a timeline entry. Give date or days.',
                'schema'      => $obj([
                    'followup_id' => $id('From list_lead_followups or list_today_followups.'),
                    'date'        => $str('New date or date-time, today or later, e.g. 2026-11-02 11:00.'),
                    'days'        => $id('Or: this many days from now (0-365).'),
                ], ['followup_id']),
                'handler'     => fn (User $admin, array $args) => $this->reschedule($admin, $args),
            ],
            'delete_followup' => [
                'description' => 'Permanently delete one follow-up. A report filed on it is deleted with it and stops counting toward Submission Rules.',
                'schema'      => $obj(['followup_id' => $id('From list_lead_followups.')], ['followup_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteFollowup($admin, $args),
            ],
            'change_followup_channel' => [
                'description' => 'Switch an open follow-up between a call and a WhatsApp follow-up.',
                'schema'      => $obj([
                    'followup_id' => $id('From list_lead_followups.'),
                    'type'        => ['type' => 'string', 'enum' => ['call', 'whatsapp']],
                ], ['followup_id', 'type']),
                'handler'     => fn (User $admin, array $args) => $this->changeChannel($admin, $args),
            ],
        ];
    }

    // --- The lead itself

    public function details(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        $lead->load([
            'contact.phones', 'contact.emails', 'contact.companies.phones', 'contact.companies.emails',
            'contact.brandings', 'contact.source', 'contact.contactType', 'contact.transport',
            'source', 'stage', 'pipeline', 'assignee', 'tags',
        ]);
        $c = $lead->contact;

        return [
            'id'               => $lead->id,
            'title'            => $lead->title,
            'status'           => $lead->status,
            'priority'         => $lead->priority,
            'value'            => $lead->value,
            'pipeline'         => ['id' => $lead->pipeline_id, 'name' => $lead->pipeline?->name],
            'stage'            => ['id' => $lead->stage_id, 'name' => $lead->stage?->name],
            'assigned_to'      => ['id' => $lead->assigned_to, 'name' => $lead->assignee?->name],
            'source'           => $lead->source?->name ?? $c?->source?->name,
            'tags'             => $lead->tags->pluck('name')->values(),
            'created_at'       => $lead->created_at?->toDateTimeString(),
            'contact'          => $c ? [
                'id'           => $c->id,
                'name'         => $c->name,
                'phones'       => $c->phones->map(fn ($p) => ['phone' => $p->phone, 'type' => $p->type])->values(),
                'emails'       => $c->emails->map(fn ($e) => ['email' => $e->email, 'type' => $e->type])->values(),
                'pan_no'       => $c->pan_no,
                'adhaar_no'    => $c->adhaar_no,
                'address'      => $c->address,
                'city'         => $c->city,
                'taluka'       => $c->taluka,
                'district'     => $c->district,
                'state'        => $c->state,
                'country'      => $c->country,
                'zip_code'     => $c->zip_code,
                'destination'  => $c->destination,
                'source'       => $c->source ? ['id' => $c->source->id, 'name' => $c->source->name] : null,
                'contact_type' => $c->contactType ? ['id' => $c->contactType->id, 'name' => $c->contactType->name] : null,
                'transport'    => $c->transport ? ['id' => $c->transport->id, 'name' => $c->transport->name] : null,
                'brandings'    => $c->brandings->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values(),
                'companies'    => $c->companies->map(fn ($co) => [
                    'id'       => $co->id,
                    'name'     => $co->name,
                    'position' => $co->position,
                    'website'  => $co->website,
                    'gst_no'   => $co->gst_no,
                    'address'  => $co->address,
                    'city'     => $co->city,
                    'state'    => $co->state,
                    'country'  => $co->country,
                    'zip_code' => $co->zip_code,
                    'phones'   => $co->phones->pluck('phone')->values(),
                    'emails'   => $co->emails->pluck('email')->values(),
                ])->values(),
            ] : null,
            'website_activity' => $this->invoke(app(LeadController::class), 'websiteActivity', $lead),
            'share_link'       => $lead->shareLink(),
            'counts'           => [
                'timeline'          => LeadHistory::where('lead_id', $lead->id)->count(),
                'notes'             => Notes::where('lead_id', $lead->id)->count(),
                'reports'           => FollowupReport::where('lead_id', $lead->id)->count(),
                'open_followups'    => Followup::where('lead_id', $lead->id)->whereIn('status', self::OPEN_FOLLOWUP)->count(),
                'pending_reminders' => LeadReminder::where('lead_id', $lead->id)->where('status', 'pending')->count(),
                'whatsapp_messages' => WhatsappMessage::where('lead_id', $lead->id)->count(),
                'orders'            => LeadOrder::where('lead_id', $lead->id)->count(),
                'orders_total'      => (float) LeadOrder::where('lead_id', $lead->id)->sum('order_value'),
            ],
        ];
    }

    public function deleteLead(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);

        $this->run($admin, fn () => app(LeadController::class)->destroy($lead), 'Could not delete the lead.');

        return ['deleted_lead_id' => $lead->id, 'title' => $lead->title, 'trashed' => true];
    }

    /**
     * The board's bulk actions, run through LeadController::bulkAction() so
     * the per-lead logging, follow-up closing and stage-change automation
     * cannot drift from the UI. Ids are narrowed to the tenant first; the
     * controller would drop foreign ones too, but silently.
     */
    public function bulk(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $action  = $args['action'] ?? null;
        if (!isset(self::BULK_ACTIONS[$action])) {
            throw new McpToolException('action must be one of: ' . implode(', ', array_keys(self::BULK_ACTIONS)) . '.');
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($args['lead_ids'] ?? [])))));
        if (!$ids) {
            throw new McpToolException('lead_ids is required: one or more lead ids (from list_leads or search_pipeline_leads).');
        }
        if (count($ids) > 1000) {
            throw new McpToolException('At most 1000 leads per call; split the ids into batches.');
        }
        if ($action === 'delete' && ($args['confirm'] ?? null) !== true) {
            throw new McpToolException('Deleting leads needs confirm: true.');
        }

        $payload = ['action' => self::BULK_ACTIONS[$action]];
        $stage   = null;
        if ($action === 'change_stage') {
            if (empty($args['stage_id'])) {
                throw new McpToolException('stage_id is required for change_stage. Use get_pipeline to find it.');
            }
            $stage = $this->ownedStage($adminId, $args['stage_id']);
            $payload['stage_id'] = $stage->id;
        }
        if ($action === 'reassign') {
            if (empty($args['assigned_to'])) {
                throw new McpToolException('assigned_to is required for reassign. Use list_rule_options to find a user.');
            }
            $this->assertTenantUser($adminId, $args['assigned_to'], 'assigned_to');
            $payload['assigned_to'] = (int) $args['assigned_to'];
        }

        $found = Lead::where('admin_id', $adminId)->whereIn('id', $ids)->pluck('id')->all();
        if (!$found) {
            throw new McpToolException('None of the lead_ids were found for this tenant.');
        }

        $this->run($admin, function () use ($payload, $found) {
            $request = BulkActionLeadRequest::create('/internal/mcp-bulk-leads', 'POST', $payload + ['lead_ids' => implode(',', $found)]);
            $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

            return app(LeadController::class)->bulkAction($request);
        }, 'Could not apply the bulk action.');

        $result = [
            'action'     => $action,
            'applied_to' => count($found),
            'not_found'  => array_values(array_diff($ids, $found)),
        ];

        if ($action !== 'delete') {
            $result['leads'] = Lead::with(['pipeline:id,name', 'stage:id,name', 'assignee:id,name'])
                ->whereIn('id', $found)->get()
                ->map(fn (Lead $l) => [
                    'id'          => $l->id,
                    'status'      => $l->status,
                    'pipeline'    => ['id' => $l->pipeline_id, 'name' => $l->pipeline?->name],
                    'stage'       => ['id' => $l->stage_id, 'name' => $l->stage?->name],
                    'assigned_to' => ['id' => $l->assigned_to, 'name' => $l->assignee?->name],
                ])->values();
        }

        return $result;
    }

    // --- Timeline

    public function timeline(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        [$limit, $page] = $this->paging($args, 50, 200);

        $order = $args['order'] ?? 'newest';
        if (!in_array($order, ['newest', 'oldest'], true)) {
            throw new McpToolException('order must be newest or oldest.');
        }
        $dir = $order === 'oldest' ? 'asc' : 'desc';

        $query = LeadHistory::where('lead_id', $lead->id)
            ->when(!empty($args['action']), fn ($q) => $q->where('action', (string) $args['action']))
            ->when(!empty($args['exclude_notes']), fn ($q) => $q->where('action', '!=', 'note_added'));

        $total   = (clone $query)->count();
        $entries = $query->with('user:id,name')->orderBy('created_at', $dir)->orderBy('id', $dir)
            ->forPage($page, $limit)->get();

        $reports = CallReport::whereIn('lead_history_id', $entries->whereIn('action', self::CALL_ACTIONS)->pluck('id'))
            ->get()->keyBy('lead_history_id');

        return [
            'lead_id' => $lead->id,
            'total'   => $total,
            'page'    => $page,
            'limit'   => $limit,
            'entries' => $entries->map(fn (LeadHistory $e) => $this->entryRow($e, $reports))->values(),
        ];
    }

    public function updateEntry(User $admin, array $args): array
    {
        $entry = $this->ownedEntry($admin, $args);
        if (!in_array($entry->action, self::EDITABLE_ENTRIES, true)) {
            throw new McpToolException("Timeline entry {$entry->id} is a {$entry->action} entry; only note entries can be edited. Change reminders with update_reminder.");
        }

        $lead    = Lead::find($entry->lead_id);
        $content = trim((string) ($args['content'] ?? ''));

        $this->run($admin, function () use ($lead, $entry, $content) {
            $request = UpdateLogRequest::create('/internal/mcp-lead-log', 'PUT', ['content' => $content]);
            $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

            return app(LeadController::class)->updateLog($request, $lead, $entry);
        }, 'Could not update the timeline entry.');

        return $this->entryRow($entry->fresh('user:id,name'));
    }

    public function deleteEntry(User $admin, array $args): array
    {
        $entry = $this->ownedEntry($admin, $args);
        if ($entry->action === 'note_added') {
            throw new McpToolException('Notes cannot be deleted. Change the text with update_lead_note instead.');
        }
        if (!in_array($entry->action, self::DELETABLE_ENTRIES, true)) {
            throw new McpToolException("Timeline entry {$entry->id} is a {$entry->action} entry, which is part of the lead's audit trail and cannot be deleted. Only reminder and report entries can.");
        }

        $lead = Lead::find($entry->lead_id);
        $meta = (array) $entry->meta;

        $this->run($admin, fn () => app(LeadController::class)->deleteLog($lead, $entry), 'Could not delete the timeline entry.');

        return [
            'deleted_entry_id'    => $entry->id,
            'lead_id'             => $lead->id,
            'action'              => $entry->action,
            'deleted_reminder_id' => $entry->action === 'reminder_added' ? ($meta['reminder_id'] ?? null) : null,
            'deleted_report_id'   => $entry->action === 'report_added' ? ($meta['report_id'] ?? null) : null,
        ];
    }

    // --- Notes

    public function notes(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        [$limit, $page] = $this->paging($args, 50, 200);

        $query = Notes::where('lead_id', $lead->id);
        $total = (clone $query)->count();
        $notes = $query->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $limit)->get();
        $users = User::whereIn('id', $notes->pluck('created_by')->filter()->unique())->pluck('name', 'id');

        return [
            'lead_id' => $lead->id,
            'total'   => $total,
            'page'    => $page,
            'limit'   => $limit,
            'notes'   => $notes->map(fn (Notes $n) => [
                'id'         => $n->id,
                'note'       => $n->note,
                'created_by' => $n->created_by ? ['id' => $n->created_by, 'name' => $users[$n->created_by] ?? null] : null,
                'created_at' => $n->created_at?->toDateTimeString(),
            ])->values(),
        ];
    }

    public function updateNote(User $admin, array $args): array
    {
        $noteId = (int) ($args['note_id'] ?? 0);
        $note   = Notes::whereIn('lead_id', Lead::where('admin_id', $this->adminIdOf($admin))->select('id'))->find($noteId)
            ?? throw new McpToolException("Lead note {$noteId} was not found for this tenant. Use list_lead_notes.");
        $lead    = Lead::find($note->lead_id);
        $content = trim((string) ($args['content'] ?? ''));

        $this->run($admin, fn () => app(LeadController::class)->updateNote(
            Request::create('/internal/mcp-lead-note', 'PUT', ['note' => $content]),
            $lead,
            $note
        ), 'Could not update the note.');

        return ['note_id' => $note->id, 'lead_id' => $lead->id, 'note' => $note->fresh()->note];
    }

    // --- Reports

    public function callReport(User $admin, array $args): array
    {
        $entry = $this->ownedEntry($admin, $args);
        if (!in_array($entry->action, self::CALL_ACTIONS, true)) {
            throw new McpToolException("Timeline entry {$entry->id} is a {$entry->action} entry; call reports attach to call entries (" . implode(', ', self::CALL_ACTIONS) . ') from list_lead_timeline.');
        }
        if (CallReport::where('lead_history_id', $entry->id)->exists()) {
            throw new McpToolException("Call entry {$entry->id} already has a report.");
        }

        $allowed = CallOutcomeType::where('admin_id', $this->adminIdOf($admin))->orderBy('name')->pluck('name')->all()
            ?: self::DEFAULT_CALL_OUTCOMES;
        $wanted  = trim((string) ($args['outcome_type'] ?? ''));
        $outcome = collect($allowed)->first(fn ($name) => strcasecmp($name, $wanted) === 0)
            ?? throw new McpToolException('outcome_type must be one of: ' . implode(', ', $allowed) . '.');

        $notes = trim((string) ($args['notes'] ?? ''));
        if (mb_strlen($notes) > 2000) {
            throw new McpToolException('notes must be 2000 characters or fewer.');
        }

        $lead = Lead::find($entry->lead_id);

        $this->run($admin, fn () => app(LeadController::class)->submitCallReport(
            Request::create('/internal/mcp-call-report', 'POST', [
                'lead_history_id' => $entry->id,
                'outcome_type'    => $outcome,
                'notes'           => $notes === '' ? null : $notes,
            ]),
            $lead
        ), 'Could not submit the call report.');

        $report = CallReport::where('lead_history_id', $entry->id)->first();

        return [
            'call_report_id' => $report?->id,
            'entry_id'       => $entry->id,
            'lead_id'        => $lead->id,
            'outcome_type'   => $report?->outcome_type,
            'notes'          => $report?->notes,
        ];
    }

    public function reports(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        [$limit, $page] = $this->paging($args, 20, 100);

        $channel = $args['channel'] ?? null;
        if ($channel !== null && !in_array($channel, FollowupReport::CHANNELS, true)) {
            throw new McpToolException('channel must be call or whatsapp.');
        }
        $source = $args['source'] ?? null;
        if ($source !== null && !in_array($source, [FollowupReport::SOURCE_FOLLOWUP, FollowupReport::SOURCE_MANUAL], true)) {
            throw new McpToolException('source must be followup or manual.');
        }

        $query = FollowupReport::where('lead_id', $lead->id)
            ->when($channel, fn ($q) => $q->channel($channel))
            ->when($source, fn ($q) => $q->where('source', $source));

        $total      = (clone $query)->count();
        $controller = app(LeadController::class);
        $rows       = FollowupReport::timelineForLead($lead->id)
            ->when($channel, fn ($q) => $q->channel($channel))
            ->when($source, fn ($q) => $q->where('source', $source))
            ->with(['creator:id,name', 'followup:id,title,type'])
            ->forPage($page, $limit)->get();

        return [
            'lead_id'     => $lead->id,
            'total'       => $total,
            'grand_total' => FollowupReport::where('lead_id', $lead->id)->count(),
            'page'        => $page,
            'limit'       => $limit,
            'reports'     => $rows->map(fn (FollowupReport $r) => $this->invoke($controller, 'presentReport', $r))->values(),
        ];
    }

    /**
     * LeadController::storeReport() as the admin: the report row, its
     * "report_added" timeline entry and the ReportSubmitted event that
     * re-runs Submission Rules on the lead.
     */
    public function createReport(User $admin, array $args): array
    {
        $lead    = $this->ownedLead($admin, $args);
        $adminId = $this->adminIdOf($admin);

        $channel = $args['channel'] ?? FollowupReport::CHANNEL_CALL;
        if (!in_array($channel, FollowupReport::CHANNELS, true)) {
            throw new McpToolException('channel must be call or whatsapp.');
        }

        // The composer offers the tenant's follow-up types; storing the
        // canonical name keeps Submission Rule counts exact.
        $name    = trim((string) ($args['outcome_type'] ?? ''));
        $outcome = $name === '' ? null : CallFollowupType::where('admin_id', $adminId)->where('name', $name)->value('name');
        if (!$outcome) {
            throw new McpToolException("outcome_type \"{$name}\" is not a follow-up type on this tenant. Use list_followup_types, or create_followup_type to add it.");
        }

        $note = trim((string) ($args['note'] ?? ''));
        if (mb_strlen($note) > 2000) {
            throw new McpToolException('note must be 2000 characters or fewer.');
        }

        $reportedAt = $this->parseDate($args['reported_at'] ?? null, 'reported_at');

        $data = $this->run($admin, fn () => app(LeadController::class)->storeReport(
            Request::create('/internal/mcp-lead-report', 'POST', [
                'channel'      => $channel,
                'outcome_type' => $outcome,
                'report_note'  => $note === '' ? null : $note,
                'reported_at'  => $reportedAt?->format('Y-m-d H:i:s'),
            ]),
            $lead
        ), 'Could not save the report.');

        $lead->refresh();

        // Submission Rules may have moved the lead on the back of this report.
        return ($data['report'] ?? []) + [
            'lead_id'  => $lead->id,
            'lead_now' => ['pipeline_id' => $lead->pipeline_id, 'stage_id' => $lead->stage_id, 'status' => $lead->status],
        ];
    }

    // --- Orders

    public function orders(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        [$limit, $page] = $this->paging($args, 50, 200);

        $query = LeadOrder::where('lead_id', $lead->id);

        return [
            'lead_id' => $lead->id,
            'total'   => (clone $query)->count(),
            'value'   => (float) (clone $query)->sum('order_value'),
            'page'    => $page,
            'limit'   => $limit,
            'orders'  => $query->orderByDesc('date')->orderByDesc('id')->forPage($page, $limit)->get()
                ->map(fn (LeadOrder $o) => $this->orderRow($o))->values(),
        ];
    }

    /** The Orders tab's storeOrder(), which itself checks nothing about the tenant. */
    public function createOrder(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);

        $data = $this->run($admin, fn () => app(LeadController::class)->storeOrder(
            Request::create('/internal/mcp-lead-order', 'POST', [
                'invoice_id'  => $args['invoice_id'] ?? null,
                'order_value' => $args['order_value'] ?? null,
                'date'        => $args['date'] ?? null,
            ]),
            $lead
        ), 'Could not save the order.');

        $order = LeadOrder::find($data['order']['id'] ?? 0);

        return ['order' => $order ? $this->orderRow($order) : null, 'lead_id' => $lead->id, 'lead_order_total' => (float) $data['total']];
    }

    public function deleteOrder(User $admin, array $args): array
    {
        $id    = (int) ($args['order_id'] ?? 0);
        $order = LeadOrder::whereIn('lead_id', Lead::where('admin_id', $this->adminIdOf($admin))->select('id'))->find($id)
            ?? throw new McpToolException("Order {$id} was not found for this tenant. Use list_lead_orders.");
        $lead = Lead::find($order->lead_id);

        $data = $this->run($admin, fn () => app(LeadController::class)->destroyOrder($lead, $order), 'Could not delete the order.');

        return ['deleted_order_id' => $order->id, 'lead_id' => $lead->id, 'lead_order_total' => (float) $data['total']];
    }

    // --- WhatsApp thread

    /**
     * The panel's WhatsApp tab, paged. The web widens one window as the user
     * scrolls back; a caller here asks for a page instead, so page 1 is the
     * newest slice and each page reads oldest-to-newest like the chat does.
     * Rows and the "which number holds the session" choice come from the
     * controller's own helpers.
     */
    public function whatsapp(User $admin, array $args): array
    {
        $lead    = $this->ownedLead($admin, $args);
        $adminId = $this->adminIdOf($admin);
        [$limit, $page] = $this->paging($args, 30, 200);

        $controller = app(LeadController::class);
        $total      = WhatsappMessage::where('lead_id', $lead->id)->count();
        $messages   = WhatsappMessage::where('lead_id', $lead->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->forPage($page, $limit)->get()
            ->reverse()->values()
            ->map(fn (WhatsappMessage $m) => $this->invoke($controller, 'whatsappMessagePayload', $m));

        $markedRead = 0;
        if (!empty($args['mark_read'])) {
            $unread = Notification::where('channel', 'whatsapp')
                ->where('lead_id', $lead->id)
                ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $admin->id))
                ->pluck('id');
            foreach ($unread as $nid) {
                NotificationRead::updateOrCreate(['notification_id' => $nid, 'user_id' => $admin->id], ['read_at' => now()]);
            }
            $markedRead = $unread->count();
        }

        $phone = $this->invoke($controller, 'leadWhatsappPhone', $lead);

        return [
            'lead_id'                   => $lead->id,
            'total'                     => $total,
            'page'                      => $page,
            'limit'                     => $limit,
            'has_older'                 => $total > $page * $limit,
            'phone'                     => $phone,
            'session'                   => WhatsappSession::forPhone($adminId, $phone),
            'account_connected'         => WhatsAppAccount::where('admin_id', $adminId)->where('is_active', true)
                ->whereNotNull('auth_key')->whereNotNull('integrated_number')->exists(),
            'notifications_marked_read' => $markedRead,
            'messages'                  => $messages,
        ];
    }

    // --- Follow-ups

    /**
     * Same order as the Followups tab: closed ones by when they were acted on,
     * open ones by when they were scheduled, newest first.
     */
    public function followups(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        [$limit, $page] = $this->paging($args, 30, 100);

        $status = $args['status'] ?? null;
        if ($status !== null && !in_array($status, self::FOLLOWUP_STATUSES, true)) {
            throw new McpToolException('status must be one of: ' . implode(', ', self::FOLLOWUP_STATUSES) . '.');
        }
        $type = $args['type'] ?? null;
        if ($type !== null && !in_array($type, ['call', 'whatsapp'], true)) {
            throw new McpToolException('type must be call or whatsapp.');
        }

        $query = Followup::where('lead_id', $lead->id)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($type, fn ($q) => $q->where('type', $type));

        $total = (clone $query)->count();
        $rows  = $query->with(['creator:id,name', 'stage:id,name'])
            ->orderByRaw("CASE WHEN status IN ('completed','cancelled','rescheduled') THEN updated_at ELSE created_at END DESC")
            ->orderByDesc('id')
            ->forPage($page, $limit)->get();

        $reports = FollowupReport::whereIn('followup_id', $rows->pluck('id'))->get()->keyBy('followup_id');

        return [
            'lead_id'       => $lead->id,
            'total'         => $total,
            'page'          => $page,
            'limit'         => $limit,
            'status_counts' => Followup::where('lead_id', $lead->id)->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')->pluck('total', 'status'),
            'followups'     => $rows->map(fn (Followup $f) => $this->followupRow($f, $reports[$f->id] ?? null))->values(),
        ];
    }

    public function reschedule(User $admin, array $args): array
    {
        $followup = $this->ownedFollowup($admin, $args);
        if (!in_array($followup->status, self::OPEN_FOLLOWUP, true)) {
            throw new McpToolException("Follow-up {$followup->id} is {$followup->status}; only pending, in_progress or missed follow-ups can be rescheduled.");
        }

        $hasDate = isset($args['date']) && $args['date'] !== '';
        $hasDays = isset($args['days']);
        if ($hasDate === $hasDays) {
            throw new McpToolException('Give exactly one of date or days.');
        }

        if ($hasDate) {
            $date = $this->parseDate($args['date'], 'date');
            if ($date->lt(today())) {
                throw new McpToolException('date cannot be in the past.');
            }
            $payload = ['date' => $date->format('Y-m-d H:i:s')];
        } else {
            $days = filter_var($args['days'], FILTER_VALIDATE_INT);
            if ($days === false || $days < 0 || $days > 365) {
                throw new McpToolException('days must be a whole number from 0 to 365.');
            }
            $payload = ['days' => $days];
        }

        $this->run($admin, fn () => app(FollowUpController::class)->reschedule(
            Request::create('/internal/mcp-followup-reschedule', 'PATCH', $payload),
            $followup
        ), 'Could not reschedule the follow-up.');

        $next = Followup::with(['creator:id,name', 'stage:id,name'])
            ->where('parent_followup_id', $followup->id)->latest('id')->first();

        return [
            'followup_id'  => $followup->id,
            'status'       => $followup->fresh()->status,
            'new_followup' => $next ? $this->followupRow($next) : null,
        ];
    }

    public function deleteFollowup(User $admin, array $args): array
    {
        $followup = $this->ownedFollowup($admin, $args);
        $reports  = FollowupReport::where('followup_id', $followup->id)->count();

        $this->run($admin, fn () => app(FollowUpController::class)->destroy($followup), 'Could not delete the follow-up.');

        return ['deleted_followup_id' => $followup->id, 'lead_id' => $followup->lead_id, 'reports_deleted' => $reports];
    }

    public function changeChannel(User $admin, array $args): array
    {
        $followup = $this->ownedFollowup($admin, $args);
        $type     = $args['type'] ?? null;
        if (!in_array($type, ['call', 'whatsapp'], true)) {
            throw new McpToolException('type must be call or whatsapp.');
        }
        if (!in_array($followup->status, self::OPEN_FOLLOWUP, true)) {
            throw new McpToolException("Follow-up {$followup->id} is {$followup->status}; only open follow-ups can change channel.");
        }

        if ($followup->type !== $type) {
            $this->run($admin, fn () => app(FollowUpController::class)->updateType(
                Request::create('/internal/mcp-followup-type', 'PATCH', ['type' => $type]),
                $followup
            ), 'Could not change the follow-up.');
        }

        return $this->followupRow($followup->fresh(['creator:id,name', 'stage:id,name']));
    }

    // --- Helpers

    /**
     * Run a web controller action as the admin and return its JSON body,
     * turning a refusal (4xx/5xx, success:false or an abort) into a tool error.
     */
    private function run(User $admin, Closure $action, string $fallback): array
    {
        try {
            $response = $this->actingAs($admin, $action);
        } catch (HttpExceptionInterface $e) {
            throw new McpToolException(trim($fallback . ' ' . ($e->getMessage() ?: 'The admin account is not allowed to do this.')));
        } catch (AuthorizationException) {
            throw new McpToolException("{$fallback} The admin account is not allowed to do this.");
        }

        $data = json_decode((string) $response->getContent(), true) ?: [];
        if ($response->getStatusCode() >= 400 || (array_key_exists('success', $data) && !$data['success'])) {
            throw new McpToolException($data['message'] ?? $fallback);
        }

        return $data;
    }

    private function ownedLead(User $admin, array $args): Lead
    {
        $id = (int) ($args['lead_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('lead_id is required. Use list_leads or search_pipeline_leads.');
        }

        return Lead::where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("Lead {$id} was not found for this tenant.");
    }

    private function ownedEntry(User $admin, array $args): LeadHistory
    {
        $id = (int) ($args['entry_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('entry_id is required. Use list_lead_timeline.');
        }
        $adminId = $this->adminIdOf($admin);

        return LeadHistory::whereHas('lead', fn ($q) => $q->where('admin_id', $adminId))->find($id)
            ?? throw new McpToolException("Timeline entry {$id} was not found for this tenant.");
    }

    private function ownedFollowup(User $admin, array $args): Followup
    {
        $id = (int) ($args['followup_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('followup_id is required. Use list_lead_followups.');
        }
        $adminId = $this->adminIdOf($admin);

        return Followup::whereHas('lead', fn ($q) => $q->where('admin_id', $adminId))->find($id)
            ?? throw new McpToolException("Follow-up {$id} was not found for this tenant.");
    }

    /** @return array{0:int,1:int} [limit, page] */
    private function paging(array $args, int $default, int $max): array
    {
        return [max(1, min($max, (int) ($args['limit'] ?? $default))), max(1, (int) ($args['page'] ?? 1))];
    }

    private function parseDate(mixed $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value);
        } catch (\Throwable) {
            throw new McpToolException("{$field} must be a date or date-time, e.g. 2026-10-30 or 2026-10-30 15:00.");
        }
    }

    private function entryRow(LeadHistory $e, $callReports = null): array
    {
        $isCall = in_array($e->action, self::CALL_ACTIONS, true);
        $report = $isCall ? ($callReports ? ($callReports[$e->id] ?? null) : CallReport::where('lead_history_id', $e->id)->first()) : null;

        return [
            'id'          => $e->id,
            'action'      => $e->action,
            'description' => $e->description,
            'user'        => $e->user?->name ?? 'System',
            'meta'        => $e->meta,
            'created_at'  => $e->created_at?->toDateTimeString(),
            'call_report' => $report ? ['outcome_type' => $report->outcome_type, 'notes' => $report->notes] : null,
            'can_edit'    => in_array($e->action, self::EDITABLE_ENTRIES, true),
            'can_delete'  => in_array($e->action, self::DELETABLE_ENTRIES, true),
            'can_report'  => $isCall && !$report,
        ];
    }

    private function orderRow(LeadOrder $o): array
    {
        return [
            'id'          => $o->id,
            'invoice_id'  => $o->invoice_id,
            'order_value' => (float) $o->order_value,
            'date'        => $o->date?->toDateString(),
        ];
    }

    private function followupRow(Followup $f, ?FollowupReport $report = null): array
    {
        return [
            'id'                 => $f->id,
            'type'               => $f->type,
            'status'             => $f->status,
            'priority'           => $f->priority,
            'due_at'             => $f->followup_date?->format('Y-m-d H:i'),
            'title'              => $f->title,
            'description'        => $f->description,
            'ai_notes'           => $f->ai_notes,
            'link'               => $f->link,
            'stage'              => ['id' => $f->stage_id, 'name' => $f->stage?->name],
            'created_by'         => $f->creator?->name,
            'completed_at'       => $f->completed_at,
            'parent_followup_id' => $f->parent_followup_id,
            'report'             => $report ? [
                'id'           => $report->id,
                'outcome_type' => $report->outcome_type,
                'note'         => $report->report_note,
                'reported_at'  => $report->reported_at?->toDateTimeString(),
            ] : null,
        ];
    }
}
