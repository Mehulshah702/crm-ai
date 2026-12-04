<?php

namespace App\WaLite\Http\Controllers;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\Access;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use App\WaLite\Services\GatewayMedia;
use App\WaLite\Services\LeadSettings;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

/** Admin: one WhatsApp Lite account per employee/pipeline. Employee: connect own number by QR. */
class AccountController extends Controller
{
    public function index()
    {
        $accounts = Access::accounts()->orderBy('name')->get();
        $leadSettings = LeadSettings::get(Access::adminId());

        return view('walite.accounts.index', [
            'accounts' => $accounts,
            'isAdmin' => Access::canManageNumbers(),
            'users' => CrmBridge::users(Access::adminId()),
            'pipelines' => CrmBridge::pipelines(Access::adminId()),
            'stages' => CrmBridge::stagesByPipeline(Access::adminId()),
            'leadSettings' => $leadSettings,
            // where each number's new leads go (its own pipeline, else the company default, …)
            'routes' => $accounts->mapWithKeys(fn ($a) => [$a->id => CrmBridge::describeRoute($a, $leadSettings)]),
        ]);
    }

    /** "Leads from new chats": company default pipeline / stage and on-off switches. */
    public function leadSettings(Request $request)
    {
        abort_unless(Access::canManageNumbers(), 403);
        $data = $request->validate([
            'pipeline_id' => 'nullable|integer',
            'stage_id' => 'nullable|integer',
            'assign_to' => 'nullable|integer',
        ]);
        $adminId = Access::adminId();
        if (! empty($data['pipeline_id']) && ! array_key_exists((int) $data['pipeline_id'], CrmBridge::pipelines($adminId))) {
            abort(422, 'Unknown pipeline.');
        }
        if (! empty($data['assign_to']) && ! array_key_exists((int) $data['assign_to'], CrmBridge::users($adminId))) {
            abort(422, 'Unknown employee.');
        }
        LeadSettings::put($adminId, [
            'enabled' => $request->boolean('enabled'),
            'outgoing' => $request->boolean('outgoing'),
            'pipeline_id' => $data['pipeline_id'] ?? null,
            'stage_id' => CrmBridge::stageInPipeline($data['stage_id'] ?? null, $data['pipeline_id'] ?? null),
            'assign_to' => $data['assign_to'] ?? null,
        ], (int) auth()->id());

        return redirect()->route('walite.accounts.index')->with('success', 'Saved. New WhatsApp numbers now become leads as shown in the "New leads go to" column.');
    }

    public function create()
    {
        abort_unless(Access::canManageNumbers(), 403);

        return $this->form(new WaLiteAccount(['is_active' => true]));
    }

    public function edit(WaLiteAccount $account)
    {
        abort_unless(Access::canManageNumbers() && Access::canUseAccount($account), 403);

        return $this->form($account);
    }

    protected function form(WaLiteAccount $account)
    {
        return view('walite.accounts.form', [
            'account' => $account,
            'users' => CrmBridge::users(Access::adminId()),
            'pipelines' => CrmBridge::pipelines(Access::adminId()),
            'stages' => CrmBridge::stagesByPipeline(Access::adminId()),
        ]);
    }

    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'user_id' => 'nullable|integer',
            'pipeline_id' => 'nullable|integer',
            'new_lead_stage_id' => 'nullable|integer',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        // Only the company's own users / pipelines / stages may be chosen.
        $adminId = Access::adminId();
        if (! empty($data['user_id']) && ! array_key_exists((int) $data['user_id'], CrmBridge::users($adminId))) {
            abort(422, 'Unknown employee.');
        }
        if (! empty($data['pipeline_id']) && ! array_key_exists((int) $data['pipeline_id'], CrmBridge::pipelines($adminId))) {
            abort(422, 'Unknown pipeline.');
        }
        if (! empty($data['new_lead_stage_id'])
            && ! isset(CrmBridge::stagesByPipeline($adminId)[$data['pipeline_id'] ?? 0][(int) $data['new_lead_stage_id']])) {
            $data['new_lead_stage_id'] = null;
        }

        return $data;
    }

    public function store(Request $request)
    {
        abort_unless(Access::canManageNumbers(), 403);
        $account = WaLiteAccount::create($this->validated($request) + ['admin_id' => Access::adminId(), 'created_by' => auth()->id(), 'status' => 'idle']);

        return redirect()->route('walite.accounts.connect', $account)->with('success', 'Account created. Scan the QR code with the employee\'s WhatsApp to connect it.');
    }

    public function update(Request $request, WaLiteAccount $account)
    {
        abort_unless(Access::canManageNumbers() && Access::canUseAccount($account), 403);
        $account->update($this->validated($request));

        return redirect()->route('walite.accounts.index')->with('success', 'Account updated.');
    }

    /**
     * Remove a number. By default it is archived: logged out and hidden, but every
     * chat stays on the leads' timelines. "purge" deletes the history as well.
     */
    public function destroy(Request $request, WaLiteAccount $account, GatewayClient $gateway)
    {
        abort_unless(Access::canManageNumbers() && Access::canUseAccount($account), 403);
        try {
            $gateway->logout($account);
        } catch (\Throwable $e) {
            // gateway down or never connected: still remove the account
        }

        if (! $request->boolean('purge')) {
            $account->update(['status' => 'logged_out', 'status_changed_at' => now(), 'is_active' => false]);
            $account->delete();   // soft delete

            return redirect()->route('walite.accounts.index')->with('success', 'Number removed. Its chat history stays on each lead\'s timeline.');
        }

        $disk = Storage::disk(config('walite.media_disk', 'local'));
        // Files on the CRM disk (older messages, files we sent). Received files are references to the gateway.
        WaLiteMessage::where('account_id', $account->id)->whereNotNull('media_path')->pluck('media_path')
            ->reject(fn ($p) => GatewayMedia::isRef($p))
            ->each(function ($p) use ($disk) { $disk->delete($p); });
        // Received files exist only on the gateway: delete that number's folder there too.
        try {
            $gateway->deleteMedia($account);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[WaLite] could not delete the gateway media of account '.$account->id.': '.$e->getMessage());
        }
        WaLiteMessage::where('account_id', $account->id)->delete();
        $account->chats()->delete();
        $account->forceDelete();

        return redirect()->route('walite.accounts.index')->with('success', 'Number and its chat history deleted.');
    }

    public function connect(WaLiteAccount $account)
    {
        Access::abortUnlessAccount($account);
        $adminId = Access::adminId();
        $leadSettings = LeadSettings::get($adminId);

        return view('walite.accounts.connect', [
            'account' => $account,
            'canManage' => Access::canManageNumbers(),
            'leadSettings' => $leadSettings,
            'route' => CrmBridge::describeRoute($account, $leadSettings),   // where this number's new leads go now
            'pipelines' => CrmBridge::pipelines($adminId),
            'stages' => CrmBridge::stagesByPipeline($adminId),
        ]);
    }

    /** Connect page: this number's own pipeline / stage for leads from new chats (empty = company default). */
    public function leadRoute(Request $request, WaLiteAccount $account)
    {
        abort_unless(Access::canManageNumbers() && Access::canUseAccount($account), 403);
        $data = $request->validate([
            'pipeline_id' => 'nullable|integer',
            'new_lead_stage_id' => 'nullable|integer',
        ]);
        $adminId = Access::adminId();
        $pipelineId = (int) ($data['pipeline_id'] ?? 0) ?: null;
        if ($pipelineId && ! array_key_exists($pipelineId, CrmBridge::pipelines($adminId))) {
            abort(422, 'Unknown pipeline.');
        }
        $account->update([
            'pipeline_id' => $pipelineId,
            'new_lead_stage_id' => CrmBridge::stageInPipeline($data['new_lead_stage_id'] ?? null, $pipelineId),
        ]);
        $route = CrmBridge::describeRoute($account->fresh());

        return redirect()->route('walite.accounts.connect', $account)->with('success', $route
            ? 'Saved. New leads from this number go to '.$route['pipeline'].' › '.$route['stage'].'.'
            : 'Saved.');
    }

    public function start(WaLiteAccount $account, GatewayClient $gateway)
    {
        Access::abortUnlessAccount($account);
        try {
            return response()->json($this->sync($account, $gateway->start($account)));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }
    }

    public function status(WaLiteAccount $account, GatewayClient $gateway)
    {
        Access::abortUnlessAccount($account);
        try {
            return response()->json($this->sync($account, $gateway->status($account)));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }
    }

    /** Link with a phone number instead of a QR: the employee types the returned code in WhatsApp. */
    public function pair(Request $request, WaLiteAccount $account, GatewayClient $gateway)
    {
        Access::abortUnlessAccount($account);
        $phone = CrmBridge::digits((string) $request->input('phone'));
        if (strlen($phone) < 8 || strlen($phone) > 15) {
            return response()->json(['error' => 'Type the WhatsApp number with country code, e.g. 91 98765 43210.'], 422);
        }
        try {
            return response()->json($this->sync($account, $gateway->pair($account, $phone)));
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 502);
        }
    }

    /**
     * Reconnect: a fresh connection for this number, keeping its login (no QR scan). For a number that shows
     * "Connected" but no new messages come in. Messages missed meanwhile are fetched again by WhatsApp.
     */
    public function reconnect(WaLiteAccount $account, GatewayClient $gateway)
    {
        Access::abortUnlessAccount($account);
        try {
            $this->sync($account, $gateway->restart($account));
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not reconnect: '.$e->getMessage());
        }

        return back()->with('success', 'Reconnecting "'.$account->name.'". New messages come in again within a minute; messages missed meanwhile are fetched too. No QR scan needed.');
    }

    public function logout(WaLiteAccount $account, GatewayClient $gateway)
    {
        Access::abortUnlessAccount($account);
        try {
            $this->sync($account, $gateway->logout($account));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'WhatsApp disconnected. Chat history is kept in SetuCRM.');
    }

    /** The gateway is the source of truth for connection state; mirror it onto the account. */
    protected function sync(WaLiteAccount $account, array $info): array
    {
        $status = $info['status'] ?? 'idle';
        $update = [];
        if ($status !== $account->status) {
            $update['status'] = $status;
            $update['status_changed_at'] = now();
        }
        if ($status === 'connected') {
            if (! empty($info['phone']) && $info['phone'] !== $account->phone) {
                $update['phone'] = CrmBridge::digits($info['phone']);
            }
            if (! empty($info['name']) && $info['name'] !== $account->wa_name) {
                $update['wa_name'] = $info['name'];
            }
            if (! $account->connected_at) {
                $update['connected_at'] = now();
            }
        }
        if ($update) {
            $account->update($update);
        }

        return [
            'status' => $account->status,
            'label' => $account->statusLabel(),
            'color' => $account->statusColor(),
            'qr' => $info['qr'] ?? null,
            'pairing_code' => $info['pairing_code'] ?? null,
            'phone' => $account->phone,
            'wa_name' => $account->wa_name,
            // Why the gateway could not connect last time (e.g. 405: the gateway's WhatsApp version is outdated).
            'last_error' => $account->status === 'connected' ? null : \App\WaLite\Services\ConnectionError::describe($info['last_error'] ?? null),
        ];
    }
}
