<?php

namespace App\BulkGate\Mcp;

use App\BulkGate\Leads\LeadBatch;
use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;

/** get_leads_batch: up to 100 leads with their contact, notes, messages and follow-ups in one call. */
class LeadBatchTools implements ToolModule
{
    public function tools(): array
    {
        return [
            'get_leads_batch' => [
                'description' => 'Read up to '.LeadBatch::MAX_IDS.' leads in one call instead of calling get_lead for each. For every lead found: lead (same fields as get_lead, plus tags), '
                    .'contact (full card), notes (newest first), last_messages (WhatsApp Lite and WhatsApp messages, newest first) and followups (open ones first, then the latest). '
                    .'Leave out what you do not need with "include". Ids that are not leads of this account (or were deleted) come back in missing_ids. '
                    .'Leads come back in the order you asked for them.',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'lead_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => LeadBatch::MAX_IDS, 'description' => '1 to '.LeadBatch::MAX_IDS.' lead ids.'],
                        'include' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => LeadBatch::INCLUDES], 'description' => 'Parts to add to each lead (default: all of notes, chats, followups, contact). "chats" fills last_messages.'],
                        'per_lead_limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => LeadBatch::MAX_PER_LEAD, 'description' => 'Most notes / messages / follow-ups per lead (default '.LeadBatch::DEFAULT_PER_LEAD.').'],
                    ],
                    'required' => ['lead_ids'],
                    'additionalProperties' => false,
                ],
                'handler' => function (User $admin, array $args) {
                    $ids = $args['lead_ids'] ?? null;
                    if (! is_array($ids) || $ids === []) {
                        throw new McpToolException('lead_ids must be a list of 1 to '.LeadBatch::MAX_IDS.' lead ids.');
                    }
                    if (count($ids) > LeadBatch::MAX_IDS) {
                        throw new McpToolException('At most '.LeadBatch::MAX_IDS.' lead_ids per call; split the list.');
                    }
                    foreach ($ids as $id) {
                        if (! is_numeric($id) || (int) $id != $id || (int) $id < 1) {
                            throw new McpToolException('lead_ids must be whole numbers above 0.');
                        }
                    }
                    $include = $args['include'] ?? LeadBatch::INCLUDES;
                    if (! is_array($include) || array_diff($include, LeadBatch::INCLUDES)) {
                        throw new McpToolException('include may only contain: '.implode(', ', LeadBatch::INCLUDES).'.');
                    }
                    $perLead = $args['per_lead_limit'] ?? LeadBatch::DEFAULT_PER_LEAD;
                    if (! is_numeric($perLead) || (int) $perLead < 1 || (int) $perLead > LeadBatch::MAX_PER_LEAD) {
                        throw new McpToolException('per_lead_limit must be 1 to '.LeadBatch::MAX_PER_LEAD.'.');
                    }

                    return LeadBatch::read((int) ($admin->admin_id ?? $admin->id), $ids, $include, (int) $perLead);
                },
            ],
        ];
    }
}
