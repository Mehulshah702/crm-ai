<?php

namespace App\Services\Mcp\Tools;

use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\BulkActionController;
use App\Models\Branding;
use App\Models\BulkEmailBatch;
use App\Models\BulkEmailRecipient;
use App\Models\BulkSmsBatch;
use App\Models\BulkSmsRecipient;
use App\Models\BulkWhatsappBatch;
use App\Models\BulkWhatsappRecipient;
use App\Models\ContactType;
use App\Models\DataSourceStage;
use App\Models\PiplelineStages;
use App\Models\Source;
use App\Models\Transport;
use App\Models\User;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Bulk SMS / WhatsApp / Email batch management (sidebar: Bulk Action): the
 * batch history, an audience count before building a queue, and the queue
 * page's Start / Retry / Resend / Clear buttons. send_bulk_* already builds
 * and starts a batch; these tools manage it afterwards.
 *
 * The three channels share one shape (batch + recipient rows + queued send
 * jobs), so every tool takes a channel and runs BulkActionController's own
 * action for it as the admin — the same credential resolution and job
 * dispatch the page uses. Reads are done here directly because the status
 * endpoint returns every recipient unpaged.
 */
class BulkBatchTools implements ToolModule
{
    use ActsAsAdmin;

    private const CHANNELS = [
        'sms' => [
            'batch'     => BulkSmsBatch::class,
            'recipient' => BulkSmsRecipient::class,
            'fk'        => 'bulk_sms_batch_id',
            'address'   => 'phone',
            'label'     => 'SMS',
        ],
        'whatsapp' => [
            'batch'     => BulkWhatsappBatch::class,
            'recipient' => BulkWhatsappRecipient::class,
            'fk'        => 'bulk_whatsapp_batch_id',
            'address'   => 'phone',
            'label'     => 'WhatsApp',
        ],
        'email' => [
            'batch'     => BulkEmailBatch::class,
            'recipient' => BulkEmailRecipient::class,
            'fk'        => 'bulk_email_batch_id',
            'address'   => 'email',
            'label'     => 'email',
        ],
    ];

    private const BATCH_STATUSES     = ['draft', 'queued', 'processing', 'completed'];
    private const RECIPIENT_STATUSES = ['pending', 'sending', 'sent', 'failed'];

    public function tools(): array
    {
        $int     = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $channel = ['type' => 'string', 'enum' => array_keys(self::CHANNELS), 'description' => 'Which Bulk Action page: sms, whatsapp or email.'];
        $batchId = $int('From list_bulk_batches (or the batch_id returned by send_bulk_*).');
        $object  = fn (array $props, array $required) => [
            'type'                 => 'object',
            'properties'           => $props,
            'required'             => $required,
            'additionalProperties' => false,
        ];

        return [
            'list_bulk_batches' => [
                'description' => 'List the bulk send batches of one channel, newest first, with their template and sent/failed counts (sidebar: Bulk Action → Bulk SMS / WhatsApp / Email, the queue selector).',
                'schema'      => $object([
                    'channel' => $channel,
                    'status'  => ['type' => 'string', 'enum' => self::BATCH_STATUSES, 'description' => 'draft = built but never started; queued/processing = sending; completed = nothing left pending.'],
                    'limit'   => $int('Page size, default 20, max 100.'),
                    'page'    => $int('1-based page number.'),
                ], ['channel']),
                'handler'     => fn (User $admin, array $args) => $this->listBatches($admin, $args),
            ],
            'get_bulk_batch' => [
                'description' => 'One bulk batch: template, audience snapshot, per-status recipient counts, and a page of its recipients with each failure reason (the queue panel of the Bulk Action page).',
                'schema'      => $object([
                    'channel'          => $channel,
                    'batch_id'         => $batchId,
                    'recipient_status' => ['type' => 'string', 'enum' => self::RECIPIENT_STATUSES, 'description' => 'Only list recipients in this state, e.g. failed.'],
                    'limit'            => $int('Recipients per page, default 50, max 500.'),
                    'page'             => $int('1-based page number.'),
                ], ['channel', 'batch_id']),
                'handler'     => fn (User $admin, array $args) => $this->getBatch($admin, $args),
            ],
            'preview_bulk_audience' => [
                'description' => 'Count who a bulk send would reach, without building a queue or sending anything (the "Recipients selected" estimate). SMS/WhatsApp count one recipient per lead phone number, email one per address. Use before send_bulk_*.',
                'schema'      => $object([
                    'channel'     => $channel,
                    'source_type' => ['type' => 'string', 'enum' => ['sales', 'datasource'], 'description' => 'Sales-pipeline leads, or unconverted data-source contacts.'],
                    'stage_ids'   => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'From list_pipelines (sales_pipelines or data_sources, matching source_type). A master-pipeline stage also covers its linked sub-pipeline stages.'],
                    'filters'     => [
                        'type'                 => 'object',
                        'description'          => 'Optional "Refine audience" filters on the contact.',
                        'properties'           => [
                            'source_id'       => $int('Lead source id.'),
                            'contact_type_id' => $int('Contact type id.'),
                            'transport_id'    => $int('Transport id.'),
                            'branding_id'     => $int('Branding id.'),
                            'city'            => ['type' => 'string'],
                            'taluka'          => ['type' => 'string'],
                            'district'        => ['type' => 'string'],
                            'state'           => ['type' => 'string'],
                            'country'         => ['type' => 'string'],
                            'zip_code'        => ['type' => 'string'],
                            'destination'     => ['type' => 'string'],
                        ],
                        'additionalProperties' => false,
                    ],
                ], ['channel', 'source_type', 'stage_ids']),
                'handler'     => fn (User $admin, array $args) => $this->preview($admin, $args),
            ],
            'start_bulk_batch' => [
                'description' => 'Start a draft batch (built but never started): queues a send job per pending recipient. SENDS REAL MESSAGES. Batches made by send_bulk_* are already started.',
                'schema'      => $object(['channel' => $channel, 'batch_id' => $batchId], ['channel', 'batch_id']),
                'handler'     => fn (User $admin, array $args) => $this->start($admin, $args),
            ],
            'retry_bulk_recipient' => [
                'description' => 'Retry one failed recipient of a batch (the row\'s Retry button). SENDS A REAL MESSAGE. Only failed recipients can be retried; find them with get_bulk_batch recipient_status "failed".',
                'schema'      => $object([
                    'channel'      => $channel,
                    'batch_id'     => $batchId,
                    'recipient_id' => $int('From get_bulk_batch.'),
                ], ['channel', 'batch_id', 'recipient_id']),
                'handler'     => fn (User $admin, array $args) => $this->retryRecipient($admin, $args),
            ],
            'retry_failed_bulk_recipients' => [
                'description' => 'Retry every failed recipient of a batch ("Retry failed"). SENDS REAL MESSAGES to those recipients only.',
                'schema'      => $object(['channel' => $channel, 'batch_id' => $batchId], ['channel', 'batch_id']),
                'handler'     => fn (User $admin, array $args) => $this->retryFailed($admin, $args),
            ],
            'resend_bulk_batch' => [
                'description' => 'Resend the whole batch to EVERY recipient, including those already sent ("Resend"). SENDS REAL MESSAGES again; counts reset. Refused while the batch is still sending.',
                'schema'      => $object([
                    'channel'  => $channel,
                    'batch_id' => $batchId,
                    'confirm'  => ['type' => 'boolean', 'description' => 'Must be true: everyone in the batch receives the message again.'],
                ], ['channel', 'batch_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->resend($admin, $args),
            ],
            'delete_bulk_batch' => [
                'description' => 'Delete a batch and its recipient list ("Clear queue"). Messages already sent are not recalled; queued jobs for it do nothing when they run.',
                'schema'      => $object(['channel' => $channel, 'batch_id' => $batchId], ['channel', 'batch_id']),
                'handler'     => fn (User $admin, array $args) => $this->delete($admin, $args),
            ],
        ];
    }

    // --- Reads

    public function listBatches(User $admin, array $args): array
    {
        $channel = $this->channel($args);
        $config  = self::CHANNELS[$channel];
        $limit   = max(1, min(100, (int) ($args['limit'] ?? 20)));
        $page    = max(1, (int) ($args['page'] ?? 1));

        $status = $args['status'] ?? null;
        if ($status !== null && !in_array($status, self::BATCH_STATUSES, true)) {
            throw new McpToolException('status must be one of: ' . implode(', ', self::BATCH_STATUSES) . '.');
        }

        $query = $config['batch']::with(['template'])
            ->where('admin_id', $this->adminIdOf($admin))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id');

        $total = (clone $query)->count();

        return [
            'channel' => $channel,
            'total'   => $total,
            'page'    => $page,
            'limit'   => $limit,
            'batches' => $query->forPage($page, $limit)->get()
                ->map(fn (Model $batch) => $this->batchSummary($channel, $batch))->values(),
        ];
    }

    public function getBatch(User $admin, array $args): array
    {
        $channel = $this->channel($args);
        $config  = self::CHANNELS[$channel];
        $batch   = $this->ownedBatch($admin, $channel, $args);
        $limit   = max(1, min(500, (int) ($args['limit'] ?? 50)));
        $page    = max(1, (int) ($args['page'] ?? 1));

        $status = $args['recipient_status'] ?? null;
        if ($status !== null && !in_array($status, self::RECIPIENT_STATUSES, true)) {
            throw new McpToolException('recipient_status must be one of: ' . implode(', ', self::RECIPIENT_STATUSES) . '.');
        }

        $counts = $batch->recipients()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $recipients = $batch->recipients()->when($status, fn ($q) => $q->where('status', $status))->orderBy('id');
        $total      = (clone $recipients)->count();

        $detail = match ($channel) {
            'whatsapp' => [
                'variable_mappings' => $batch->variable_mappings ?: (object) [],
                'header_media'      => $batch->header_media_url ? [
                    'type' => $batch->header_media_type,
                    'url'  => $batch->header_media_url,
                    'name' => $batch->header_media_name,
                ] : null,
            ],
            default => [],
        };

        return $this->batchSummary($channel, $batch) + $detail + [
            'status_counts'    => collect(self::RECIPIENT_STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]),
            'recipients_total' => $total,
            'page'             => $page,
            'limit'            => $limit,
            'recipients'       => $recipients->forPage($page, $limit)->get()->map(fn (Model $r) => [
                'id'                => $r->id,
                'name'              => $r->name,
                $config['address']  => $r->{$config['address']},
                'contact_id'        => $r->contact_id,
                'lead_id'           => $r->lead_id,
                'stage_name'        => $r->stage_name,
                'pipeline_name'     => $r->pipeline_name,
                'status'            => $r->status,
                'error'             => $r->error,
                'attempts'          => (int) $r->attempts,
                'sent_at'           => $r->sent_at?->toDateTimeString(),
            ])->values(),
        ];
    }

    /**
     * Runs the page's own preview action, which gathers recipients exactly as
     * the send does. The ids are checked here first: the controller would just
     * count zero for another tenant's stage, hiding the mistake.
     */
    public function preview(User $admin, array $args): array
    {
        $channel    = $this->channel($args);
        $adminId    = $this->adminIdOf($admin);
        $sourceType = $args['source_type'] ?? null;
        if (!in_array($sourceType, ['sales', 'datasource'], true)) {
            throw new McpToolException('source_type must be sales or datasource.');
        }

        $stageIds = $this->ownedStageIds($adminId, $sourceType, (array) ($args['stage_ids'] ?? []));
        $filters  = $this->validFilters($adminId, (array) ($args['filters'] ?? []));

        $data = $this->controller($admin, "{$channel}Preview", $this->request([
            'source_type' => $sourceType,
            'stage_ids'   => $stageIds,
            'filters'     => $filters,
        ]));

        return [
            'channel'     => $channel,
            'source_type' => $sourceType,
            'stage_ids'   => $stageIds,
            'filters'     => (object) $filters,
            'recipients'  => (int) ($data['count'] ?? 0),
            'counted_by'  => self::CHANNELS[$channel]['address'] === 'email' ? 'email address' : 'phone number',
        ];
    }

    // --- Actions (each queues real sends through the page's controller)

    /**
     * The page only offers Start on a freshly built batch; once a batch is
     * queued its pending recipients already have jobs waiting, and starting it
     * again would send them twice.
     */
    public function start(User $admin, array $args): array
    {
        $channel = $this->channel($args);
        $batch   = $this->ownedBatch($admin, $channel, $args);

        if ($batch->status !== 'draft') {
            throw new McpToolException("Batch {$batch->id} is already {$batch->status}; its pending recipients are queued. Use retry_failed_bulk_recipients for failures or resend_bulk_batch to send everything again.");
        }

        $data = $this->controller($admin, "{$channel}Start", $batch);

        return ['queued' => (int) ($data['queued'] ?? 0)] + $this->batchSummary($channel, $batch->fresh('template'));
    }

    public function retryRecipient(User $admin, array $args): array
    {
        $channel = $this->channel($args);
        $config  = self::CHANNELS[$channel];
        $batch   = $this->ownedBatch($admin, $channel, $args);

        $recipientId = (int) ($args['recipient_id'] ?? 0);
        $recipient   = $config['recipient']::where($config['fk'], $batch->id)->find($recipientId)
            ?? throw new McpToolException("Recipient {$recipientId} was not found in {$channel} batch {$batch->id}. Use get_bulk_batch.");

        $this->controller($admin, "{$channel}RetryRecipient", $batch, $recipient);

        return [
            'queued'    => 1,
            'recipient' => ['id' => $recipient->id, 'name' => $recipient->name, $config['address'] => $recipient->{$config['address']}, 'status' => $recipient->fresh()->status],
        ] + $this->batchSummary($channel, $batch->fresh('template'));
    }

    public function retryFailed(User $admin, array $args): array
    {
        $channel = $this->channel($args);
        $batch   = $this->ownedBatch($admin, $channel, $args);

        $data = $this->controller($admin, "{$channel}RetryFailed", $batch);

        return ['queued' => (int) ($data['queued'] ?? 0)] + $this->batchSummary($channel, $batch->fresh('template'));
    }

    /**
     * The page disables Resend while a batch is sending: its pending rows
     * already have jobs, and resetting them would queue a second copy.
     */
    public function resend(User $admin, array $args): array
    {
        $channel = $this->channel($args);
        $batch   = $this->ownedBatch($admin, $channel, $args);

        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException("confirm must be true: every recipient of batch {$batch->id} ({$batch->total_count}) receives the message again, including those already sent.");
        }

        $inFlight = $batch->recipients()->whereIn('status', ['pending', 'sending'])->count();
        if ($batch->status !== 'draft' && $inFlight > 0) {
            throw new McpToolException("Batch {$batch->id} is still sending ({$inFlight} recipient(s) pending). Wait until get_bulk_batch shows nothing pending, then resend.");
        }

        $data = $this->controller($admin, "{$channel}Resend", $batch);

        return ['queued' => (int) ($data['queued'] ?? 0)] + $this->batchSummary($channel, $batch->fresh('template'));
    }

    public function delete(User $admin, array $args): array
    {
        $channel = $this->channel($args);
        $batch   = $this->ownedBatch($admin, $channel, $args);
        $summary = $this->batchSummary($channel, $batch);

        $this->controller($admin, "{$channel}Destroy", $batch);

        return ['deleted_batch_id' => $batch->id, 'channel' => $channel, 'name' => $summary['name'], 'total_count' => $summary['total_count']];
    }

    // --- Helpers

    private function batchSummary(string $channel, Model $batch): array
    {
        $template = $batch->template;

        return [
            'channel'      => $channel,
            'id'           => $batch->id,
            'name'         => $batch->name,
            'status'       => $batch->status,
            'source_type'  => $batch->source_type,
            'template'     => $template ? ['id' => $template->id, 'name' => $template->name] : null,
            'total_count'  => (int) $batch->total_count,
            'sent_count'   => (int) $batch->sent_count,
            'failed_count' => (int) $batch->failed_count,
            'stages'       => $batch->stages ?? [],
            'filters'      => $batch->filters ?: (object) [],
            'created_at'   => $batch->created_at?->toDateTimeString(),
            'started_at'   => $batch->started_at?->toDateTimeString(),
            'completed_at' => $batch->completed_at?->toDateTimeString(),
        ];
    }

    private function channel(array $args): string
    {
        $channel = $args['channel'] ?? null;
        if (!isset(self::CHANNELS[$channel])) {
            throw new McpToolException('channel must be one of: ' . implode(', ', array_keys(self::CHANNELS)) . '.');
        }

        return $channel;
    }

    private function ownedBatch(User $admin, string $channel, array $args): Model
    {
        $id = (int) ($args['batch_id'] ?? 0);

        return self::CHANNELS[$channel]['batch']::with('template')->where('admin_id', $this->adminIdOf($admin))->find($id)
            ?? throw new McpToolException("{$channel} batch {$id} was not found for this tenant. Use list_bulk_batches (channel {$channel}).");
    }

    /** @return array<int, int> */
    private function ownedStageIds(int $adminId, string $sourceType, array $stageIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $stageIds)));
        if (!$ids) {
            throw new McpToolException('stage_ids must list at least one stage. Use list_pipelines.');
        }

        $model = $sourceType === 'sales' ? PiplelineStages::class : DataSourceStage::class;
        $owned = $model::whereHas('pipeline', fn ($q) => $q->where('admin_id', $adminId))->whereIn('id', $ids)->pluck('id')->all();

        if ($missing = array_diff($ids, $owned)) {
            $where = $sourceType === 'sales' ? 'sales_pipelines' : 'data_sources';
            throw new McpToolException('stage_id ' . implode(', ', $missing) . " was not found for this tenant. Use list_pipelines ({$where}).");
        }

        return $ids;
    }

    /** The audience filters the page offers; id filters must be the tenant's own records. */
    private function validFilters(int $adminId, array $filters): array
    {
        $lookups = [
            'source_id'       => Source::class,
            'contact_type_id' => ContactType::class,
            'transport_id'    => Transport::class,
            'branding_id'     => Branding::class,
        ];
        $text = ['city', 'taluka', 'district', 'state', 'country', 'zip_code', 'destination'];

        if ($unknown = array_diff(array_keys($filters), [...array_keys($lookups), ...$text])) {
            throw new McpToolException('Unknown filter: ' . implode(', ', $unknown) . '. Allowed: ' . implode(', ', [...array_keys($lookups), ...$text]) . '.');
        }

        foreach ($lookups as $key => $model) {
            if (!empty($filters[$key]) && !$model::where('admin_id', $adminId)->whereKey((int) $filters[$key])->exists()) {
                throw new McpToolException("filters.{$key} {$filters[$key]} was not found for this tenant.");
            }
        }

        return $filters;
    }

    private function request(array $data): Request
    {
        return Request::create('/internal/mcp-bulk-batch', 'POST', $data, [], [], ['HTTP_ACCEPT' => 'application/json']);
    }

    /**
     * Run one BulkActionController action as the admin. Every action answers
     * JSON, with a 422 and a message the page shows as a toast on failure.
     */
    private function controller(User $admin, string $method, mixed ...$params): array
    {
        try {
            /** @var JsonResponse $response */
            $response = $this->actingAs($admin, fn () => app(BulkActionController::class)->{$method}(...$params));
        } catch (HttpException $e) {
            throw new McpToolException($e->getStatusCode() === 403
                ? 'The tenant admin account does not have permission for this bulk action.'
                : ($e->getMessage() ?: 'The bulk action failed.'));
        }

        $data = json_decode($response->getContent(), true) ?: [];
        if ($response->getStatusCode() >= 400) {
            throw new McpToolException($data['message'] ?? 'The bulk action failed.');
        }

        return $data;
    }
}
