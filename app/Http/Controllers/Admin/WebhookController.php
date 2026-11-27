<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks\WebhookDispatcher;
use App\Services\Webhooks\WebhookSender;
use App\Services\Webhooks\WebhookUrlGuard;
use App\BulkGate\Changes\Catalogue;
use App\BulkGate\Flags;
use App\Support\WebhookEventCatalogue;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Settings -> Webhooks. Each company manages only its own endpoints:
 * every query goes through visibleTo() / findOrFail(), which compare
 * admin_id with the logged-in user's company.
 */
class WebhookController extends Controller
{
    public function __construct(
        private WebhookUrlGuard $guard,
        private WebhookDispatcher $dispatcher,
        private WebhookSender $sender,
    ) {}

    public function index()
    {
        abort_unless(auth()->user()->can('webhook.view'), 403);

        $endpoints = WebhookEndpoint::visibleTo(auth()->user())
            ->withCount([
                'deliveries as sent_24h' => fn ($q) => $q->where('created_at', '>=', now()->subDay()),
                'deliveries as failed_24h' => fn ($q) => $q->where('created_at', '>=', now()->subDay())
                    ->where('status', WebhookDelivery::FAILED),
            ])
            ->latest()
            ->get();

        return view('admin.webhooks.index', compact('endpoints'));
    }

    public function create()
    {
        abort_unless(auth()->user()->can('webhook.create'), 403);

        return view('admin.webhooks.create', [
            'endpoint' => new WebhookEndpoint(['events' => [], 'is_active' => true]),
            'groups' => WebhookEventCatalogue::grouped(),
            'v2Allowed' => Flags::webhooksV2($this->adminId()),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(auth()->user()->can('webhook.create'), 403);

        $max = (int) config('webhooks.max_endpoints_per_company', 10);
        if (WebhookEndpoint::where('admin_id', $this->adminId())->count() >= $max) {
            return back()->withInput()->with('error', "A company can have at most {$max} webhook URLs.");
        }

        $endpoint = WebhookEndpoint::create($this->validated($request) + [
            'admin_id' => $this->adminId(),
            'created_by' => auth()->id(),
            'secret' => WebhookEndpoint::generateSecret(),
        ]);

        return redirect()
            ->route('admin.webhooks.show', $endpoint->id)
            ->with('success', 'Webhook added. Copy the signing secret to the receiving system, then press "Send test".');
    }

    public function show(int $id, Request $request)
    {
        abort_unless(auth()->user()->can('webhook.view'), 403);

        $endpoint = $this->findOrFail($id);

        $deliveries = $endpoint->deliveries()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('event'), fn ($q) => $q->where('event', $request->event))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $stats = $endpoint->deliveries()
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.webhooks.show', compact('endpoint', 'deliveries', 'stats'));
    }

    public function edit(int $id)
    {
        abort_unless(auth()->user()->can('webhook.edit'), 403);

        return view('admin.webhooks.edit', [
            'endpoint' => $this->findOrFail($id),
            'groups' => WebhookEventCatalogue::grouped(),
            'v2Allowed' => Flags::webhooksV2($this->adminId()),
        ]);
    }

    public function update(Request $request, int $id)
    {
        abort_unless(auth()->user()->can('webhook.edit'), 403);

        $endpoint = $this->findOrFail($id);
        $data = $this->validated($request);

        // Switching an endpoint back on clears its failure streak.
        if ($data['is_active'] && ! $endpoint->is_active) {
            $data['consecutive_failures'] = 0;
            $data['disabled_reason'] = null;
        }

        $endpoint->update($data);

        return redirect()->route('admin.webhooks.show', $endpoint->id)->with('success', 'Webhook saved.');
    }

    public function destroy(int $id)
    {
        abort_unless(auth()->user()->can('webhook.delete'), 403);

        $this->findOrFail($id)->delete();

        return redirect()->route('admin.webhooks.index')->with('success', 'Webhook deleted. No more events will be sent to it.');
    }

    /** Sends a webhook.test event now and shows what the URL answered. */
    public function test(int $id)
    {
        abort_unless(auth()->user()->can('webhook.edit'), 403);

        $endpoint = $this->findOrFail($id);
        $delivery = $this->dispatcher->createTestDelivery($endpoint);
        $delivery = $this->sender->claimAndSend($delivery->id) ?? $delivery->fresh();

        return $delivery->status === WebhookDelivery::SUCCESS
            ? back()->with('success', "Test delivered: the URL answered HTTP {$delivery->response_status} in {$delivery->duration_ms} ms.")
            : back()->with('error', 'Test failed: '.($delivery->error ?: 'unknown error'));
    }

    /** Sends one past delivery again, with the same body and event id. */
    public function resend(int $id, int $deliveryId)
    {
        abort_unless(auth()->user()->can('webhook.edit'), 403);

        $endpoint = $this->findOrFail($id);
        $delivery = $endpoint->deliveries()->whereKey($deliveryId)->firstOrFail();

        if (in_array($delivery->status, [WebhookDelivery::PENDING, WebhookDelivery::SENDING], true)) {
            return back()->with('error', 'This delivery is still being sent.');
        }

        $delivery->update(['status' => WebhookDelivery::RETRYING, 'next_attempt_at' => now()]);
        $delivery = $this->sender->claimAndSend($delivery->id) ?? $delivery->fresh();

        return $delivery->status === WebhookDelivery::SUCCESS
            ? back()->with('success', 'Delivered again.')
            : back()->with('error', 'Resend failed: '.($delivery->error ?: 'unknown error'));
    }

    /** New secret; the old one stops working straight away. */
    public function rotateSecret(int $id)
    {
        abort_unless(auth()->user()->can('webhook.edit'), 403);

        $endpoint = $this->findOrFail($id);
        $endpoint->update(['secret' => WebhookEndpoint::generateSecret()]);

        return back()->with('success', 'New signing secret created. Update it in the receiving system now: requests are signed with the new one from this moment.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:2000', 'url'],
            'description' => ['nullable', 'string', 'max:500'],
            'all_events' => ['nullable', 'boolean'],
            'events' => [Rule::requiredIf(fn () => ! $request->boolean('all_events') && (int) $request->input('api_version', 1) !== 2), 'array'],
            'events.*' => ['string', Rule::in(WebhookEventCatalogue::keys())],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'events.required' => 'Tick at least one event, or "All events".',
        ]);

        try {
            $this->guard->assertSafe($data['url']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        }

        $v1 = [
            'name' => $data['name'],
            'url' => $data['url'],
            'description' => $data['description'] ?? null,
            'events' => $request->boolean('all_events') ? ['*'] : array_values(array_unique($data['events'] ?? [])),
            'is_active' => $request->boolean('is_active'),
        ];

        // v2 settings (when given) replace the v1 event list with the v2 one.
        return array_merge($v1, $this->validatedV2($request));
    }

    /**
     * Webhooks v2 settings (bulk gate). Only read when v2 is switched on for the company;
     * otherwise an endpoint's v2 columns are left as they are.
     */
    private function validatedV2(Request $request): array
    {
        if (! $request->has('api_version')) {
            return [];
        }
        if (! Flags::webhooksV2($this->adminId())) {
            if ((int) $request->input('api_version') === 2) {
                throw ValidationException::withMessages(['api_version' => 'Webhooks v2 is not switched on for this account.']);
            }

            return [];
        }
        $d = $request->validate([
            'api_version' => ['required', Rule::in([1, 2])],
            'delivery_mode' => ['required_if:api_version,2', Rule::in(['single', 'batch'])],
            'batch_interval_seconds' => ['required_if:api_version,2', 'integer', 'min:5', 'max:30'],
            'batch_max' => ['required_if:api_version,2', 'integer', 'min:1', 'max:50'],
            'bulk_events' => ['required_if:api_version,2', Rule::in(['per_record', 'summary'])],
            'signature_scheme' => ['required_if:api_version,2', Rule::in(['legacy', 'v2'])],
            'events_v2' => [Rule::requiredIf(fn () => (int) $request->input('api_version') === 2 && ! $request->boolean('all_events')), 'array'],
            'events_v2.*' => ['string', Rule::in(Catalogue::keys())],
        ], ['events_v2.required' => 'Tick at least one v2 event, or "All events".']);

        if ((int) $d['api_version'] !== 2) {
            return ['api_version' => 1];
        }

        return [
            'api_version' => 2,
            'delivery_mode' => $d['delivery_mode'],
            'batch_interval_seconds' => (int) $d['batch_interval_seconds'],
            'batch_max' => (int) $d['batch_max'],
            'bulk_events' => $d['bulk_events'],
            'signature_scheme' => $d['signature_scheme'],
            'events' => $request->boolean('all_events') ? ['*'] : array_values(array_unique($d['events_v2'])),
        ];
    }

    private function adminId(): int
    {
        $user = auth()->user();

        return $user->admin_id ?? $user->id;
    }

    private function findOrFail(int $id): WebhookEndpoint
    {
        $endpoint = WebhookEndpoint::findOrFail($id);

        abort_if((int) $endpoint->admin_id !== $this->adminId(), 403);

        return $endpoint;
    }
}
