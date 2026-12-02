<?php

namespace App\BulkGate\Http;

use App\BulkGate\Flags;
use App\BulkGate\Ops\DeliveryHealth;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Webhooks\WebhookLag;
use App\SetuPro\Services\Settings;
use Illuminate\Http\Request;

/** Super admin → Delivery health: webhooks, bulk lane and rate limits per company, and each company's switches. */
class DeliveryHealthController extends Controller
{
    /** On/off switches shown per company (each also needs its global switch in .env). */
    public const SWITCHES = [
        'change_log.enabled' => 'Change log (sync_changes, needed by webhooks v2)',
        'webhooks_v2.enabled' => 'Webhooks v2',
        'bulk_lane.api' => 'Bulk lane: bulk_submit API',
        'bulk_lane.bulk_messages' => 'Bulk lane: bulk SMS / WhatsApp / email campaigns',
        'bulk_lane.bulk_moves' => 'Bulk lane: board bulk actions over the threshold',
        'bulk_lane.telecaller' => 'Bulk lane: Telecaller catch-up',
    ];

    /** Numbers per company (empty = the default from .env). */
    public const NUMBERS = [
        'rate_limit.live_per_min' => 'API / MCP calls a minute',
        'bulk_lane.max_items_per_min' => 'Bulk lane items a minute',
    ];

    public function index(DeliveryHealth $health, WebhookLag $lag)
    {
        return view('superadmin.delivery-health.index', [
            'rows' => $health->rows(),
            'companies' => $this->companies()->orderBy('name')->get(['id', 'name', 'email']),
            'mode' => Flags::rateLimitMode(),
            'globals' => collect(['change_log', 'webhooks_v2', 'bulk_lane', 'ops_alerts'])->mapWithKeys(fn ($f) => [$f => Flags::global($f)]),
            'bulkQueue' => config('bulkgate.webhooks_bulk_queue'),
            'lanes' => $lag->latest(),
        ]);
    }

    public function edit(int $company)
    {
        $user = $this->companies()->findOrFail($company);

        return view('superadmin.delivery-health.company', [
            'company' => $user,
            'switches' => collect(self::SWITCHES)->map(fn ($label, $key) => ['label' => $label, 'on' => Flags::company($user->id, $key)]),
            'numbers' => collect(self::NUMBERS)->map(fn ($label, $key) => ['label' => $label, 'value' => Settings::get($user->id, $key)]),
            'globals' => collect(['change_log', 'webhooks_v2', 'bulk_lane'])->mapWithKeys(fn ($f) => [$f => Flags::global($f)]),
        ]);
    }

    public function update(Request $request, int $company)
    {
        $user = $this->companies()->findOrFail($company);
        $data = $request->validate(array_fill_keys(array_map(fn ($k) => 'numbers.'.str_replace('.', '__', $k), array_keys(self::NUMBERS)), ['nullable', 'integer', 'min:1', 'max:100000']));

        foreach (array_keys(self::SWITCHES) as $key) {
            Flags::set($user->id, $key, $request->boolean('switches.'.str_replace('.', '__', $key)), auth()->id());
        }
        $numbers = [];
        foreach (array_keys(self::NUMBERS) as $key) {
            $numbers[$key] = $data['numbers'][str_replace('.', '__', $key)] ?? null;
        }
        Settings::put($user->id, $numbers, auth()->id());

        return redirect()->route('superadmin.delivery-health.company', $user->id)->with('success', 'Saved for '.$user->name.'.');
    }

    /** Company owners: the Admin role, not an employee. */
    private function companies()
    {
        return User::role('Admin')->whereNull('admin_id');
    }
}
