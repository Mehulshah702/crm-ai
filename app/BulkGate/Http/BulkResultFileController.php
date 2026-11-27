<?php

namespace App\BulkGate\Http;

use App\BulkGate\Changes\ChangeEvent;
use App\BulkGate\Webhooks\Models\V2BulkBatch;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * GET /api/v2/bulk-results/{batch}?from=&to=&expires=&signature=  (the result_file_url of a
 * bulk.completed event). Every change of that part of the batch, one v2 envelope per line
 * (JSONL). The signed, expiring URL is the only credential: it names exactly one batch range.
 */
class BulkResultFileController extends Controller
{
    public function show(Request $request, int $batch): StreamedResponse
    {
        $row = V2BulkBatch::query()->findOrFail($batch);
        $from = (int) $request->query('from', 0);
        $to = (int) $request->query('to', 0);

        return response()->streamDownload(function () use ($row, $from, $to) {
            ChangeEvent::query()
                ->where('company_id', $row->company_id)->where('bulk_batch_id', $row->bulk_batch_id)
                ->where('id', '>', $from)->where('id', '<=', $to)->where('event_type', '!=', 'bulk.completed')
                ->orderBy('id')
                ->lazyById(500)
                ->each(function (ChangeEvent $e) {
                    echo json_encode($e->envelope(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
                });
        }, 'bulk-'.$row->bulk_batch_id.'.jsonl', ['Content-Type' => 'application/x-ndjson']);
    }
}
