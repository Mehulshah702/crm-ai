<?php

namespace App\Telecaller\Http;

use App\CallFollowups\Telecaller\Client;
use App\Http\Controllers\Controller;
use App\SetuSms\SetuSms;
use App\Telecaller\Models\TelecallerSetting;
use App\Telecaller\Services\NightCalls;
use App\Telecaller\Services\NightSettings;
use App\WaLite\Models\WaLiteAccount;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Night AI: when nobody picks up between the window's start and end, a Telecaller phone answers the call itself.
 * This controller has the settings page (saved here, pushed to Telecaller) and the Night calls page.
 */
class NightController extends Controller
{
    public function show()
    {
        $adminId = $this->adminId();
        $setting = TelecallerSetting::forAdmin($adminId);
        $remote = NightSettings::remote($adminId);

        return view('telecaller.night', [
            'setting' => $setting,
            's' => NightSettings::for($setting),
            'defaults' => NightSettings::DEFAULTS,
            'remote' => $remote,
            'differs' => NightSettings::differences($setting, $remote),
            'apiSet' => Client::configured(),
            'whatsappNumbers' => WaLiteAccount::where('admin_id', $adminId)->where('is_active', true)->where('status', 'connected')->count(),
            'smsLinked' => SetuSms::enabled(),
            'waiting' => \App\Telecaller\Models\TelecallerCall::where('admin_id', $adminId)->where('answered_by', 'ai')->where('started_at', '>=', now()->subDay())->count(),
        ]);
    }

    public function update(Request $request)
    {
        $setting = TelecallerSetting::forAdmin($this->adminId());
        if ($request->has('blocked_numbers')) {
            $request->merge(['blocked_numbers' => NightSettings::numbers($request->input('blocked_numbers'))]);   // one number per line in the form
        }
        $data = $request->validate(NightSettings::rules());
        $data['text_caller'] = $request->boolean('text_caller');

        $problem = NightSettings::check(array_merge(NightSettings::for($setting), NightSettings::clean($data)));
        if ($problem) {
            throw ValidationException::withMessages(['hard_stop_seconds' => $problem]);
        }
        NightSettings::save($setting, $request->boolean('night_ai'), $data);

        return $this->pushed($setting->fresh(), 'Night AI settings saved.');
    }

    /** "Send again": the saved settings go to Telecaller once more (after it was unreachable, or edited there). */
    public function push()
    {
        return $this->pushed(TelecallerSetting::forAdmin($this->adminId()), 'Settings sent.');
    }

    public function calls(Request $request)
    {
        $user = auth()->user();
        $adminId = $this->adminId();
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'q' => 'nullable|string|max:60']);

        $to = $request->filled('to') ? Carbon::parse($request->input('to')) : now();
        $from = $request->filled('from') ? Carbon::parse($request->input('from')) : $to->copy()->subDays(6);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $query = NightCalls::query($adminId, $from, $to, $user);
        if ($q = trim((string) $request->input('q'))) {
            $digits = preg_replace('/\D+/', '', $q);
            $query->where(fn ($w) => $w->where('payload', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')
                ->when($digits !== '', fn ($x) => $x->orWhere('customer_number', 'like', '%'.$digits.'%')));
        }
        $page = $query->paginate(30)->withQueryString();
        $leads = NightCalls::leadsFor($page->items());

        return view('telecaller.night_calls', [
            'page' => $page,
            'rows' => collect($page->items())->map(fn ($r) => NightCalls::present($r, $leads[$r->lead_id] ?? null)),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'q' => $request->input('q', ''),
        ]);
    }

    private function pushed(TelecallerSetting $setting, string $saved)
    {
        $r = NightSettings::push($setting);

        return redirect()->route('telecaller.night')->with($r['ok'] ? 'success' : 'warning', $r['ok']
            ? $saved.' Telecaller has them.'
            : $saved.' They are kept here, but Telecaller could not be reached: '.$r['error'].' Press "Send again" when it is back.');
    }

    private function adminId(): int
    {
        $user = auth()->user();

        return (int) ($user->admin_id ?? $user->id);
    }
}
