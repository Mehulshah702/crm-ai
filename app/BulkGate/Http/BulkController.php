<?php

namespace App\BulkGate\Http;

use App\BulkGate\Bulk\BulkLane;
use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Bulk\Models\BulkJobItem;
use App\BulkGate\Flags;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * REST twin of the bulk lane MCP tools (same tokens as the MCP server; ?admin_email= with
 * the master token):
 *   POST /api/v2/bulk                {type, items, params?, priority?}
 *   GET  /api/v2/bulk/{job_id}
 *   GET  /api/v2/bulk/{job_id}/result      → {result_url, expires_at}
 *   POST /api/v2/bulk/{job_id}/cancel
 *   GET  /api/v2/bulk/{job_id}/result.jsonl (signed link from /result)
 */
class BulkController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $company = $this->company($request);
        if ($company instanceof JsonResponse) {
            return $company;
        }
        try {
            $job = BulkLane::submit($company, (string) $request->input('type', ''), (array) $request->input('items', []), (array) $request->input('params', []),
                ['priority' => $request->input('priority', 5), 'source' => 'rest']);
        } catch (\InvalidArgumentException $e) {
            return ChangesController::error('invalid_job', $e->getMessage(), 422);
        }

        return response()->json(['job_id' => $job->uuid, 'status' => $job->status, 'total' => (int) $job->total], 202);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $job = $this->job($request, $uuid);

        return $job instanceof JsonResponse ? $job : response()->json($job->present());
    }

    public function result(Request $request, string $uuid): JsonResponse
    {
        $job = $this->job($request, $uuid);

        return $job instanceof JsonResponse ? $job : response()->json(['job_id' => $job->uuid, 'status' => $job->status] + BulkLane::resultUrl($job));
    }

    public function cancel(Request $request, string $uuid): JsonResponse
    {
        $job = $this->job($request, $uuid);

        return $job instanceof JsonResponse ? $job : response()->json(BulkLane::cancel($job)->present());
    }

    /** The signed link: the URL itself is the credential (one job, limited time). */
    public function resultFile(string $uuid): StreamedResponse
    {
        $job = BulkJob::query()->where('uuid', $uuid)->firstOrFail();

        return response()->streamDownload(function () use ($job) {
            BulkJobItem::query()->where('bulk_job_id', $job->id)->orderBy('id')->lazyById(500)->each(function (BulkJobItem $i) {
                echo json_encode(['seq' => (int) $i->seq, 'status' => $i->status, 'result' => $i->result, 'error' => $i->error],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
            });
        }, 'bulk-job-'.$job->uuid.'.jsonl', ['Content-Type' => 'application/x-ndjson']);
    }

    private function company(Request $request): int|JsonResponse
    {
        $admin = ChangesController::admin($request);
        if ($admin instanceof JsonResponse) {
            return $admin;
        }
        $company = (int) ($admin->admin_id ?? $admin->id);

        return Flags::enabled($company, 'bulk_lane.api')
            ? $company
            : ChangesController::error('bulk_lane_disabled', 'The bulk lane is not switched on for this account.', 403);
    }

    private function job(Request $request, string $uuid): BulkJob|JsonResponse
    {
        $company = $this->company($request);
        if ($company instanceof JsonResponse) {
            return $company;
        }

        return BulkLane::find($company, $uuid) ?? ChangesController::error('not_found', 'No bulk job with that id in this account.', 404);
    }
}
