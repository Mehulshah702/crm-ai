<?php

namespace App\BulkGate\Bulk\Handlers;

use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Bulk\Models\BulkJobItem;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;

/**
 * One kind of bulk lane job. validate() runs at submit time (a bad job is refused before it
 * is queued); run() handles one chunk of items, reporting each item through $record:
 *
 *   $record(int $seq, bool $ok, ?array $result = null, ?string $error = null)
 */
interface JobHandler
{
    /** @throws \InvalidArgumentException with a message for the caller */
    public function validate(array $params, array $items, int $companyId): void;

    /** @param Collection<int, BulkJobItem> $items */
    public function run(BulkJob $job, User $admin, Collection $items, Closure $record): void;
}
