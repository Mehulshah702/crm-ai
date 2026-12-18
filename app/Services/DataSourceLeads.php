<?php

namespace App\Services;

use App\Events\ContactDatasourceStageChanged;
use App\Events\LeadStageChanged;
use App\Models\Contact;
use App\Models\DataSourcePipeline;
use App\Models\DataSourceStage;
use App\Models\Lead;
use App\Models\LeadHistory;
use App\Models\Pipeline;
use App\Models\PiplelineStages;

/**
 * Data Source contacts as real leads.
 *
 * Each Data Source pipeline has a hidden mirror Pipeline (pipelines.datasource_pipeline_id)
 * with one mirror stage per Data Source stage (pipleline_stages.datasource_stage_id).
 * Opening a Data Source contact gives it a Lead in the mirror pipeline, at the mirror of
 * its Data Source stage — so notes, WhatsApp, reminders, orders, reports, calls and the
 * timeline all work exactly as for any other lead. Converting the contact moves that
 * same lead to the chosen sales pipeline, keeping its history.
 */
class DataSourceLeads
{
    /** The mirror pipeline of a Data Source pipeline, created / brought up to date. */
    public static function mirror(DataSourcePipeline $ds): Pipeline
    {
        $pipeline = Pipeline::withoutGlobalScope(Pipeline::DATASOURCE_SCOPE)
            ->where('datasource_pipeline_id', $ds->id)
            ->first();

        if (! $pipeline) {
            $pipeline = Pipeline::withoutGlobalScope(Pipeline::DATASOURCE_SCOPE)->create([
                'name' => 'Data Source · '.$ds->name,
                'is_master' => false,
                'datasource_pipeline_id' => $ds->id,
                'admin_id' => $ds->admin_id,
                'created_by' => $ds->created_by ?: $ds->admin_id,
            ]);
        } elseif ($pipeline->name !== 'Data Source · '.$ds->name) {
            $pipeline->update(['name' => 'Data Source · '.$ds->name]);
        }

        // One mirror stage per Data Source stage (names and order follow the Data Source).
        $existing = PiplelineStages::where('pipeline_id', $pipeline->id)->get()->keyBy('datasource_stage_id');
        foreach ($ds->stages as $stage) {
            $mirror = $existing->get($stage->id);
            if (! $mirror) {
                PiplelineStages::create([
                    'pipeline_id' => $pipeline->id,
                    'datasource_stage_id' => $stage->id,
                    'name' => $stage->name,
                    'position' => $stage->position,
                ]);
            } elseif ($mirror->name !== $stage->name || (int) $mirror->position !== (int) $stage->position) {
                $mirror->update(['name' => $stage->name, 'position' => $stage->position]);
            }
        }

        return $pipeline->load(['stages' => fn ($q) => $q->orderBy('position')]);
    }

    public static function mirrorStage(DataSourceStage $stage): PiplelineStages
    {
        $pipeline = self::mirror($stage->pipeline);

        return PiplelineStages::where('pipeline_id', $pipeline->id)->where('datasource_stage_id', $stage->id)->firstOrFail();
    }

    /** Ids of every mirror pipeline of a workspace. */
    public static function mirrorPipelineIds(int $adminId): array
    {
        return Pipeline::withoutGlobalScope(Pipeline::DATASOURCE_SCOPE)
            ->where('admin_id', $adminId)
            ->whereNotNull('datasource_pipeline_id')
            ->pluck('id')
            ->all();
    }

    /** The contact's Data Source lead, if it has one. */
    public static function existingLead(Contact $contact): ?Lead
    {
        return Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)
            ->where('contact_id', $contact->id)
            ->whereIn('pipeline_id', self::mirrorPipelineIds((int) $contact->admin_id))
            ->latest('id')
            ->first();
    }

    /**
     * The lead to open for a Data Source contact.
     *
     * @return array{0: Lead, 1: bool} the lead, and whether it is an existing lead
     *                                 elsewhere (the contact's number/email is already a lead)
     */
    public static function leadFor(Contact $contact, ?int $userId = null): array
    {
        if ($lead = self::existingLead($contact)) {
            self::placeAtContactStage($lead, $contact);

            return [$lead, false];
        }

        // Same mobile number / email already a lead somewhere in the project: open that one.
        [$dup] = LeadDuplicateGuard::findForContact((int) $contact->admin_id, (int) $contact->id);
        if ($dup) {
            return [$dup, true];
        }

        $dsStage = $contact->datasource_stage_id ? DataSourceStage::with('pipeline')->find($contact->datasource_stage_id) : null;
        abort_unless($dsStage && $dsStage->pipeline, 404, 'This contact is not in a Data Source stage.');
        $stage = self::mirrorStage($dsStage);

        $lead = Lead::create([
            'contact_id' => $contact->id,
            'source_id' => $contact->source_id,
            'title' => $contact->name ?: ('Contact #'.$contact->id),
            'assigned_to' => $userId ?: $contact->admin_id,
            'pipeline_id' => $stage->pipeline_id,
            'stage_id' => $stage->id,
            'status' => 'open',
            'admin_id' => $contact->admin_id,
        ]);

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => $userId,
            'action' => 'created',
            'description' => 'Lead opened in Data Source ('.$dsStage->pipeline->name.' › '.$dsStage->name.')',
        ]);

        return [$lead, false];
    }

    /** The contact was moved on the Data Source board: move its lead along. */
    public static function placeAtContactStage(Lead $lead, Contact $contact): void
    {
        if (! $contact->datasource_stage_id) {
            return;
        }
        $current = PiplelineStages::find($lead->stage_id);
        if (! $current || ! $current->datasource_stage_id || (int) $current->datasource_stage_id === (int) $contact->datasource_stage_id) {
            return;   // not a Data Source lead, or already there
        }
        $dsStage = DataSourceStage::with('pipeline')->find($contact->datasource_stage_id);
        if (! $dsStage) {
            return;
        }
        $target = self::mirrorStage($dsStage);
        $lead->stage_id = $target->id;
        $lead->pipeline_id = $target->pipeline_id;
        $lead->saveQuietly();

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => auth()->id(),
            'action' => 'stage_changed',
            'description' => 'Stage changed to: '.$target->name.' (Data Source)',
            'meta' => ['from' => $current->id, 'to' => $target->id],
        ]);
    }

    /**
     * Lead::deleted hook: a deleted lead stays deleted.
     *
     * The Data Source board lists every contact in a Data Source stage that has
     * no lead, so deleting a contact's only lead used to put the contact straight
     * back on the board (and from there it was opened or converted again as if it
     * were new). Once the contact has no lead left, it leaves the Data Source.
     * A new enquiry from the same person still comes in as a new card.
     */
    public static function leadDeleted(Lead $lead): void
    {
        $contact = $lead->contact_id ? Contact::find($lead->contact_id) : null;
        if (! $contact || ! $contact->datasource_stage_id) {
            return;
        }

        $stillHasLead = Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)
            ->where('contact_id', $contact->id)
            ->exists();
        if ($stillHasLead) {
            return;
        }

        $dsStage = DataSourceStage::with('pipeline')->find($contact->datasource_stage_id);
        $contact->datasource_stage_id = null;
        $contact->saveQuietly();

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => auth()->id(),
            'action' => 'datasource_removed',
            'description' => 'Lead deleted: contact removed from Data Source'
                .($dsStage && $dsStage->pipeline ? ' ('.$dsStage->pipeline->name.' › '.$dsStage->name.')' : '')
                .' so it does not come back as a new lead',
        ]);
    }

    /** Lead::updated hook: a Data Source lead moved stage in the lead panel → move the contact. */
    public static function syncContactStage(Lead $lead): void
    {
        $stage = PiplelineStages::find($lead->stage_id);
        if (! $stage || ! $stage->datasource_stage_id) {
            return;
        }
        $contact = Contact::find($lead->contact_id);
        if ($contact && (int) $contact->datasource_stage_id !== (int) $stage->datasource_stage_id) {
            $contact->datasource_stage_id = $stage->datasource_stage_id;
            $contact->saveQuietly();
            // Same automations as moving the card on the Data Source board.
            event(new ContactDatasourceStageChanged($contact));
        }
    }

    /**
     * The Data Source stage is connected to a sales pipeline stage: make the
     * contact its webhook / Google Sheet just brought in a lead there.
     *
     * Returns the new lead, or null when the stage is not connected, its target
     * stage no longer exists, or the contact's mobile number / email is already
     * a lead in the project (the contact then stays on the Data Source board).
     */
    public static function sendToConnectedStage(Contact $contact, DataSourceStage $dsStage, string $via): ?Lead
    {
        if (! $dsStage->target_pipeline_id || ! $dsStage->target_stage_id) {
            return null;
        }

        $adminId = (int) $contact->admin_id;
        $pipeline = Pipeline::where('admin_id', $adminId)->find($dsStage->target_pipeline_id);
        $stage = $pipeline ? PiplelineStages::where('pipeline_id', $pipeline->id)->find($dsStage->target_stage_id) : null;
        if (! $pipeline || ! $stage) {
            return null;   // pipeline or stage deleted since it was connected
        }

        if ($contact->leads()->exists()) {
            return null;
        }

        $responsibleId = $pipeline->responsibleUsers()->first()?->id ?? $pipeline->admin_id;

        [$lead, $created] = LeadDuplicateGuard::createOrExisting([
            'contact_id' => $contact->id,
            'source_id' => $contact->source_id,
            'title' => $contact->name ?: ('Contact #'.$contact->id),
            'assigned_to' => $responsibleId,
            'pipeline_id' => $pipeline->id,
            'stage_id' => $stage->id,
            'status' => 'open',
            'admin_id' => $adminId,
        ]);
        if (! $created) {
            return null;
        }

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => null,
            'action' => 'created',
            'description' => 'Lead created from Data Source ('.$via.': '.$dsStage->name.' → '.$pipeline->name.' › '.$stage->name.')',
        ]);

        event(new LeadStageChanged($lead));

        return $lead;
    }

    /**
     * Convert: the contact's Data Source lead (if any) moves to $pipelineId / $stageId,
     * keeping its whole history. Returns null when the contact has no Data Source lead,
     * so the caller creates a fresh lead as before.
     */
    public static function convert(Contact $contact, int $pipelineId, int $stageId, ?string $title, ?int $assignedTo): ?Lead
    {
        $lead = self::existingLead($contact);
        if (! $lead) {
            return null;
        }

        $pipeline = Pipeline::find($pipelineId);
        $stage = PiplelineStages::where('pipeline_id', $pipelineId)->find($stageId);
        abort_unless($pipeline && $stage, 422, 'Choose a stage of the selected pipeline.');

        $oldStage = $lead->stage_id;
        $lead->update(array_filter([
            'title' => $title,
            'assigned_to' => $assignedTo,
            'pipeline_id' => $pipeline->id,
            'stage_id' => $stage->id,
            'status' => 'open',
        ], fn ($v) => $v !== null && $v !== ''));

        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => auth()->id(),
            'action' => 'pipeline_changed',
            'description' => 'Lead converted from Data Source to pipeline: '.$pipeline->name,
            'meta' => ['to' => $pipeline->id],
        ]);
        LeadHistory::create([
            'lead_id' => $lead->id,
            'user_id' => auth()->id(),
            'action' => 'stage_changed',
            'description' => 'Stage changed to: '.$stage->name,
            'meta' => ['from' => $oldStage, 'to' => $stage->id],
        ]);

        event(new LeadStageChanged($lead));

        return $lead;
    }
}
