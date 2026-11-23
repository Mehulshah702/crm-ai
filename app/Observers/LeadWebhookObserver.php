<?php

namespace App\Observers;

use App\Models\Lead;
use App\Services\Webhooks\WebhookPayload;

class LeadWebhookObserver extends WebhookObserver
{
    public function created(Lead $lead): void
    {
        // A Data Source contact opened as a lead is not a sales lead yet; its
        // conversion to a pipeline is reported as lead.stage_changed.
        if ($lead->isDatasource()) {
            return;
        }
        $this->webhooks->dispatch((int) $lead->admin_id, 'lead.created', $lead);
    }

    public function updated(Lead $lead): void
    {
        $changes = $this->changes($lead);

        if ($changes === []) {
            return;
        }

        $adminId = (int) $lead->admin_id;

        if (isset($changes['stage_id']) || isset($changes['pipeline_id'])) {
            $this->webhooks->dispatch($adminId, 'lead.stage_changed', $lead, [
                'previous' => [
                    'pipeline' => WebhookPayload::pipelineRef($lead->getOriginal('pipeline_id')),
                    'stage' => WebhookPayload::stageRef($lead->getOriginal('stage_id')),
                ],
            ]);
        }

        if (isset($changes['assigned_to'])) {
            $this->webhooks->dispatch($adminId, 'lead.assigned', $lead, [
                'previous' => ['assigned_to' => WebhookPayload::userRef($lead->getOriginal('assigned_to'))],
            ]);
        }

        if (isset($changes['priority'])) {
            $this->webhooks->dispatch($adminId, 'lead.priority_changed', $lead, [
                'previous' => ['priority' => $lead->getOriginal('priority')],
            ]);
        }

        // Always, so one subscription to lead.updated sees every change.
        $this->webhooks->dispatch($adminId, 'lead.updated', $lead, ['changes' => $changes]);
    }

    public function deleted(Lead $lead): void
    {
        if ($this->isSecondDelete($lead)) {
            return;
        }

        $this->webhooks->dispatch((int) $lead->admin_id, 'lead.deleted', $lead);
    }
}
