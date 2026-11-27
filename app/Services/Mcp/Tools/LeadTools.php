<?php

namespace App\Services\Mcp\Tools;

use App\Events\LeadStageChanged;
use App\Exceptions\McpToolException;
use App\Events\LeadPriorityChanged;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Requests\Admin\BulkActionLeadRequest;
use App\Http\Requests\Admin\StoreNoteRequest;
use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Notes;
use App\Models\Pipeline;
use App\Models\PiplelineStages;
use App\Models\Tag;
use App\Models\User;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Mcp\Tools\Concerns\FetchesRemoteFiles;
use Illuminate\Support\Facades\DB;

class LeadTools
{
    use ActsAsAdmin, FetchesRemoteFiles;

    public function create(User $admin, array $args): array
    {
        $adminId = $admin->admin_id ?? $admin->id;

        $title = trim((string) ($args['title'] ?? ''));
        if ($title === '') {
            throw new McpToolException('title is required.');
        }

        $assignedTo = $admin->id;
        if (!empty($args['assigned_to'])) {
            $this->assertTenantUser($adminId, $args['assigned_to'], 'assigned_to');
            $assignedTo = (int) $args['assigned_to'];
        }

        $phone = trim((string) ($args['phone'] ?? ''));
        $email = trim((string) ($args['email'] ?? ''));

        // One lead per mobile number / email in a project (any pipeline).
        [$dup, $dupOn] = \App\Services\LeadDuplicateGuard::find((int) $adminId, array_filter([$phone]), array_filter([$email]));
        if ($dup) {
            throw new McpToolException((new \App\Exceptions\DuplicateLeadException($dup, $dupOn))->getMessage()
                . ' Use update_lead / change_leads_pipeline on lead_id ' . $dup->id . ' instead.');
        }

        $contact = null;
        if ($phone !== '') {
            $contact = Contact::where('admin_id', $adminId)
                ->whereHas('phones', fn ($q) => $q->where('phone', $phone))
                ->first();
        }
        if (!$contact && $email !== '') {
            $contact = Contact::where('admin_id', $adminId)
                ->whereHas('emails', fn ($q) => $q->where('email', $email))
                ->first();
        }

        $contactMatched = (bool) $contact;

        if (!$contact) {
            $contactName = trim((string) ($args['contact_name'] ?? ''));
            if ($contactName === '') {
                throw new McpToolException('contact_name is required when no existing contact matches the given phone/email.');
            }

            $contact = Contact::create([
                'name'       => $contactName,
                'admin_id'   => $adminId,
                'created_by' => $admin->id,
            ]);

            if ($phone !== '') {
                $contact->phones()->create(['phone' => $phone, 'type' => 'Other']);
            }
            if ($email !== '') {
                $contact->emails()->create(['email' => $email, 'type' => 'Other']);
            }
        }

        $priority = $args['priority'] ?? 'medium';
        if (!in_array($priority, Lead::PRIORITIES, true)) {
            throw new McpToolException('priority must be one of: ' . implode(', ', Lead::PRIORITIES) . '.');
        }

        [$pipelineId, $stageId] = $this->resolvePipelineAndStage($adminId, $args);

        // Same rule as the web lead form: the lead lands in a pipeline its
        // assignee is responsible for.
        [$pipelineId, $stageId] = $this->invoke(app(LeadController::class), 'resolvePipelineForAssignee', (int) $assignedTo, (int) $adminId, (int) $pipelineId, (int) $stageId);

        $lead = DB::transaction(function () use ($contact, $title, $pipelineId, $stageId, $args, $admin, $adminId, $contactMatched, $assignedTo, $priority) {
            $lead = Lead::create([
                'contact_id'  => $contact->id,
                'source_id'   => $contact->source_id,
                'title'       => $title,
                'assigned_to' => $assignedTo,
                'pipeline_id' => $pipelineId,
                'stage_id'    => $stageId,
                'status'      => 'open',
                'value'       => $args['value'] ?? 0,
                'priority'    => $priority,
                'admin_id'    => $adminId,
            ]);

            if (!empty($args['tags'])) {
                $lead->tags()->sync(Tag::where('admin_id', $adminId)
                    ->whereIn('name', array_filter((array) $args['tags']))
                    ->pluck('id')->all());
            }

            LeadHistory::create([
                'lead_id'     => $lead->id,
                'user_id'     => $admin->id,
                'action'      => 'created',
                'description' => 'Lead created via MCP' . ($contactMatched ? ' and linked to existing contact' : ''),
            ]);

            event(new LeadStageChanged($lead));

            if ($contactMatched) {
                $this->log($lead, $admin, 'contact_linked', 'Linked to existing contact: ' . $contact->name);
            }

            return $lead;
        });

        return [
            'lead_id'         => $lead->id,
            'title'           => $lead->title,
            'pipeline_id'     => $lead->pipeline_id,
            'stage_id'        => $lead->stage_id,
            'contact_id'      => $contact->id,
            'contact_matched' => $contactMatched,
        ];
    }

    public function createNote(User $admin, array $args): array
    {
        $adminId = $admin->admin_id ?? $admin->id;

        $leadId  = (int) ($args['lead_id'] ?? 0);
        $content = trim((string) ($args['content'] ?? ''));
        $fileUrl = trim((string) ($args['file_url'] ?? ''));

        if (!$leadId || ($content === '' && $fileUrl === '')) {
            throw new McpToolException('lead_id is required, with content and/or file_url.');
        }

        $lead = Lead::where('admin_id', $adminId)->find($leadId);
        if (!$lead) {
            throw new McpToolException("Lead {$leadId} was not found for this tenant.");
        }

        if ($fileUrl !== '') {
            return $this->createNoteWithFile($admin, $lead, $content, $fileUrl, $args['file_name'] ?? null);
        }

        $note = Notes::create([
            'lead_id'     => $lead->id,
            'pipeline_id' => $lead->pipeline_id,
            'created_by'  => $admin->id,
            'note'        => $content,
        ]);

        LeadHistory::create([
            'lead_id'     => $lead->id,
            'user_id'     => $admin->id,
            'action'      => 'note_added',
            'description' => $content,
            'meta'        => ['note_id' => $note->id],
        ]);

        return ['note_id' => $note->id, 'lead_id' => $lead->id];
    }

    /**
     * A note carrying a file goes through the composer's own storeNote, which
     * stores the file under public/lead-notes and puts its link on the timeline
     * entry, so it shows on the lead exactly like one attached in the panel.
     */
    private function createNoteWithFile(User $admin, Lead $lead, string $content, string $fileUrl, ?string $fileName): array
    {
        $file = $this->fetchAsUpload($fileUrl, 'file_url', 20480, $fileName);

        try {
            $response = $this->actingAs($admin, function () use ($lead, $content, $file) {
                $request = StoreNoteRequest::create("/leads/{$lead->id}/note", 'POST', ['type' => 'note', 'content' => $content], [], ['file' => $file]);
                $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

                return app(LeadController::class)->storeNote($request, $lead);
            });
        } finally {
            $this->discardUploads($file);
        }

        $data = json_decode($response->getContent(), true) ?: [];
        if ($response->getStatusCode() >= 400 || empty($data['success'])) {
            throw new McpToolException($data['message'] ?? 'Could not add the note.');
        }

        $entry = LeadHistory::where('lead_id', $lead->id)->where('action', 'note_added')->latest('id')->first();

        return [
            'note_id'   => $entry->meta['note_id'] ?? null,
            'lead_id'   => $lead->id,
            'file_name' => $entry->meta['file_name'] ?? null,
            'file_url'  => $entry->meta['file_url'] ?? null,
        ];
    }

    public function list(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $limit   = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $page    = max(1, (int) ($args['page'] ?? 1));

        $query = Lead::where('admin_id', $adminId)
            ->with(['contact.phones', 'contact.emails', 'stage', 'pipeline', 'assignee'])
            ->latest('id');

        foreach (['pipeline_id', 'stage_id', 'assigned_to'] as $col) {
            if (!empty($args[$col])) {
                $query->where($col, (int) $args[$col]);
            }
        }
        foreach (['status', 'priority'] as $col) {
            if (!empty($args[$col])) {
                $query->where($col, $args[$col]);
            }
        }

        $search = trim((string) ($args['search'] ?? ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('contact.phones', fn ($p) => $p->where('phone', 'like', "%{$search}%"))
                    ->orWhereHas('contact.emails', fn ($e) => $e->where('email', 'like', "%{$search}%"));
            });
        }

        $total = (clone $query)->count();
        $leads = $query->forPage($page, $limit)->get();

        return [
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
            'leads' => $leads->map(fn (Lead $l) => $this->summary($l))->values(),
        ];
    }

    public function get(User $admin, array $args): array
    {
        $lead = $this->ownedLead($admin, $args);
        $lead->load(['contact.phones', 'contact.emails', 'stage', 'pipeline', 'assignee', 'tags']);

        return $this->summary($lead) + [
            'tags'            => $lead->tags->pluck('name')->values(),
            'recent_notes'    => Notes::where('lead_id', $lead->id)->latest('id')->limit(10)
                ->get(['id', 'note', 'created_by', 'created_at'])->values(),
            'recent_activity' => LeadHistory::where('lead_id', $lead->id)->latest('id')->limit(15)
                ->get(['action', 'description', 'created_at'])->values(),
        ];
    }

    public function update(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $lead    = $this->ownedLead($admin, $args);

        $data = [];
        if (array_key_exists('title', $args)) {
            $title = trim((string) $args['title']);
            if ($title === '') {
                throw new McpToolException('title cannot be empty.');
            }
            $data['title'] = $title;
        }
        if (array_key_exists('value', $args)) {
            if (!is_numeric($args['value']) || $args['value'] < 0) {
                throw new McpToolException('value must be a number, 0 or greater.');
            }
            $data['value'] = $args['value'];
        }
        if (array_key_exists('status', $args)) {
            if (!in_array($args['status'], ['open', 'won', 'lost'], true)) {
                throw new McpToolException('status must be open, won or lost.');
            }
            $data['status'] = $args['status'];
        }
        if (array_key_exists('priority', $args)) {
            if (!in_array($args['priority'], Lead::PRIORITIES, true)) {
                throw new McpToolException('priority must be one of: ' . implode(', ', Lead::PRIORITIES) . '.');
            }
            $data['priority'] = $args['priority'];
        }
        if (!empty($args['assigned_to'])) {
            $this->assertTenantUser($adminId, $args['assigned_to'], 'assigned_to');
            $data['assigned_to'] = (int) $args['assigned_to'];
        }

        if (empty($data) && !array_key_exists('tags', $args)) {
            throw new McpToolException('Nothing to update — pass at least one of title, value, status, priority, assigned_to, tags.');
        }

        $old = $lead->only(['title', 'stage_id', 'assigned_to', 'value', 'status', 'priority', 'pipeline_id']);

        DB::transaction(function () use ($lead, $data, $old, $admin, $adminId, $args) {
            // Same rule as the web edit form: a lead must live in a pipeline
            // where its new assignee is responsible.
            if (!empty($data['assigned_to']) && (int) $data['assigned_to'] !== (int) $lead->assigned_to) {
                [$pipelineId, $stageId] = $this->invoke(
                    app(LeadController::class),
                    'resolvePipelineForAssignee',
                    (int) $data['assigned_to'],
                    $adminId,
                    $lead->pipeline_id ? (int) $lead->pipeline_id : null,
                    $lead->stage_id ? (int) $lead->stage_id : null
                );
                if ($pipelineId !== $lead->pipeline_id) {
                    $data['pipeline_id'] = $pipelineId;
                    $data['stage_id']    = $stageId;
                }
            }

            $lead->update($data);
            $lead->refresh();

            if ($old['pipeline_id'] != $lead->pipeline_id) {
                $this->log($lead, $admin, 'pipeline_changed', 'Lead moved to pipeline of responsible user: ' . ($lead->assignee->name ?? 'Unassigned'), ['from' => $old['pipeline_id'], 'to' => $lead->pipeline_id]);
            }
            if ($old['priority'] != $lead->priority) {
                event(new LeadPriorityChanged($lead, $old['priority']));
            }
            if ($old['stage_id'] != $lead->stage_id) {
                $this->log($lead, $admin, 'stage_changed', 'Stage changed to: ' . ($lead->stage->name ?? $lead->stage_id), ['from' => $old['stage_id'], 'to' => $lead->stage_id]);
                event(new LeadStageChanged($lead));
            }
            if ($old['status'] != $lead->status) {
                $this->log($lead, $admin, 'status_changed', 'Status changed to: ' . strtoupper($lead->status), ['from' => $old['status'], 'to' => $lead->status]);
                if (in_array($lead->status, ['won', 'lost'], true)) {
                    Followup::where('lead_id', $lead->id)
                        ->whereIn('status', ['pending', 'in_progress', 'missed'])
                        ->update(['status' => 'completed', 'completed_at' => now()]);
                }
            }
            if ($old['value'] != $lead->value) {
                $this->log($lead, $admin, 'value_changed', 'Sale value changed to ₹' . number_format($lead->value, 2), ['from' => $old['value'], 'to' => $lead->value]);
            }
            if ($old['title'] != $lead->title) {
                $this->log($lead, $admin, 'title_changed', 'Title changed to: ' . $lead->title);
            }

            if (array_key_exists('tags', $args)) {
                $tagIds = Tag::where('admin_id', $adminId)
                    ->whereIn('name', array_filter((array) $args['tags']))
                    ->pluck('id')->all();
                $lead->tags()->sync($tagIds);
            }
        });

        return $this->get($admin, ['lead_id' => $lead->id]);
    }

    /**
     * Move a lead to another stage. A stage in a different pipeline is allowed
     * and moves the lead across pipelines too.
     */
    public function transferStage(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);
        $lead    = $this->ownedLead($admin, $args);

        if (empty($args['stage_id'])) {
            throw new McpToolException('stage_id is required. Use list_pipelines to find it.');
        }

        $stage = $this->ownedStage($adminId, $args['stage_id']);

        $oldStageId    = $lead->stage_id;
        $oldPipelineId = $lead->pipeline_id;

        if ((int) $oldStageId === $stage->id) {
            return ['lead_id' => $lead->id, 'changed' => false, 'stage_id' => $stage->id, 'pipeline_id' => $lead->pipeline_id];
        }

        $oldStage = PiplelineStages::find($oldStageId);

        DB::transaction(function () use ($lead, $stage, $admin, $oldStageId, $oldStage, $oldPipelineId) {
            $lead->update(['stage_id' => $stage->id, 'pipeline_id' => $stage->pipeline_id]);

            $this->log($lead, $admin, 'stage_changed', 'Stage changed to: ' . $stage->name, [
                'from'      => $oldStageId,
                'from_name' => $oldStage?->name,
                'to'        => $stage->id,
            ]);

            if ($oldPipelineId != $stage->pipeline_id) {
                $this->log($lead, $admin, 'pipeline_changed', 'Lead moved to pipeline: ' . ($stage->pipeline->name ?? $stage->pipeline_id), ['from' => $oldPipelineId, 'to' => $stage->pipeline_id]);
            }

            event(new LeadStageChanged($lead->refresh()));
        });

        return [
            'lead_id'     => $lead->id,
            'changed'     => true,
            'from_stage'  => ['id' => $oldStageId, 'name' => $oldStage?->name],
            'stage_id'    => $stage->id,
            'stage_name'  => $stage->name,
            'pipeline_id' => $stage->pipeline_id,
        ];
    }

    /**
     * Move many leads into one pipeline + stage, optionally handing them to a
     * user: the pipeline list's bulk "Change Pipeline". Runs the controller's
     * own bulkAction() as the admin, so the MCP and the UI cannot drift.
     */
    public function changePipeline(User $admin, array $args): array
    {
        $adminId = $this->adminIdOf($admin);

        $leadIds = array_values(array_unique(array_filter(array_map('intval', (array) ($args['lead_ids'] ?? [])))));
        if (!$leadIds) {
            throw new McpToolException('lead_ids is required: one or more lead ids (from list_leads or find_contact).');
        }

        if (empty($args['pipeline_id']) || empty($args['stage_id'])) {
            throw new McpToolException('pipeline_id and stage_id are required. Use list_pipelines to find them.');
        }

        $pipeline = $this->ownedPipeline($adminId, $args['pipeline_id']);
        $stage    = $this->ownedStage($adminId, $args['stage_id']);
        if ((int) $stage->pipeline_id !== $pipeline->id) {
            throw new McpToolException("stage_id {$stage->id} is not a stage of pipeline {$pipeline->id}. Use list_pipelines.");
        }

        $assignTo = null;
        if (!empty($args['assigned_to'])) {
            $this->assertTenantUser($adminId, $args['assigned_to'], 'assigned_to');
            $assignTo = (int) $args['assigned_to'];
        }

        $found = Lead::where('admin_id', $adminId)->whereIn('id', $leadIds)->pluck('id')->all();
        if (!$found) {
            throw new McpToolException('None of the lead_ids were found for this tenant.');
        }

        $response = $this->actingAs($admin, function () use ($found, $pipeline, $stage, $assignTo) {
            $request = BulkActionLeadRequest::create('/internal/mcp-bulk-leads', 'POST', [
                'action'      => 'change_pipeline',
                'lead_ids'    => implode(',', $found),
                'pipeline_id' => $pipeline->id,
                'stage_id'    => $stage->id,
                'assigned_to' => $assignTo,
            ]);
            $request->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

            return app(LeadController::class)->bulkAction($request);
        });

        $data = json_decode($response->getContent(), true);
        if ($response->getStatusCode() >= 400) {
            throw new McpToolException($data['message'] ?? 'Could not move the leads.');
        }

        return [
            'moved'       => count($found),
            'pipeline'    => ['id' => $pipeline->id, 'name' => $pipeline->name],
            'stage'       => ['id' => $stage->id, 'name' => $stage->name],
            'assigned_to' => $assignTo ? ['id' => $assignTo, 'name' => User::whereKey($assignTo)->value('name')] : 'unchanged',
            'not_found'   => array_values(array_diff($leadIds, $found)),
        ];
    }

    private function ownedLead(User $admin, array $args): Lead
    {
        $leadId = (int) ($args['lead_id'] ?? 0);
        if (!$leadId) {
            throw new McpToolException('lead_id is required.');
        }

        return Lead::where('admin_id', $this->adminIdOf($admin))->find($leadId)
            ?? throw new McpToolException("Lead {$leadId} was not found for this tenant.");
    }

    /** The lead block of list_leads / get_lead. Public so get_leads_batch returns the very same shape. */
    public function summary(Lead $l): array
    {
        return [
            'id'          => $l->id,
            'title'       => $l->title,
            'status'      => $l->status,
            'priority'    => $l->priority,
            // false: a person made this lead read-only for AI — read, summarise and update the CRM, but do not write
            // or send customer messages yourself (a person's own text goes with human_confirmed: true).
            'ai_enabled'  => (bool) ($l->ai_enabled ?? true),
            'value'       => $l->value,
            'pipeline'    => ['id' => $l->pipeline_id, 'name' => $l->pipeline?->name],
            'stage'       => ['id' => $l->stage_id, 'name' => $l->stage?->name],
            'assigned_to' => ['id' => $l->assigned_to, 'name' => $l->assignee?->name],
            'contact'     => $l->contact ? [
                'id'     => $l->contact->id,
                'name'   => $l->contact->name,
                'phones' => $l->contact->phones->pluck('phone')->values(),
                'emails' => $l->contact->emails->pluck('email')->values(),
            ] : null,
            'created_at'  => $l->created_at?->toDateTimeString(),
        ];
    }

    private function log(Lead $lead, User $admin, string $action, string $description, array $meta = []): void
    {
        LeadHistory::create([
            'lead_id'     => $lead->id,
            'user_id'     => $admin->id,
            'action'      => $action,
            'description' => $description,
            'meta'        => $meta ?: null,
        ]);
    }

    /**
     * @return array{0:int,1:int} [pipeline_id, stage_id]
     */
    private function resolvePipelineAndStage(int $adminId, array $args): array
    {
        $pipelineId = isset($args['pipeline_id']) ? (int) $args['pipeline_id'] : null;
        $stageId    = isset($args['stage_id']) ? (int) $args['stage_id'] : null;

        if ($pipelineId) {
            $pipeline = Pipeline::where('admin_id', $adminId)->find($pipelineId);
            if (!$pipeline) {
                throw new McpToolException("pipeline_id {$pipelineId} was not found for this tenant.");
            }
        } else {
            $pipeline = Pipeline::where('admin_id', $adminId)->where('is_master', true)->first();
            if (!$pipeline) {
                throw new McpToolException('No master pipeline is configured for this tenant.');
            }
            $pipelineId = $pipeline->id;
        }

        if ($stageId) {
            $stage = PiplelineStages::where('pipeline_id', $pipelineId)->find($stageId);
            if (!$stage) {
                throw new McpToolException("stage_id {$stageId} does not belong to pipeline {$pipelineId}.");
            }
        } else {
            $stage = PiplelineStages::where('pipeline_id', $pipelineId)->orderBy('position')->first();
            if (!$stage) {
                throw new McpToolException("Pipeline {$pipelineId} has no stages.");
            }
            $stageId = $stage->id;
        }

        return [$pipelineId, $stageId];
    }
}
