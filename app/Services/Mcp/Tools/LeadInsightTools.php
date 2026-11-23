<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\LeadInsightController;
use App\Http\Controllers\Admin\ManualCallFollowupController;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Notes;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Support\AiLeadCard;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The lead panel's "AI Lead Card", "Summary" and "Call Record" tabs, plus the
 * manual call follow-ups page.
 *
 * AI cards and manual summaries are ordinary lead notes that start with a
 * prefix; writes run LeadInsightController's own actions as the admin so the
 * note, its timeline row and the permission checks match the UI. Every lead /
 * note / follow-up id is resolved against the tenant first, because the
 * controllers are handed models directly and check nothing about the tenant
 * beyond the acting user.
 */
class LeadInsightTools implements ToolModule
{
    use ActsAsAdmin;

    /** Same literal as LeadInsightController::SUMMARY_PREFIX (private there). */
    private const SUMMARY_PREFIX = '[LEAD SUMMARY]';

    public function tools(): array
    {
        $id   = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str  = fn (string $d) => ['type' => 'string', 'description' => $d];
        $lead = $id('From list_leads, search_pipeline_leads or find_contact.');
        $page = fn (int $default, int $max) => [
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
            // --- AI Lead Card
            'list_lead_ai_cards' => [
                'description' => "A lead's AI Lead Cards (the panel's AI Lead Card tab): the structured FACTS / COMMUNICATION / JUDGEMENT notes an AI keeps on the lead, newest first, each parsed into sections and fields. The panel shows the newest; older ones are earlier versions. Set latest_only for just the current card.",
                'schema'      => $obj([
                    'lead_id'     => $lead,
                    'latest_only' => ['type' => 'boolean', 'description' => 'Return only the newest card. Default false.'],
                ] + $page(10, 50), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->listCards($admin, $args),
            ],
            'create_lead_ai_card' => [
                'description' => 'Write a new AI Lead Card on a lead. The text is stored as a lead note that starts with "[AI LEAD CARD]" (added if missing); it becomes the lead\'s current card. Use capitals for section headings (FACTS, COMMUNICATION, JUDGEMENT), "Label: value" lines for fields and "- item" for bullets.',
                'schema'      => $obj([
                    'lead_id' => $lead,
                    'text'    => $str('The card, up to 20000 characters.'),
                ], ['lead_id', 'text']),
                'handler'     => fn (User $admin, array $args) => $this->createCard($admin, $args),
            ],
            'update_lead_ai_card' => [
                'description' => 'Replace the text of an existing AI Lead Card (and its timeline entry). Send the whole new card, not a patch.',
                'schema'      => $obj([
                    'note_id' => $id('The card id, from list_lead_ai_cards.'),
                    'text'    => $str('The full new card, up to 20000 characters.'),
                ], ['note_id', 'text']),
                'handler'     => fn (User $admin, array $args) => $this->updateCard($admin, $args),
            ],
            'delete_lead_ai_card' => [
                'description' => 'Delete one AI Lead Card (and its timeline entry). If an earlier card exists it becomes the lead\'s current card again.',
                'schema'      => $obj(['note_id' => $id('The card id, from list_lead_ai_cards.')], ['note_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteCard($admin, $args),
            ],

            // --- Summary
            'get_lead_summary' => [
                'description' => "The lead panel's Summary tab: an auto-built one-screen overview (narrative, stage and age, calls and talk time, last AI call summary, WhatsApp counts, follow-ups, reminders, orders, notes, last activity, the AI card's judgement) plus the newest manual summary. Read-only; to write the manual summary use create_lead_summary.",
                'schema'      => $obj(['lead_id' => $lead], ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->overview($admin, $args),
            ],
            'list_lead_summaries' => [
                'description' => "A lead's manual summaries (the notes the Summary tab's editor saves), newest first. The panel shows the newest one under \"manual\". For the auto-built overview use get_lead_summary.",
                'schema'      => $obj(['lead_id' => $lead, 'latest_only' => ['type' => 'boolean', 'description' => 'Return only the newest. Default false.']] + $page(10, 50), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->listSummaries($admin, $args),
            ],
            'create_lead_summary' => [
                'description' => 'Write a manual summary on a lead. Stored as a lead note that starts with "[LEAD SUMMARY]" (added if missing); it becomes the summary the Summary tab shows.',
                'schema'      => $obj([
                    'lead_id' => $lead,
                    'text'    => $str('The summary, up to 20000 characters.'),
                ], ['lead_id', 'text']),
                'handler'     => fn (User $admin, array $args) => $this->createSummary($admin, $args),
            ],
            'update_lead_summary' => [
                'description' => 'Replace the text of an existing manual summary (and its timeline entry).',
                'schema'      => $obj([
                    'note_id' => $id('The summary id, from list_lead_summaries.'),
                    'text'    => $str('The full new summary, up to 20000 characters.'),
                ], ['note_id', 'text']),
                'handler'     => fn (User $admin, array $args) => $this->updateSummary($admin, $args),
            ],
            'delete_lead_summary' => [
                'description' => 'Delete one manual summary (and its timeline entry). If an earlier one exists it shows again.',
                'schema'      => $obj(['note_id' => $id('The summary id, from list_lead_summaries.')], ['note_id']),
                'handler'     => fn (User $admin, array $args) => $this->deleteSummary($admin, $args),
            ],

            // --- Call records
            'list_lead_call_records' => [
                'description' => "A lead's call records (the panel's Call Record tab): every answered / missed / incoming-missed call (Telecaller, Callyzer and manual call logs), newest first, each with its call report, AI summary and — for Telecaller calls — the full transcript. meta carries the duration and recording_url when the call was recorded. Up to the latest 300 calls.",
                'schema'      => $obj([
                    'lead_id'         => $lead,
                    'answered_only'   => ['type' => 'boolean', 'description' => 'Only answered calls.'],
                    'with_recording'  => ['type' => 'boolean', 'description' => 'Only calls that have a recording_url.'],
                    'with_transcript' => ['type' => 'boolean', 'description' => 'Leave transcripts out to keep the answer short. Default true (included).'],
                ] + $page(30, 100), ['lead_id']),
                'handler'     => fn (User $admin, array $args) => $this->callRecords($admin, $args),
            ],

            // --- Manual call follow-ups
            'list_manual_call_followups' => [
                'description' => "Manual call follow-ups (the Followup › Manual page): call follow-ups scheduled by hand for a lead, on top of the stage ladder. show = upcoming (pending / today's, soonest first; default), past (completed, missed, cancelled…) or all.",
                'schema'      => $obj([
                    'show'    => ['type' => 'string', 'enum' => ['upcoming', 'past', 'all'], 'description' => 'Default upcoming.'],
                    'lead_id' => $lead,
                    'from'    => $str('Due on or after this date, YYYY-MM-DD.'),
                    'to'      => $str('Due on or before this date, YYYY-MM-DD.'),
                ] + $page(25, 100)),
                'handler'     => fn (User $admin, array $args) => $this->listManualFollowups($admin, $args),
            ],
            'create_manual_call_followup' => [
                'description' => "Schedule a manual call follow-up on a lead for a day, time and priority (the Followup › Manual page's form). Due today = active straight away; later dates become active on their day. It appears in Today's Call Follow-ups, the calendar and the lead's Followups tab, and is cancelled if the lead changes stage.",
                'schema'      => $obj([
                    'lead_id'     => $lead,
                    'date'        => $str('Day to call, today or later, YYYY-MM-DD.'),
                    'time'        => $str('HH:MM, 24-hour. Default 10:00.'),
                    'priority'    => ['type' => 'string', 'enum' => Lead::PRIORITIES, 'description' => 'Default medium.'],
                    'title'       => $str('Up to 255 characters. Default "Manual call".'),
                    'description' => $str('What to cover on the call, up to 2000 characters.'),
                ], ['lead_id', 'date']),
                'handler'     => fn (User $admin, array $args) => $this->createManualFollowup($admin, $args),
            ],
            'cancel_manual_call_followup' => [
                'description' => "Cancel a manual call follow-up (the Cancel button on the Manual call follow-ups page). A pending or active one is marked cancelled and leaves the upcoming list; one already completed, missed or cancelled is left as it is. Only manual call follow-ups can be cancelled here; for any other follow-up use delete_followup.",
                'schema'      => $obj(['followup_id' => $id('From list_manual_call_followups.')], ['followup_id']),
                'handler'     => fn (User $admin, array $args) => $this->cancelManualFollowup($admin, $args),
            ],
            'delete_manual_call_followup' => [
                'description' => "Permanently delete a manual call follow-up (unlike cancel_manual_call_followup, which keeps the row as cancelled). Any report filed on it is deleted with it and stops counting toward Submission Rules. Only manual call follow-ups can be deleted here; requires confirm: true.",
                'schema'      => $obj([
                    'followup_id' => $id('From list_manual_call_followups.'),
                    'confirm'     => ['type' => 'boolean', 'description' => 'Must be true.'],
                ], ['followup_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->deleteManualFollowup($admin, $args),
            ],
        ];
    }

    // --- AI Lead Card

    public function listCards(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);

        return $this->listPrefixed($lead, AiLeadCard::PREFIX, $args, fn (Notes $n) => [
            'id'         => $n->id,
            'text'       => $n->note,
            'parsed'     => AiLeadCard::parse($n->note),
            'created_at' => $n->created_at?->toDateTimeString(),
            'updated_at' => $n->updated_at?->toDateTimeString(),
        ], 'cards');
    }

    public function createCard(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        $data = $this->run($admin, fn () => app(LeadInsightController::class)->storeAiCard($this->textRequest($args, 'POST'), $lead), 'Could not save the AI Lead Card.');

        return $this->cardRow($lead, (int) $data['id']);
    }

    public function updateCard(User $admin, array $args): array
    {
        $note = $this->ownedPrefixedNote($admin, $args, AiLeadCard::PREFIX, 'AI Lead Card', 'list_lead_ai_cards');
        $lead = Lead::find($note->lead_id);

        $this->run($admin, fn () => app(LeadInsightController::class)->updateAiCard($this->textRequest($args, 'PUT'), $lead, $note), 'Could not update the AI Lead Card.');

        return $this->cardRow($lead, $note->id);
    }

    public function deleteCard(User $admin, array $args): array
    {
        $note = $this->ownedPrefixedNote($admin, $args, AiLeadCard::PREFIX, 'AI Lead Card', 'list_lead_ai_cards');
        $lead = Lead::find($note->lead_id);

        $this->run($admin, fn () => app(LeadInsightController::class)->destroyAiCard($lead, $note), 'Could not delete the AI Lead Card.');

        return ['deleted_note_id' => $note->id, 'lead_id' => $lead->id, 'current_card_id' => AiLeadCard::latestFor($lead->id)?->id];
    }

    // --- Summary

    public function overview(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        $data = $this->run($admin, fn () => app(LeadInsightController::class)->summary($lead), 'Could not build the summary.');

        return $data['summary'] ?? [];
    }

    public function listSummaries(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);

        return $this->listPrefixed($lead, self::SUMMARY_PREFIX, $args, fn (Notes $n) => $this->summaryRow($n), 'summaries');
    }

    public function createSummary(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        $data = $this->run($admin, fn () => app(LeadInsightController::class)->storeSummaryNote($this->textRequest($args, 'POST'), $lead), 'Could not save the summary.');

        return ['lead_id' => $lead->id] + $this->summaryRow(Notes::findOrFail($data['id']));
    }

    public function updateSummary(User $admin, array $args): array
    {
        $note = $this->ownedPrefixedNote($admin, $args, self::SUMMARY_PREFIX, 'summary', 'list_lead_summaries');
        $lead = Lead::find($note->lead_id);

        $this->run($admin, fn () => app(LeadInsightController::class)->updateSummaryNote($this->textRequest($args, 'PUT'), $lead, $note), 'Could not update the summary.');

        return ['lead_id' => $lead->id] + $this->summaryRow($note->fresh());
    }

    public function deleteSummary(User $admin, array $args): array
    {
        $note = $this->ownedPrefixedNote($admin, $args, self::SUMMARY_PREFIX, 'summary', 'list_lead_summaries');
        $lead = Lead::find($note->lead_id);

        $this->run($admin, fn () => app(LeadInsightController::class)->destroySummaryNote($lead, $note), 'Could not delete the summary.');

        return ['deleted_note_id' => $note->id, 'lead_id' => $lead->id];
    }

    // --- Call records

    public function callRecords(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        [$limit, $page] = $this->paging($args, 30, 100);

        $data    = $this->run($admin, fn () => app(LeadInsightController::class)->callRecords($lead), 'Could not load the call records.');
        $records = collect($data['records'] ?? []);

        if (!empty($args['answered_only'])) {
            $records = $records->where('action', 'call_answered');
        }
        if (!empty($args['with_recording'])) {
            $records = $records->filter(fn ($r) => !empty($r['meta']['recording_url'] ?? null));
        }

        $total        = $records->count();
        $transcripts  = !array_key_exists('with_transcript', $args) || $args['with_transcript'] !== false;
        $records      = $records->forPage($page, $limit)->map(function ($r) use ($transcripts) {
            $r['recording_url'] = $r['meta']['recording_url'] ?? null;
            if (!$transcripts) {
                unset($r['transcript']);
            }

            return $r;
        })->values();

        return [
            'lead_id' => $lead->id,
            'counts'  => $data['counts'] ?? null,
            'total'   => $total,
            'page'    => $page,
            'limit'   => $limit,
            'records' => $records,
        ];
    }

    // --- Manual call follow-ups

    public function listManualFollowups(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        [$limit, $page] = $this->paging($args, 25, 100);

        $show = $args['show'] ?? 'upcoming';
        if (!in_array($show, ['upcoming', 'past', 'all'], true)) {
            throw new McpToolException('show must be upcoming, past or all.');
        }

        $query = Followup::where('type', 'call')->where('is_manual', true)
            ->whereHas('lead', fn ($q) => $q->withoutGlobalScope(Lead::DATASOURCE_SCOPE)->where('admin_id', $adminId))
            ->when(!empty($args['lead_id']), fn ($q) => $q->where('lead_id', (int) $args['lead_id']))
            ->when(!empty($args['from']), fn ($q) => $q->whereDate('followup_date', '>=', $this->day($args['from'], 'from')))
            ->when(!empty($args['to']), fn ($q) => $q->whereDate('followup_date', '<=', $this->day($args['to'], 'to')));

        if ($show === 'upcoming') {
            $query->whereIn('status', ['pending', 'in_progress'])->orderBy('followup_date');
        } elseif ($show === 'past') {
            $query->whereNotIn('status', ['pending', 'in_progress'])->orderByDesc('followup_date');
        } else {
            $query->orderByDesc('followup_date');
        }

        $total = (clone $query)->count();
        $rows  = $query->with([
            'lead' => fn ($q) => $q->withoutGlobalScope(Lead::DATASOURCE_SCOPE)->with(['contact.phones', 'pipeline:id,name', 'stage:id,name']),
            'creator:id,name',
        ])->forPage($page, $limit)->get();

        return [
            'show'      => $show,
            'total'     => $total,
            'page'      => $page,
            'limit'     => $limit,
            'followups' => $rows->map(fn (Followup $f) => $this->manualRow($f))->values(),
        ];
    }

    public function createManualFollowup(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);

        $payload = [
            'lead_id'     => $lead->id,
            'date'        => $args['date'] ?? null,
            'time'        => $args['time'] ?? null,
            'priority'    => $args['priority'] ?? 'medium',
            'title'       => $args['title'] ?? null,
            'description' => $args['description'] ?? null,
        ];

        $data = $this->run($admin, function () use ($payload) {
            $request = Request::create('/internal/mcp-manual-followup', 'POST', array_filter($payload, fn ($v) => $v !== null && $v !== ''));
            $request->headers->set('Accept', 'application/json');

            return app(ManualCallFollowupController::class)->store($request);
        }, 'Could not schedule the call follow-up.');

        $followup = Followup::with([
            'lead' => fn ($q) => $q->withoutGlobalScope(Lead::DATASOURCE_SCOPE)->with(['contact.phones', 'pipeline:id,name', 'stage:id,name']),
            'creator:id,name',
        ])->findOrFail($data['followup_id']);

        return $this->manualRow($followup);
    }

    public function cancelManualFollowup(User $admin, array $args): array
    {
        $id = (int) ($args['followup_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('followup_id is required. Use list_manual_call_followups.');
        }

        $followup = Followup::where('type', 'call')->where('is_manual', true)
            ->whereHas('lead', fn ($q) => $q->withoutGlobalScope(Lead::DATASOURCE_SCOPE)->where('admin_id', $this->adminIdOf($admin)))
            ->find($id)
            ?? throw new McpToolException("Manual call follow-up {$id} was not found for this tenant. Use list_manual_call_followups.");

        $before = $followup->status;

        $this->run($admin, function () use ($followup) {
            $request = Request::create('/internal/mcp-manual-followup-cancel', 'DELETE');
            $request->headers->set('Accept', 'application/json');

            return app(ManualCallFollowupController::class)->destroy($request, $followup);
        }, 'Could not cancel the call follow-up.');

        $followup = $followup->fresh(['lead' => fn ($q) => $q->withoutGlobalScope(Lead::DATASOURCE_SCOPE)->with(['contact.phones', 'pipeline:id,name', 'stage:id,name']), 'creator:id,name']);

        return $this->manualRow($followup) + ['previous_status' => $before, 'cancelled' => $before !== $followup->status];
    }

    public function deleteManualFollowup(User $admin, array $args): array
    {
        if (($args['confirm'] ?? null) !== true) {
            throw new McpToolException('Deleting a follow-up is permanent and needs confirm: true. To keep it as cancelled use cancel_manual_call_followup.');
        }

        $id = (int) ($args['followup_id'] ?? 0);
        if (!$id) {
            throw new McpToolException('followup_id is required. Use list_manual_call_followups.');
        }

        $followup = Followup::where('type', 'call')->where('is_manual', true)
            ->whereHas('lead', fn ($q) => $q->withoutGlobalScope(Lead::DATASOURCE_SCOPE)->where('admin_id', $this->adminIdOf($admin)))
            ->find($id)
            ?? throw new McpToolException("Manual call follow-up {$id} was not found for this tenant. Use list_manual_call_followups.");

        $reports = \App\Models\FollowupReport::where('followup_id', $followup->id)->count();

        $this->run($admin, fn () => app(\App\Http\Controllers\Admin\FollowUpController::class)->destroy($followup), 'Could not delete the call follow-up.');

        return ['deleted_followup_id' => $followup->id, 'lead_id' => $followup->lead_id, 'reports_deleted' => $reports];
    }

    // --- Helpers

    /** Run a web controller action as the admin; a refusal becomes a tool error. */
    private function run(User $admin, Closure $action, string $fallback): array
    {
        try {
            $response = $this->actingAs($admin, $action);
        } catch (HttpExceptionInterface $e) {
            $reason = match ($e->getStatusCode()) {
                403     => 'The admin account is not allowed to do this.',
                404     => 'Not found.',
                default => $e->getMessage() ?: 'Refused.',
            };
            throw new McpToolException("{$fallback} {$reason}");
        } catch (AuthorizationException) {
            throw new McpToolException("{$fallback} The admin account is not allowed to do this.");
        }

        $data = json_decode((string) $response->getContent(), true) ?: [];
        if ($response->getStatusCode() >= 400 || (array_key_exists('success', $data) && !$data['success'])) {
            throw new McpToolException($data['message'] ?? $fallback);
        }

        return $data;
    }

    private function textRequest(array $args, string $method): Request
    {
        return Request::create('/internal/mcp-lead-insight', $method, ['text' => $args['text'] ?? null]);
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

    private function ownedPrefixedNote(User $admin, array $args, string $prefix, string $label, string $listTool): Notes
    {
        $id = (int) ($args['note_id'] ?? 0);
        if (!$id) {
            throw new McpToolException("note_id is required. Use {$listTool}.");
        }

        $note = Notes::whereIn('lead_id', Lead::where('admin_id', $this->adminIdOf($admin))->select('id'))->find($id);
        if (!$note || !str_starts_with(ltrim((string) $note->note), $prefix)) {
            throw new McpToolException("{$label} {$id} was not found for this tenant. Use {$listTool}.");
        }

        return $note;
    }

    /** Notes on a lead whose text starts with a prefix, newest first, paged. */
    private function listPrefixed(Lead $lead, string $prefix, array $args, Closure $row, string $key): array
    {
        [$limit, $page] = $this->paging($args, 10, 50);
        if (!empty($args['latest_only'])) {
            [$limit, $page] = [1, 1];
        }

        $query = Notes::where('lead_id', $lead->id)->where('note', 'like', $prefix . '%');
        $total = (clone $query)->count();
        $rows  = $query->orderByDesc('updated_at')->orderByDesc('id')->forPage($page, $limit)->get();

        return [
            'lead_id' => $lead->id,
            'total'   => $total,
            'page'    => $page,
            'limit'   => $limit,
            $key      => $rows->map($row)->values(),
        ];
    }

    private function cardRow(Lead $lead, int $noteId): array
    {
        $note = Notes::findOrFail($noteId);

        return [
            'id'         => $note->id,
            'lead_id'    => $lead->id,
            'text'       => $note->note,
            'parsed'     => AiLeadCard::parse($note->note),
            'is_current' => AiLeadCard::latestFor($lead->id)?->id === $note->id,
            'updated_at' => $note->updated_at?->toDateTimeString(),
        ];
    }

    private function summaryRow(Notes $n): array
    {
        return [
            'id'         => $n->id,
            'text'       => trim(substr(ltrim((string) $n->note), strlen(self::SUMMARY_PREFIX))),
            'created_at' => $n->created_at?->toDateTimeString(),
            'updated_at' => $n->updated_at?->toDateTimeString(),
        ];
    }

    private function manualRow(Followup $f): array
    {
        $lead = $f->lead;

        return [
            'id'          => $f->id,
            'lead'        => $lead ? [
                'id'       => $lead->id,
                'title'    => $lead->title,
                'contact'  => $lead->contact?->name,
                'phone'    => $lead->contact?->phones->first()?->phone,
                'pipeline' => $lead->pipeline?->name,
                'stage'    => $lead->stage?->name,
            ] : null,
            'due_at'      => $f->followup_date?->format('Y-m-d H:i'),
            'status'      => $f->status,
            'priority'    => $f->priority,
            'title'       => $f->title,
            'description' => $f->description,
            'created_by'  => $f->creator?->name,
        ];
    }

    /** @return array{0:int,1:int} [limit, page] */
    private function paging(array $args, int $default, int $max): array
    {
        return [max(1, min($max, (int) ($args['limit'] ?? $default))), max(1, (int) ($args['page'] ?? 1))];
    }

    private function day(mixed $value, string $field): string
    {
        try {
            return \Carbon\Carbon::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            throw new McpToolException("{$field} must be a date, YYYY-MM-DD.");
        }
    }
}
