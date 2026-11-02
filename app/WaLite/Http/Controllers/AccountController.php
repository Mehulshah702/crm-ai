<?php

namespace App\WaLite\Http\Controllers;

use App\WaLite\Models\WaLiteAccount;
use App\WaLite\Models\WaLiteMessage;
use App\WaLite\Services\Access;
use App\WaLite\Services\CrmBridge;
use App\WaLite\Services\GatewayClient;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

/** Admin: one WhatsApp Lite account per employee/pipeline. Employee: connect own number by QR. */
class AccountController extends Controller
{
    public function index()
    {
        $accounts = Access::accounts()->orderBy('name')->get();

        return view('walite.accounts.index', [
            'accounts' => $accounts,
            'isAdmin' => Access::canManageNumbers(),
            'users' => CrmBridge::users(Access::adminId()),
            'pipelines' => CrmBridge::pipelines(Access::adminId()),
        ]);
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
        WaLiteMessage::where('account_id', $account->id)->whereNotNull('media_path')->pluck('media_path')
            ->each(function ($p) use ($disk) { $disk->delete($p); });
        WaLiteMessage::where('account_id', $account->id)->delete();
        $account->chats()->delete();
        $account->forceDelete();

        return redirect()->route('walite.accounts.index')->with('success', 'Number and its chat history deleted.');
    }

    public function connect(WaLiteAccount $account)
    {
        Access::abortUnlessAccount($account);

        return view('walite.accounts.connect', ['account' => $account]);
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
            'phone' => $account->phone,
            'wa_name' => $account->wa_name,
        ];
    }
}
