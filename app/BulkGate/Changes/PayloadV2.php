<?php

namespace App\BulkGate\Changes;

use App\Models\Contact;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Notes;
use App\Services\Webhooks\WebhookPayload;
use Illuminate\Database\Eloquent\Model;

/**
 * The "data" part of change-log / webhooks v2 events: the FULL record, plus the
 * lead id on everything that belongs to a lead. Built on the legacy WebhookPayload
 * builders, so a v2 lead has every field a v1 lead has, and more.
 */
class PayloadV2
{
    /** @param  int|null  $previousStageId  for lead.stage_changed: where the lead was */
    public static function lead(Lead $lead, ?int $previousStageId = null, ?int $previousPipelineId = null): array
    {
        $copy = self::fresh($lead);
        $data = WebhookPayload::lead($copy);
        $data['previous_stage'] = $previousStageId ? WebhookPayload::stageRef($previousStageId) : null;
        if ($previousPipelineId) {
            $data['previous_pipeline'] = WebhookPayload::pipelineRef($previousPipelineId);
        }
        $data['deleted_at'] = optional($lead->deleted_at)->toIso8601String();

        return $data;
    }

    public static function contact(Contact $contact): array
    {
        $data = WebhookPayload::contact(self::fresh($contact));
        $data['deleted_at'] = optional($contact->deleted_at)->toIso8601String();

        return $data;
    }

    public static function note(Notes $note): array
    {
        $copy = self::fresh($note);
        $data = WebhookPayload::note($copy);

        return $data + [
            'lead_id' => $note->lead_id ? (int) $note->lead_id : null,
            'contact_id' => $note->contact_id ? (int) $note->contact_id : null,
            'pipeline_id' => $note->pipeline_id ? (int) $note->pipeline_id : null,
            'updated_at' => optional($note->updated_at)->toIso8601String(),
        ];
    }

    public static function followup(Followup $followup): array
    {
        $copy = self::fresh($followup);
        $data = WebhookPayload::followup($copy);

        return $data + [
            'lead_id' => $followup->lead_id ? (int) $followup->lead_id : null,
            'source' => $followup->source,
            'is_manual' => (bool) $followup->is_manual,
            'attempt_no' => $followup->attempt_no,
            'assigned_to' => WebhookPayload::userRef($followup->assigned_to ? (int) $followup->assigned_to : null),
            'assigned_by' => WebhookPayload::userRef($followup->assigned_by ? (int) $followup->assigned_by : null),
            'parent_followup_id' => $followup->parent_followup_id ? (int) $followup->parent_followup_id : null,
            'link' => $followup->link,
            'updated_at' => optional($followup->updated_at)->toIso8601String(),
        ];
    }

    /** {field: old value} for the given columns, read while the model still remembers them. */
    public static function previous(Model $model, array $fields): array
    {
        $out = [];
        foreach ($fields as $f) {
            $out[$f] = $model->getOriginal($f);
        }

        return $out;
    }

    public static function userRef(?int $id): ?array
    {
        return $id ? WebhookPayload::userRef($id) : null;
    }

    /** A copy without loaded relations, so nothing loaded here sticks to the caller's model. */
    private static function fresh(Model $model): Model
    {
        return (clone $model)->setRelations([]);
    }
}
