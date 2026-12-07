<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Helper\HelperSync;
use App\SetuPro\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Super admin → Helper sync: where companies and employees go in SetuCRM Helper, and sending all of them. */
class HelperSyncController extends Controller
{
    public function index()
    {
        $companies = HelperSync::companies();

        $employeeCounts = $companies->isEmpty() ? collect() : User::query()
            ->whereIn('admin_id', $companies->pluck('id'))
            ->where('is_super_admin', false)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Admin'))
            ->selectRaw('admin_id, count(*) as n')
            ->groupBy('admin_id')
            ->pluck('n', 'admin_id');

        $status = $companies->isEmpty() ? collect() : DB::table('setu_settings')
            ->whereIn('admin_id', $companies->pluck('id'))
            ->whereIn('key', ['helper.synced_at', 'helper.sync_error', 'helper.company_id'])
            ->get(['admin_id', 'key', 'value'])
            ->groupBy('admin_id')
            ->map(fn ($rows) => $rows->pluck('value', 'key'));

        return view('superadmin.helper-sync.index', [
            'companies' => $companies,
            'employeeCounts' => $employeeCounts,
            'status' => $status,
            'url' => HelperSync::url(),
            'hasToken' => HelperSync::configured(),
            'tokenFromEnv' => ! Settings::get(HelperSync::GLOBAL_ID, 'helper.admin.key') && config('services.helper.token'),
            'autoPush' => HelperSync::autoPush(),
            'progress' => HelperSync::progress(),
            'running' => HelperSync::running(),
        ]);
    }

    public function settings(Request $request)
    {
        $data = $request->validate([
            'url' => ['required', 'url', 'max:255'],
            'token' => ['nullable', 'string', 'max:255'],
            'remove_token' => ['nullable', 'boolean'],
            'auto' => ['nullable', 'boolean'],
        ]);

        $values = ['helper.url' => rtrim(trim($data['url']), '/'), 'helper.auto' => $request->boolean('auto') ? '1' : '0'];
        if ($request->boolean('remove_token')) {
            $values['helper.admin.key'] = null;
        } elseif (filled($data['token'] ?? null)) {
            $values['helper.admin.key'] = trim($data['token']);   // stored encrypted (key ends in .key)
        }
        Settings::put(HelperSync::GLOBAL_ID, $values, auth()->id());

        return back()->with('success', 'Helper settings saved.');
    }

    /** Sends every company and all its employees. Runs after the page is answered; the page shows progress. */
    public function syncAll()
    {
        if (! HelperSync::configured()) {
            return back()->with('error', 'Set the Helper admin token first.');
        }
        if (HelperSync::running()) {
            return back()->with('error', 'A sync is already running.');
        }

        app()->terminating(function () {
            ignore_user_abort(true);
            @set_time_limit(0);
            HelperSync::syncAll();
        });

        return redirect()->route('superadmin.helper-sync.index')
            ->with('success', 'Sync started: every company and its employees are being sent to the Helper (about one company a second).');
    }

    public function syncCompany(int $company)
    {
        if (! HelperSync::configured()) {
            return back()->with('error', 'Set the Helper admin token first.');
        }
        $model = HelperSync::company($company);
        abort_unless($model, 404);

        $r = HelperSync::syncCompany($model);

        return back()->with($r['ok'] ? 'success' : 'error', $r['ok']
            ? "{$model->name}: sent to the Helper with {$r['employees']} employee(s)."
            : "{$model->name}: {$r['error']}");
    }
}
