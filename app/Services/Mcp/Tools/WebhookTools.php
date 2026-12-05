<?php

namespace App\Services\Mcp\Tools;

use App\BulkGate\Changes\Catalogue;
use App\BulkGate\Flags;
use App\Exceptions\McpToolException;
use App\Http\Controllers\Admin\WebhookController;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Mcp\ToolModule;
use App\Services\Mcp\Tools\Concerns\ActsAsAdmin;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookSender;
use App\Support\WebhookEventCatalogue;
use Illuminate\Http\Request;

/**
 * Settings → Webhooks: the company's outgoing webhook URLs (CRM events such as
 * lead.created or a WhatsApp message, POSTed to the company's own systems).
 *
 * Create / update run the settings page's own validation (WebhookController::
 * validated, reached by reflection) — including the URL guard that refuses
 * private / internal addresses and the v2 rules — so a URL the page would
 * refuse is refused here too. The signing secret is returned in full by
 * create_webhook and rotate_webhook_secret (and get_webhook with
 * include_secret), as the page's Show button does; otherwise it is masked.
 */
class WebhookTools implements ToolModule
{
    use ActsAsAdmin;

    public function tools(): array
    {
        $id   = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str  = fn (string $d) => ['type' => 'string', 'description' => $d];
        $bool = fn (string $d) => ['type' => 'boolean', 'description' => $d];
        $obj  = fn (array $props, array $required = []) => ['type' => 'object', 'properties' => $props ?: (object) [], 'additionalProperties' => false]
            + ($required ? ['required' => $required] : []);

        $webhookId = $id('From list_webhooks.');

        $fields = [
            'name'        => $str('A label, e.g. "Zapier – new leads". Max 100.'),
            'url'         => $str('The https URL events are POSTed to. Private / internal addresses are refused.'),
            'description' => ['type' => ['string', 'null'], 'description' => 'Optional note. Max 500.'],
            'all_events'  => $bool('Send every event (["*"]). Otherwise pass events.'),
            'events'      => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Event keys from list_webhook_events (v1 keys; v2 keys when api_version is 2).'],
            'is_active'   => $bool('Sending on/off. Switching back on clears the failure streak.'),
            'api_version' => ['type' => 'integer', 'enum' => [1, 2], 'description' => 'Webhooks v2 (only when switched on for the company; see list_webhook_events). 2 uses the v2 event keys.'],
            'delivery_mode'          => ['type' => 'string', 'enum' => ['single', 'batch'], 'description' => 'v2 only.'],
            'batch_interval_seconds' => ['type' => 'integer', 'description' => 'v2 only, 5–30.'],
            'batch_max'              => ['type' => 'integer', 'description' => 'v2 only, 1–50.'],
            'bulk_events'            => ['type' => 'string', 'enum' => ['per_record', 'summary'], 'description' => 'v2 only.'],
            'signature_scheme'       => ['type' => 'string', 'enum' => ['legacy', 'v2'], 'description' => 'v2 only.'],
        ];

        return [
            'list_webhooks' => [
                'description' => 'List the company\'s outgoing webhooks (Settings → Webhooks): URL, events, on/off, failure streak and the last 24 h of deliveries. Secrets are masked.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->list($admin),
            ],
            'list_webhook_events' => [
                'description' => 'The events a webhook can subscribe to (v1 catalogue, grouped), the v2 catalogue when Webhooks v2 is switched on for the company, and how many webhook URLs the company may have.',
                'schema'      => $obj([]),
                'handler'     => fn (User $admin, array $args) => $this->events($admin),
            ],
            'get_webhook' => [
                'description' => 'One outgoing webhook: settings, 7-day delivery stats and recent deliveries (filter by status / event).',
                'schema'      => $obj([
                    'webhook_id'     => $webhookId,
                    'include_secret' => $bool('Return the signing secret in full (the page\'s Show button). Default masked.'),
                    'status'         => ['type' => 'string', 'enum' => [WebhookDelivery::PENDING, WebhookDelivery::SENDING, WebhookDelivery::RETRYING, WebhookDelivery::SUCCESS, WebhookDelivery::FAILED]],
                    'event'          => $str('Only deliveries of this event.'),
                    'limit'          => ['type' => 'integer', 'description' => 'Recent deliveries, default 20, max 100.'],
                ], ['webhook_id']),
                'handler'     => fn (User $admin, array $args) => $this->get($admin, $args),
            ],
            'create_webhook' => [
                'description' => 'Add an outgoing webhook URL. A signing secret is generated and returned in full; the receiver verifies the signature with it. Then call test_webhook.',
                'schema'      => $obj($fields, ['name', 'url']),
                'handler'     => fn (User $admin, array $args) => $this->create($admin, $args),
            ],
            'update_webhook' => [
                'description' => 'Edit an outgoing webhook; only the fields passed change (URL, name, events, on/off, v2 settings). The secret is changed with rotate_webhook_secret.',
                'schema'      => $obj(['webhook_id' => $webhookId] + $fields, ['webhook_id']),
                'handler'     => fn (User $admin, array $args) => $this->update($admin, $args),
            ],
            'delete_webhook' => [
                'description' => 'Delete an outgoing webhook. No more events are sent to its URL.',
                'schema'      => $obj(['webhook_id' => $webhookId, 'confirm' => $bool('Must be true.')], ['webhook_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->delete($admin, $args),
            ],
            'test_webhook' => [
                'description' => 'Send a webhook.test event to the URL now (the "Send test" button) and return what it answered.',
                'schema'      => $obj(['webhook_id' => $webhookId], ['webhook_id']),
                'handler'     => fn (User $admin, array $args) => $this->test($admin, $args),
            ],
            'resend_webhook_delivery' => [
                'description' => 'Send one past delivery again with the same body and event id (delivery ids from get_webhook).',
                'schema'      => $obj(['webhook_id' => $webhookId, 'delivery_id' => $id('From get_webhook deliveries.')], ['webhook_id', 'delivery_id']),
                'handler'     => fn (User $admin, array $args) => $this->resend($admin, $args),
            ],
            'rotate_webhook_secret' => [
                'description' => 'Create a new signing secret (returned in full). The old one stops working at once: update the receiving system straight away.',
                'schema'      => $obj(['webhook_id' => $webhookId, 'confirm' => $bool('Must be true.')], ['webhook_id', 'confirm']),
                'handler'     => fn (User $admin, array $args) => $this->rotate($admin, $args),
            ],
        ];
    }

    public function list(User $admin): array
    {
        $this->can($admin, 'webhook.view');

        $endpoints = WebhookEndpoint::where('admin_id', $this->adminIdOf($admin))
            ->withCount([
                'deliveries as sent_24h' => fn ($q) => $q->where('created_at', '>=', now()->subDay()),
                'deliveries as failed_24h' => fn ($q) => $q->where('created_at', '>=', now()->subDay())->where('status', WebhookDelivery::FAILED),
            ])
            ->latest()
            ->get();

        return ['webhooks' => $endpoints->map(fn (WebhookEndpoint $e) => $this->row($e) + [
            'sent_24h'   => (int) $e->sent_24h,
            'failed_24h' => (int) $e->failed_24h,
        ])->values()];
    }

    public function events(User $admin): array
    {
        $this->can($admin, 'webhook.view');
        $v2 = Flags::webhooksV2($this->adminIdOf($admin));

        $groups = [];
        foreach (WebhookEventCatalogue::grouped() as $group => $events) {
            foreach ($events as $key => $meta) {
                $groups[$group][] = ['event' => $key, 'label' => $meta['label'], 'description' => $meta['description'] ?? null];
            }
        }

        return [
            'v1_events'     => $groups,
            'v2_enabled'    => $v2,
            'v2_events'     => $v2 ? collect(Catalogue::EVENTS)->map(fn ($label, $key) => ['event' => $key, 'label' => $label])->values() : null,
            'max_webhooks'  => (int) config('webhooks.max_endpoints_per_company', 10),
            'test_event'    => WebhookEventCatalogue::TEST_EVENT,
        ];
    }

    public function get(User $admin, array $args): array
    {
        $this->can($admin, 'webhook.view');
        $endpoint = $this->owned($admin, $args);
        $limit    = max(1, min(100, (int) ($args['limit'] ?? 20)));

        $deliveries = $endpoint->deliveries()
            ->when(!empty($args['status']), fn ($q) => $q->where('status', $args['status']))
            ->when(!empty($args['event']), fn ($q) => $q->where('event', $args['event']))
            ->latest('id')
            ->limit($limit)
            ->get();

        $stats = $endpoint->deliveries()
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return $this->row($endpoint, ($args['include_secret'] ?? false) === true) + [
            'stats_7d'   => (object) $stats->map(fn ($n) => (int) $n)->all(),
            'deliveries' => $deliveries->map(fn (WebhookDelivery $d) => [
                'id'              => $d->id,
                'event'           => $d->event,
                'status'          => $d->status,
                'attempts'        => (int) $d->attempts,
                'response_status' => $d->response_status,
                'duration_ms'     => $d->duration_ms,
                'error'           => $d->error,
                'created_at'      => $d->created_at?->toIso8601String(),
                'delivered_at'    => $d->delivered_at?->toIso8601String(),
                'next_attempt_at' => $d->next_attempt_at?->toIso8601String(),
            ])->values(),
        ];
    }

    public function create(User $admin, array $args): array
    {
        $this->can($admin, 'webhook.create');
        $adminId = $this->adminIdOf($admin);

        $max = (int) config('webhooks.max_endpoints_per_company', 10);
        if (WebhookEndpoint::where('admin_id', $adminId)->count() >= $max) {
            throw new McpToolException("A company can have at most {$max} webhook URLs. Delete one first (delete_webhook).");
        }

        $data = $this->validated($admin, $args + ['is_active' => true]);

        $endpoint = WebhookEndpoint::create($data + [
            'admin_id'   => $adminId,
            'created_by' => $admin->id,
            'secret'     => WebhookEndpoint::generateSecret(),
        ]);

        return $this->row($endpoint, true) + [
            'secret_notice' => 'Give this signing secret to the receiving system, then call test_webhook.',
        ];
    }

    public function update(User $admin, array $args): array
    {
        $this->can($admin, 'webhook.edit');
        $endpoint = $this->owned($admin, $args);

        // The edit form re-posts every stored value; fields not passed keep theirs.
        $stored = [
            'name'        => $endpoint->name,
            'url'         => $endpoint->url,
            'description' => $endpoint->description,
            'all_events'  => in_array('*', (array) $endpoint->events, true),
            'events'      => array_values(array_diff((array) $endpoint->events, ['*'])),
            'is_active'   => (bool) $endpoint->is_active,
        ];
        if ($endpoint->isV2() || array_key_exists('api_version', $args)) {
            $stored += [
                'api_version'            => (int) ($endpoint->api_version ?: 1),
                'delivery_mode'          => $endpoint->delivery_mode ?: 'single',
                'batch_interval_seconds' => $endpoint->batch_interval_seconds ?: 10,
                'batch_max'              => $endpoint->batch_max ?: 20,
                'bulk_events'            => $endpoint->bulk_events ?: 'per_record',
                'signature_scheme'       => $endpoint->signature_scheme ?: 'legacy',
            ];
        }
        if (array_key_exists('events', $args) && !array_key_exists('all_events', $args)) {
            $stored['all_events'] = false;   // a new event list replaces "all events"
        }

        $merged = array_merge($stored, array_diff_key($args, ['webhook_id' => 1]));
        $data   = $this->validated($admin, $merged);

        if ($data['is_active'] && !$endpoint->is_active) {
            $data['consecutive_failures'] = 0;
            $data['disabled_reason'] = null;
        }

        $endpoint->update($data);

        return $this->row($endpoint->fresh());
    }

    public function delete(User $admin, array $args): array
    {
        $this->can($admin, 'webhook.delete');
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('Pass confirm: true to delete this webhook.');
        }
        $endpoint = $this->owned($admin, $args);
        $endpoint->delete();

        return ['deleted' => true, 'webhook_id' => $endpoint->id];
    }

    public function test(User $admin, array $args): array
    {
        $this->can($admin, 'webhook.edit');
        $endpoint = $this->owned($admin, $args);

        $delivery = app(WebhookDispatcher::class)->createTestDelivery($endpoint);
        $delivery = app(WebhookSender::class)->claimAndSend($delivery->id) ?? $delivery->fresh();

        return $this->deliveryResult($delivery);
    }

    public function resend(User $admin, array $args): array
    {
        $this->can($admin, 'webhook.edit');
        $endpoint = $this->owned($admin, $args);
        $delivery = $endpoint->deliveries()->whereKey((int) ($args['delivery_id'] ?? 0))->first()
            ?? throw new McpToolException('delivery_id ' . ($args['delivery_id'] ?? '') . ' is not a delivery of this webhook.');

        if (in_array($delivery->status, [WebhookDelivery::PENDING, WebhookDelivery::SENDING], true)) {
            throw new McpToolException('This delivery is still being sent.');
        }

        $delivery->update(['status' => WebhookDelivery::RETRYING, 'next_attempt_at' => now()]);
        $delivery = app(WebhookSender::class)->claimAndSend($delivery->id) ?? $delivery->fresh();

        return $this->deliveryResult($delivery);
    }

    public function rotate(User $admin, array $args): array
    {
        $this->can($admin, 'webhook.edit');
        if (($args['confirm'] ?? false) !== true) {
            throw new McpToolException('Pass confirm: true. The old secret stops working at once.');
        }
        $endpoint = $this->owned($admin, $args);
        $endpoint->update(['secret' => WebhookEndpoint::generateSecret()]);

        return $this->row($endpoint->fresh(), true) + [
            'secret_notice' => 'New signing secret: requests are signed with it from now on. Update the receiving system straight away.',
        ];
    }

    // ------------------------------------------------------------------ helpers

    /** WebhookController::validated() on what the settings form would post. */
    private function validated(User $admin, array $input): array
    {
        foreach (['all_events', 'is_active'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $input[$flag] = $input[$flag] ? '1' : '0';
            }
        }
        // The v2 form posts its event list as events_v2.
        if ((int) ($input['api_version'] ?? 1) === 2 && isset($input['events'])) {
            $input['events_v2'] = $input['events'];
            unset($input['events']);
        }

        $request = Request::create('/webhooks', 'POST', $input);

        return $this->actingAs($admin, fn () => $this->invoke(app(WebhookController::class), 'validated', $request));
    }

    private function row(WebhookEndpoint $e, bool $withSecret = false): array
    {
        $secret = (string) $e->secret;

        return [
            'id'                   => $e->id,
            'name'                 => $e->name,
            'url'                  => $e->url,
            'description'          => $e->description,
            'events'               => array_values((array) $e->events),
            'all_events'           => in_array('*', (array) $e->events, true),
            'is_active'            => (bool) $e->is_active,
            'api_version'          => (int) ($e->api_version ?: 1),
            'delivery_mode'        => $e->delivery_mode,
            'batch_interval_seconds' => $e->batch_interval_seconds,
            'batch_max'            => $e->batch_max,
            'bulk_events'          => $e->bulk_events,
            'signature_scheme'     => $e->signature_scheme,
            'consecutive_failures' => (int) $e->consecutive_failures,
            'disabled_reason'      => $e->disabled_reason,
            'last_delivery_at'     => $e->last_delivery_at?->toIso8601String(),
            'last_success_at'      => $e->last_success_at?->toIso8601String(),
            'last_failure_at'      => $e->last_failure_at?->toIso8601String(),
        ] + ($withSecret
            ? ['secret' => $secret]
            : ['secret_masked' => $secret === '' ? null : (strlen($secret) <= 8 ? '********' : '****' . substr($secret, -4))]);
    }

    private function deliveryResult(WebhookDelivery $d): array
    {
        return [
            'delivered'       => $d->status === WebhookDelivery::SUCCESS,
            'delivery_id'     => $d->id,
            'event'           => $d->event,
            'status'          => $d->status,
            'response_status' => $d->response_status,
            'duration_ms'     => $d->duration_ms,
            'error'           => $d->error,
        ];
    }

    private function owned(User $admin, array $args): WebhookEndpoint
    {
        return WebhookEndpoint::where('admin_id', $this->adminIdOf($admin))->find((int) ($args['webhook_id'] ?? 0))
            ?? throw new McpToolException('webhook_id ' . ($args['webhook_id'] ?? '') . ' was not found for this tenant. Use list_webhooks.');
    }

    private function can(User $admin, string $permission): void
    {
        if (!$admin->can($permission)) {
            throw new McpToolException("This account lacks the {$permission} permission.");
        }
    }
}
