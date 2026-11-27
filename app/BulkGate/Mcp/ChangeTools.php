<?php

namespace App\BulkGate\Mcp;

use App\BulkGate\Changes\Catalogue;
use App\BulkGate\Changes\ChangeFeed;
use App\BulkGate\Changes\ChangeFeedException;
use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;

/** sync_changes: incremental sync from the change log (bulk gate, part 3). */
class ChangeTools implements ToolModule
{
    public function tools(): array
    {
        return [
            'sync_changes' => [
                'description' => 'Everything that changed in this account since your last call, oldest first: leads (created, updated with changed_fields, stage_changed, assigned, status_changed, deleted), contacts, notes, follow-ups, calls and WhatsApp Lite messages. '
                    .'Use it instead of polling list_leads. First call: leave "since" empty (last 24 hours) or pass an ISO-8601 time. Then always pass the next_cursor you got back; call again at once while has_more is true. '
                    .'Each change is {id, event, account, created_at, sequence, origin (user|api|mcp|import|telecaller_sync|sheet_sync|bulk_action|system), bulk_batch_id, data} with the full record in data. '
                    .'deleted lists the lead and contact ids deleted in this page. Keep using the same "types" with a cursor. The log keeps '.config('bulkgate.change_log_retention_days', 30).' days; an older cursor gives cursor_expired.',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'since' => ['type' => 'string', 'description' => 'next_cursor from the previous call, an ISO-8601 time, or empty for the last 24 hours.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => ChangeFeed::MAX_LIMIT, 'description' => 'Changes per page, 1-'.ChangeFeed::MAX_LIMIT.' (default '.ChangeFeed::DEFAULT_LIMIT.').'],
                        'types' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => Catalogue::keys()], 'description' => 'Only these event types (default: all).'],
                    ],
                    'additionalProperties' => false,
                ],
                'handler' => function (User $admin, array $args) {
                    try {
                        return ChangeFeed::read(
                            (int) ($admin->admin_id ?? $admin->id),
                            isset($args['since']) ? (string) $args['since'] : null,
                            isset($args['limit']) ? (int) $args['limit'] : null,
                            (array) ($args['types'] ?? []),
                        );
                    } catch (ChangeFeedException $e) {
                        throw new McpToolException($e->reason.': '.$e->getMessage());
                    }
                },
            ],
        ];
    }
}
