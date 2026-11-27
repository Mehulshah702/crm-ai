<?php

namespace App\BulkGate\Bulk\Handlers;

use App\BulkGate\Bulk\Models\BulkJob;
use App\Models\User;
use App\Services\LeadAi;
use App\Services\Mcp\Tools\LeadTools;
use Closure;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * update_leads: items are {lead_id, title?, value?, status?, priority?, assigned_to?, tags?, stage_id?}.
 * Fields go through update_lead's code, a stage_id through transfer_lead_stage's (stage automations run).
 */
class UpdateLeads implements JobHandler
{
    private const FIELDS = ['title', 'value', 'status', 'priority', 'assigned_to', 'tags'];

    public function validate(array $params, array $items, int $companyId): void
    {
        foreach ($items as $i => $it) {
            if (! is_array($it) || empty($it['lead_id']) || ! is_numeric($it['lead_id'])) {
                throw new InvalidArgumentException("items[{$i}] must have a lead_id.");
            }
            if (array_intersect_key($it, array_flip([...self::FIELDS, 'stage_id'])) === []) {
                throw new InvalidArgumentException("items[{$i}] changes nothing: give stage_id or one of ".implode(', ', self::FIELDS).'.');
            }
        }
    }

    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void
    {
        $tools = app(LeadTools::class);
        foreach ($items as $item) {
            $p = (array) $item->payload;
            try {
                if ($refusal = LeadAi::mcpRefusal('update_lead', $p, $admin)) {
                    $record($item->seq, false, null, $refusal);

                    continue;
                }
                $result = [];
                if (! empty($p['stage_id'])) {
                    $result['stage'] = $tools->transferStage($admin, ['lead_id' => (int) $p['lead_id'], 'stage_id' => (int) $p['stage_id']]);
                }
                $fields = array_intersect_key($p, array_flip(self::FIELDS));
                if ($fields !== []) {
                    $result['lead'] = $tools->update($admin, ['lead_id' => (int) $p['lead_id']] + $fields);
                }
                $record($item->seq, true, $result);
            } catch (\Throwable $e) {
                $record($item->seq, false, null, $e->getMessage());
            }
        }
    }
}
