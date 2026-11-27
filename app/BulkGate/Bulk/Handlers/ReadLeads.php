<?php

namespace App\BulkGate\Bulk\Handlers;

use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Leads\LeadBatch;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/** read_leads: items are lead ids; each result is a get_leads_batch row. params: include, per_lead_limit. */
class ReadLeads implements JobHandler
{
    public function validate(array $params, array $items, int $companyId): void
    {
        foreach ($items as $i => $id) {
            if (! is_numeric($id) || (int) $id != $id || (int) $id < 1) {
                throw new InvalidArgumentException("items[{$i}] must be a lead id.");
            }
        }
        $include = $params['include'] ?? LeadBatch::INCLUDES;
        if (! is_array($include) || array_diff($include, LeadBatch::INCLUDES)) {
            throw new InvalidArgumentException('params.include may only contain: '.implode(', ', LeadBatch::INCLUDES).'.');
        }
    }

    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void
    {
        $params = (array) $job->params;
        $res = LeadBatch::read((int) $job->company_id, $items->pluck('payload')->map(fn ($id) => (int) $id)->all(),
            (array) ($params['include'] ?? LeadBatch::INCLUDES), (int) ($params['per_lead_limit'] ?? LeadBatch::DEFAULT_PER_LEAD));
        $rows = collect($res['leads'])->keyBy(fn ($r) => (int) $r['lead']['id']);

        foreach ($items as $item) {
            $row = $rows->get((int) $item->payload);
            $row ? $record($item->seq, true, $row) : $record($item->seq, false, null, 'Lead not found in this account.');
        }
    }
}
