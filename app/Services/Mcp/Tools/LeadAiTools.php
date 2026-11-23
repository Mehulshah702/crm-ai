<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Models\Lead;
use App\Models\User;
use App\Services\LeadAi;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;

/** The per-lead AI switch (the "AI" toggle in the lead panel). */
class LeadAiTools implements ToolModule
{
    use ActsAsAdmin;

    public function tools(): array
    {
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];

        return [
            'get_lead_ai' => [
                'description' => 'Is AI switched on for a lead? When ai_enabled is false a person has taken this lead over: do not message it, write notes or change it (such calls are refused). Check this before acting on a lead.',
                'schema' => ['type' => 'object', 'properties' => ['lead_id' => $int('The lead.')], 'required' => ['lead_id']],
                'handler' => fn (User $admin, array $args) => $this->present($this->lead($admin, $args)),
            ],
            'set_lead_ai' => [
                'description' => 'Switch AI on or off for one lead (same as the AI toggle in the lead panel). Only do this when a person asks for it.',
                'schema' => ['type' => 'object', 'properties' => [
                    'lead_id' => $int('The lead.'),
                    'enabled' => ['type' => 'boolean', 'description' => 'true = AI on, false = AI off.'],
                ], 'required' => ['lead_id', 'enabled']],
                'handler' => function (User $admin, array $args) {
                    $lead = $this->lead($admin, $args);
                    LeadAi::set($lead, (bool) $args['enabled'], $admin->id);

                    return $this->present($lead->fresh());
                },
            ],
        ];
    }

    private function lead(User $admin, array $args): Lead
    {
        $lead = Lead::withoutGlobalScope(Lead::DATASOURCE_SCOPE)
            ->where('admin_id', $this->adminIdOf($admin))
            ->find((int) ($args['lead_id'] ?? 0));

        return $lead ?? throw new McpToolException('No lead with that lead_id in this workspace.');
    }

    private function present(Lead $lead): array
    {
        return [
            'lead_id' => $lead->id,
            'title' => $lead->title,
            'ai_enabled' => (bool) $lead->ai_enabled,
            'changed_at' => optional($lead->ai_changed_at)->toIso8601String(),
        ];
    }
}
