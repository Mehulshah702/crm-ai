<?php

namespace App\BulkGate\Changes;

use App\BulkGate\Flags;
use App\Models\Lead;

/** lead.created / updated / stage_changed / assigned / status_changed / deleted. */
class LeadChanges
{
    public function created(Lead $lead): void
    {
        // Same rule as v1: a Data Source contact opened as a lead is not a sales lead yet;
        // moving it into a pipeline is reported as lead.stage_changed.
        if (Observers::off() || $lead->isDatasource()) {
            return;
        }
        $id = (int) $lead->id;
        ChangeLog::record((int) $lead->admin_id, 'lead.created', 'lead', $id, $id,
            fn () => ['lead' => PayloadV2::lead($lead)],
            fn () => ($fresh = Lead::withoutGlobalScopes()->find($id)) ? ['lead' => PayloadV2::lead($fresh)] : null);
    }

    public function updated(Lead $lead): void
    {
        if (Observers::off()) {
            return;
        }
        $fields = Observers::changedFields($lead);
        $company = (int) $lead->admin_id;
        if ($fields === [] || ! Flags::changeLog($company)) {
            return;
        }

        $id = (int) $lead->id;
        $stageMoved = in_array('stage_id', $fields, true) || in_array('pipeline_id', $fields, true);
        $prevStage = $stageMoved && $lead->getOriginal('stage_id') ? (int) $lead->getOriginal('stage_id') : null;
        $prevPipeline = $stageMoved && $lead->getOriginal('pipeline_id') ? (int) $lead->getOriginal('pipeline_id') : null;
        $leadData = PayloadV2::lead($lead, $prevStage, $prevPipeline);   // built once, shared by every event below

        if ($stageMoved) {
            ChangeLog::record($company, 'lead.stage_changed', 'lead', $id, $id, [
                'lead' => $leadData,
                'previous' => PayloadV2::previous($lead, ['pipeline_id', 'stage_id']),
            ]);
        }

        if (in_array('assigned_to', $fields, true)) {
            $prev = $lead->getOriginal('assigned_to');
            ChangeLog::record($company, 'lead.assigned', 'lead', $id, $id, [
                'lead' => $leadData,
                'previous' => ['assigned_to' => PayloadV2::userRef($prev ? (int) $prev : null)],
            ]);
        }

        if (in_array('status', $fields, true)) {
            $from = (string) $lead->getOriginal('status');
            $to = (string) $lead->status;
            ChangeLog::record($company, 'lead.status_changed', 'lead', $id, $id, [
                'lead' => $leadData,
                'previous' => ['status' => $from],
                'transition' => in_array($to, ['won', 'lost'], true) ? $to : (in_array($from, ['won', 'lost'], true) ? 'reopened' : $to),
            ]);
        }

        // Always, so one subscription to lead.updated sees every change (UI edits included).
        ChangeLog::record($company, 'lead.updated', 'lead', $id, $id, [
            'lead' => $leadData,
            'changed_fields' => $fields,
            'previous' => PayloadV2::previous($lead, $fields),
        ]);
    }

    public function deleted(Lead $lead): void
    {
        // A force-delete of a lead already soft-deleted fires "deleted" a second time.
        if (Observers::off() || ($lead->isForceDeleting() && $lead->getOriginal('deleted_at') !== null)) {
            return;
        }
        $id = (int) $lead->id;
        ChangeLog::record((int) $lead->admin_id, 'lead.deleted', 'lead', $id, $id, fn () => [
            'lead' => PayloadV2::lead($lead),
            'permanent' => $lead->isForceDeleting(),
        ]);
    }
}
