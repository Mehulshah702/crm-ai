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
                'description' => 'Is AI switched on for a lead? When ai_enabled is false a person has made this lead read-only for AI: you may read it, summarise it, answer questions about it and update the CRM (notes, follow-ups, stage, fields), but you may NOT write or send customer messages yourself. A WhatsApp message to it goes through only when a person dictated the exact text, with human_confirmed: true on the send tool. Deleting such a lead is refused. Check this before acting on a lead.',
                'schema' => ['type' => 'object', 'properties' => ['lead_id' => $int('The lead.')], 'required' => ['lead_id']],
                'handler' => fn (User $admin, array $args) => $this->present($this->lead($admin, $args)),
            ],
            'set_lead_ai' => [
                'description' => 'Switch AI OFF for one lead (same as the AI toggle in the lead panel). Only do this when a person asks for it. Switching AI back ON is refused here: only a person can do that, with the toggle in the lead panel.',
                'schema' => ['type' => 'object', 'properties' => [
                    'lead_id' => $int('The lead.'),
                    'enabled' => ['type' => 'boolean', 'description' => 'false = AI off. true is refused (use the AI toggle in the lead panel).'],
                ], 'required' => ['lead_id', 'enabled']],
                'handler' => function (User $admin, array $args) {
                    $lead = $this->lead($admin, $args);
                    if ((bool) $args['enabled']) {
                        throw new McpToolException('Only a person can switch AI back on: use the AI toggle in the lead panel. An AI agent may not re-enable itself.');
                    }
                    LeadAi::set($lead, false, $admin->id);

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
