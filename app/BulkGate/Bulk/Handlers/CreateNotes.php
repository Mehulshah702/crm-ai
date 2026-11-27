<?php

namespace App\BulkGate\Bulk\Handlers;

use App\BulkGate\Bulk\Models\BulkJob;
use App\Models\User;
use App\Services\LeadAi;
use App\Services\Mcp\Tools\LeadTools;
use Closure;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/** create_notes: items are {lead_id, content}; each goes through create_lead_note's own code. */
class CreateNotes implements JobHandler
{
    public function validate(array $params, array $items, int $companyId): void
    {
        foreach ($items as $i => $it) {
            if (! is_array($it) || empty($it['lead_id']) || ! is_numeric($it['lead_id']) || trim((string) ($it['content'] ?? '')) === '') {
                throw new InvalidArgumentException("items[{$i}] must be {lead_id, content}.");
            }
            if (mb_strlen((string) $it['content']) > 60000) {
                throw new InvalidArgumentException("items[{$i}].content is longer than 60,000 characters.");
            }
        }
    }

    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void
    {
        $tools = app(LeadTools::class);
        foreach ($items as $item) {
            $args = ['lead_id' => (int) $item->payload['lead_id'], 'content' => (string) $item->payload['content']];
            try {
                if ($refusal = LeadAi::mcpRefusal('create_lead_note', $args, $admin)) {
                    $record($item->seq, false, null, $refusal);

                    continue;
                }
                $record($item->seq, true, $tools->createNote($admin, $args));
            } catch (\Throwable $e) {
                $record($item->seq, false, null, $e->getMessage());
            }
        }
    }
}
