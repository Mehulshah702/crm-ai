<?php

namespace App\BulkGate\Bulk\Handlers;

use App\BulkGate\Bulk\Models\BulkJob;
use App\Models\User;
use App\Services\ContactImportService;
use Closure;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * import_contacts: items are rows (arrays of cell values, no header row). params: mapping
 * (column index => field, as the import screen sends it), on_duplicate, tags,
 * lead_pipeline_id + lead_stage_id (create a lead per contact), file_name.
 * Each chunk is one contact_import_batches row, exactly like a Drive sheet sync block.
 */
class ImportContacts implements JobHandler
{
    public function validate(array $params, array $items, int $companyId): void
    {
        $mapping = $params['mapping'] ?? null;
        if (! is_array($mapping) || ! in_array('name', $mapping, true) || ! in_array('phone_1', $mapping, true)) {
            throw new InvalidArgumentException('params.mapping must map a column to "name" and one to "phone_1", e.g. {"0": "name", "1": "phone_1"}.');
        }
        foreach ($items as $i => $row) {
            if (! is_array($row) || array_is_list($row) === false) {
                throw new InvalidArgumentException("items[{$i}] must be a row: a list of cell values.");
            }
        }
        $dup = $params['on_duplicate'] ?? ContactImportService::ON_DUPLICATE_SKIP;
        if (! in_array($dup, [ContactImportService::ON_DUPLICATE_SKIP, ContactImportService::ON_DUPLICATE_CREATE, ContactImportService::ON_DUPLICATE_UPDATE], true)) {
            throw new InvalidArgumentException('params.on_duplicate must be skip, update or create.');
        }
    }

    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void
    {
        $p = (array) $job->params;
        $items = $items->values();
        $res = app(ContactImportService::class)->importRows(
            $items->map(fn ($i) => array_map(fn ($v) => $v === null ? '' : (string) $v, (array) $i->payload))->all(),
            (string) ($p['file_name'] ?? 'Bulk import'),
            $admin,
            (array) $p['mapping'],
            (string) ($p['on_duplicate'] ?? ContactImportService::ON_DUPLICATE_SKIP),
            (array) ($p['tags'] ?? []),
            isset($p['lead_pipeline_id']) ? (int) $p['lead_pipeline_id'] : null,
            isset($p['lead_stage_id']) ? (int) $p['lead_stage_id'] : null,
        );

        // The importer reports skipped rows as spreadsheet lines: row 2 = the first item.
        $issues = collect($res['issues'] ?? [])->keyBy(fn ($is) => (int) $is['row'] - 2);
        foreach ($items as $index => $item) {
            $issue = $issues->get($index);
            $issue
                ? $record($item->seq, false, null, (string) $issue['reason'])
                : $record($item->seq, true, ['import_batch_id' => $res['batch']->id ?? null]);
        }
    }
}
