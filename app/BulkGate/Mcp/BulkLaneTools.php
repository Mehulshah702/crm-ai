<?php

namespace App\BulkGate\Mcp;

use App\BulkGate\Bulk\BulkLane;
use App\BulkGate\Bulk\Models\BulkJob;
use App\BulkGate\Flags;
use App\Exceptions\McpToolException;
use App\Models\User;
use App\Services\Mcp\ToolModule;

/** The bulk lane over MCP: bulk_submit, bulk_status, bulk_result, bulk_cancel. */
class BulkLaneTools implements ToolModule
{
    public function tools(): array
    {
        $jobId = ['type' => 'object', 'properties' => ['job_id' => ['type' => 'string', 'description' => 'job_id from bulk_submit.']], 'required' => ['job_id'], 'additionalProperties' => false];

        return [
            'bulk_submit' => [
                'description' => 'Queue a big job instead of making thousands of single calls; it runs in the background, 50 items at a time, without slowing the CRM. '
                    .'type read_leads: items = lead ids (params: include, per_lead_limit; each result is a get_leads_batch row). '
                    .'create_notes: items = {lead_id, content}. update_leads: items = {lead_id, stage_id?, title?, value?, status?, priority?, assigned_to?, tags?}. '
                    .'import_contacts: items = rows (lists of cell values, no header), params.mapping = {"0":"name","1":"phone_1",…} as on the import screen, optional on_duplicate (skip|update|create), tags, lead_pipeline_id + lead_stage_id, file_name. '
                    .'Up to '.config('bulkgate.bulk_lane.max_items_per_job', 10000).' items. Then poll bulk_status (or wait for the job.completed webhook) and fetch bulk_result.',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => array_keys(BulkLane::TYPES)],
                        'items' => ['type' => 'array', 'description' => 'The work, one entry per item (see the description for each type).'],
                        'params' => ['type' => 'object', 'description' => 'Options for the whole job (see the description).'],
                        'priority' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9, 'description' => 'Higher runs first among this account\'s jobs (default 5).'],
                    ],
                    'required' => ['type', 'items'],
                    'additionalProperties' => false,
                ],
                'handler' => function (User $admin, array $args) {
                    $company = $this->company($admin);
                    try {
                        $job = BulkLane::submit($company, (string) ($args['type'] ?? ''), (array) ($args['items'] ?? []), (array) ($args['params'] ?? []),
                            ['priority' => $args['priority'] ?? 5, 'source' => 'mcp', 'created_by' => $admin->id]);
                    } catch (\InvalidArgumentException $e) {
                        throw new McpToolException($e->getMessage());
                    }

                    return ['job_id' => $job->uuid, 'status' => $job->status, 'total' => (int) $job->total];
                },
            ],
            'bulk_status' => [
                'description' => 'Progress of a bulk job: status (queued, running, done, failed, cancelled), total, done, failed, pending, percent and an ETA in seconds.',
                'schema' => $jobId,
                'handler' => fn (User $admin, array $args) => $this->job($admin, $args)->present(),
            ],
            'bulk_result' => [
                'description' => 'A link (valid '.config('bulkgate.bulk_lane.result_ttl_hours', 72).' hours) to the results of a bulk job as JSONL: one line per item {seq, status, result, error}. Works while the job runs too (results so far).',
                'schema' => $jobId,
                'handler' => function (User $admin, array $args) {
                    $job = $this->job($admin, $args);

                    return ['job_id' => $job->uuid, 'status' => $job->status] + BulkLane::resultUrl($job);
                },
            ],
            'bulk_cancel' => [
                'description' => 'Cancel a bulk job: items not started yet are skipped; a chunk already running finishes.',
                'schema' => $jobId,
                'handler' => fn (User $admin, array $args) => BulkLane::cancel($this->job($admin, $args))->present(),
            ],
        ];
    }

    private function company(User $admin): int
    {
        $company = (int) ($admin->admin_id ?? $admin->id);
        if (! Flags::enabled($company, 'bulk_lane.api')) {
            throw new McpToolException('bulk_lane_disabled: the bulk lane is not switched on for this account.');
        }

        return $company;
    }

    private function job(User $admin, array $args): BulkJob
    {
        return BulkLane::find($this->company($admin), (string) ($args['job_id'] ?? ''))
            ?? throw new McpToolException('No bulk job with that job_id in this account.');
    }
}
