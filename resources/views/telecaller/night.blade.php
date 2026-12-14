@extends('admin.layouts.admin')

@section('content')
@php
    $fieldNames = [
        'night_ai' => 'the on/off switch', 'window_start' => 'window start', 'window_end' => 'window end', 'ring_seconds' => 'ring time',
        'listen_seconds' => 'time to speak', 'hard_stop_seconds' => 'hard stop', 'followup_time' => 'morning follow-up time',
        'max_answers_per_number_per_night' => 'answers per caller per night', 'blocked_numbers' => 'blocked numbers', 'greeting_en' => 'English greeting', 'greeting_hi' => 'Hindi greeting', 'thanks_en' => 'English thank-you', 'thanks_hi' => 'Hindi thank-you',
    ];
@endphp
<div class="app-page-head">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-home"></i> Home</a></li>
            <li class="breadcrumb-item"><a href="{{ route('telecaller.settings') }}">Telecaller sync</a></li>
            <li class="breadcrumb-item active" aria-current="page">Night AI</li>
        </ol>
    </nav>
</div>

<div class="row justify-content-center">
<div class="col-xl-10">
    @if (session('success'))<div class="alert alert-success small py-2">{{ session('success') }}</div>@endif
    @if (session('warning'))<div class="alert alert-warning small py-2">{{ session('warning') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger small py-2">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('telecaller.night.update') }}">
        @csrf
        <div class="card mb-3 h-auto">
            <div class="card-header d-flex align-items-center gap-2">
                <h6 class="card-title mb-0">Night AI</h6>
                <span class="badge {{ $s['night_ai'] ? 'bg-success' : 'bg-secondary' }}">{{ $s['night_ai'] ? 'On' : 'Off' }}</span>
                @if ($waiting)<span class="ms-auto small text-muted">{{ $waiting }} night {{ \Illuminate\Support\Str::plural('call', $waiting) }} in the last 24 hours · <a href="{{ route('telecaller.night.calls') }}">see them</a></span>@endif
            </div>
            <div class="card-body">
                <p class="small text-muted">
                    When nobody picks up inside the night window, the Telecaller app on a company phone answers the call itself: it plays a recorded greeting,
                    lets the caller say their name, need and town, and hangs up. The recording is read by AI, the caller becomes a lead (tag <b>Night AI</b>) and a
                    first-priority follow-up is booked for the morning. Only phones that you switch on below, and that pass their own readiness check, answer.
                </p>
                @if (! $apiSet)<div class="alert alert-warning small py-2">Telecaller is not connected: set <code>TELECALLER_API_URL</code> and <code>TELECALLER_API_TOKEN</code> in SetuCRM's <code>.env</code>. Settings are saved here and sent as soon as it is.</div>@endif
                @if ($setting->night_push_error)
                    <div class="alert alert-danger small py-2 d-flex align-items-center gap-2">
                        <span>The last send to Telecaller failed: {{ $setting->night_push_error }}</span>
                        <button class="btn btn-sm btn-light border ms-auto text-nowrap" form="nightPushForm">Send again</button>
                    </div>
                @elseif ($setting->night_pushed_at)
                    <div class="small text-muted mb-2">Last sent to Telecaller {{ $setting->night_pushed_at->diffForHumans() }}.</div>
                @endif
                @if ($remote['ok'] && $s['night_ai'] && $remote['night_ai_ready'] === false)
                    <div class="alert alert-warning small py-2">Telecaller has night answering on for this company, but <b>Record calls</b> is off there, so the phones will not answer. Switch it on in Telecaller → Companies → Edit.</div>
                @endif
                @if ($remote['ok'] && $differs)
                    <div class="alert alert-info small py-2 d-flex align-items-center gap-2">
                        <span>Telecaller holds different values for: {{ collect($differs)->map(fn ($k) => $fieldNames[$k] ?? $k)->implode(', ') }} (someone edited them on its company form).
                            Saving here overwrites them.</span>
                        <button class="btn btn-sm btn-light border ms-auto text-nowrap" form="nightPushForm">Send mine again</button>
                    </div>
                @endif

                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" id="nightOn" name="night_ai" value="1" @checked(old('night_ai', $s['night_ai']))>
                    <label class="form-check-label" for="nightOn">Answer calls at night</label>
                </div>

                <div class="row g-3">
                    <div class="col-6 col-md-2">
                        <label class="form-label small">Window starts</label>
                        <input type="time" name="window_start" class="form-control form-control-sm" value="{{ old('window_start', $s['window_start']) }}">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small">Window ends</label>
                        <input type="time" name="window_end" class="form-control form-control-sm" value="{{ old('window_end', $s['window_end']) }}">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small">Ring time (s)</label>
                        <input type="number" name="ring_seconds" min="6" max="40" class="form-control form-control-sm" value="{{ old('ring_seconds', $s['ring_seconds']) }}">
                        <div class="form-text">6–40. Before the app answers.</div>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small">Time to speak (s)</label>
                        <input type="number" name="listen_seconds" min="10" max="80" class="form-control form-control-sm" value="{{ old('listen_seconds', $s['listen_seconds']) }}">
                        <div class="form-text">10–80. After the beep.</div>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small">Hard stop (s)</label>
                        <input type="number" name="hard_stop_seconds" min="30" max="180" class="form-control form-control-sm" value="{{ old('hard_stop_seconds', $s['hard_stop_seconds']) }}">
                        <div class="form-text">30–180. The call ends.</div>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small">Morning follow-up</label>
                        <input type="time" name="followup_time" class="form-control form-control-sm" value="{{ old('followup_time', $s['followup_time']) }}">
                        <div class="form-text">Call back due; the bell alert comes then.</div>
                    </div>
                </div>
                <div class="form-text mt-2">Times are India time. A window from 19:00 to 09:00 runs over midnight.</div>
                <div class="row g-3 mt-1">
                    <div class="col-md-3">
                        <label class="form-label small">Answers per caller per night</label>
                        <input type="number" name="max_answers_per_number_per_night" min="0" max="20" class="form-control form-control-sm" value="{{ old('max_answers_per_number_per_night', $s['max_answers_per_number_per_night']) }}">
                        <div class="form-text">0–20, 0 = no limit. Stops a caller who rings again and again from keeping the line busy.</div>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label small">Never answer these numbers</label>
                        <textarea name="blocked_numbers" rows="3" class="form-control form-control-sm" placeholder="One number per line (up to 200)">{{ old('blocked_numbers', implode("\n", $s['blocked_numbers'])) }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3 h-auto">
            <div class="card-header"><h6 class="card-title mb-0">What the caller hears</h6></div>
            <div class="card-body">
                <p class="small text-muted">Leave a box empty to use the standard wording, which names your company. The phone plays the greeting in English, then in Hindi, then a beep. Keep it short: the caller hears it before they can speak.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small">Greeting, English</label>
                        <textarea name="greeting_en" rows="4" maxlength="600" class="form-control form-control-sm" placeholder="Standard: Namaste, you have reached [company]. Our team is away right now. Our virtual assistant is taking this call and it may be recorded. We will call you first thing tomorrow morning, as a first priority. After the beep, please say your name, what you need and your town, then hang up.">{{ old('greeting_en', $s['greeting_en']) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Greeting, Hindi</label>
                        <textarea name="greeting_hi" rows="4" maxlength="600" class="form-control form-control-sm" placeholder="Standard: नमस्कार, आपने [कंपनी] को कॉल किया है। हमारी टीम अभी उपलब्ध नहीं है। ...">{{ old('greeting_hi', $s['greeting_hi']) }}</textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Thank-you, English</label>
                        <input name="thanks_en" maxlength="300" class="form-control form-control-sm" value="{{ old('thanks_en', $s['thanks_en']) }}" placeholder="Standard: Thank you. Your request is saved.">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small">Thank-you, Hindi</label>
                        <input name="thanks_hi" maxlength="300" class="form-control form-control-sm" value="{{ old('thanks_hi', $s['thanks_hi']) }}" placeholder="Standard: धन्यवाद, आपका संदेश सुरक्षित है।">
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3 h-auto">
            <div class="card-header"><h6 class="card-title mb-0">A text to the caller after the call</h6></div>
            <div class="card-body">
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" role="switch" id="nightText" name="text_caller" value="1" @checked(old('text_caller', $s['text_caller']))>
                    <label class="form-check-label" for="nightText">Text the caller after a night call <span class="text-muted small">(off by default)</span></label>
                </div>
                <p class="small text-muted mb-2">
                    One short text per night call, from your connected <b>WhatsApp Lite</b> number
                    ({{ $whatsappNumbers ? $whatsappNumbers.' connected now' : 'none connected now' }}); if that is not possible, by <b>Setu-SMS</b>
                    ({{ $smsLinked ? 'linked' : 'not linked here' }}), where only the first paragraph is sent. Never twice for the same call, once per caller in 12 hours,
                    never to your own team's numbers or to a lead whose AI switch is off, and Setu-SMS skips anyone who texted STOP.
                </p>
                <label class="form-label small">Wording <span class="text-muted">({company} becomes your company name)</span></label>
                <textarea name="text_template" rows="4" maxlength="700" class="form-control form-control-sm">{{ old('text_template', $s['text_template']) }}</textarea>
            </div>
            <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary btn-sm">Save and send to Telecaller</button></div>
        </div>
    </form>
    <form id="nightPushForm" method="POST" action="{{ route('telecaller.night.push') }}">@csrf</form>

    <div class="card mb-3 h-auto">
        <div class="card-header d-flex align-items-center gap-2">
            <h6 class="card-title mb-0">Phones that answer</h6>
            <span class="small text-muted ms-auto">As Telecaller reports them. Switch a phone on in Telecaller → Devices → Night answering.</span>
        </div>
        <div class="card-body p-0">
            @if (! $remote['ok'])
                <div class="alert alert-warning small m-3">The phone list comes from Telecaller and it could not be read: {{ $remote['error'] }}</div>
            @else
                <div class="table-responsive">
                <table class="table table-sm mb-0 small align-middle">
                    <thead><tr><th>Phone</th><th>Person</th><th>Switched on</th><th>Ready</th><th>Checked</th></tr></thead>
                    <tbody>
                    @forelse ($remote['devices'] as $d)
                        <tr>
                            <td>{{ $d['name'] ?: '—' }} @if ($d['model'] && ! str_contains($d['name'], $d['model']))<span class="text-muted">{{ $d['model'] }}</span>@endif</td>
                            <td>{{ $d['agent'] ?: '—' }}</td>
                            <td>@if ($d['night_enabled'])<span class="badge bg-success">On</span>@else<span class="badge bg-secondary">Off</span>@endif</td>
                            <td>
                                @if ($d['ready'])<span class="badge bg-success">Ready</span>
                                @elseif ($d['night_enabled'])<span class="badge bg-danger">Not ready</span> <span class="text-danger">{{ implode('; ', $d['problems']) }}</span>
                                @else<span class="text-muted">{{ $d['problems'] ? implode('; ', $d['problems']) : 'not checked' }}</span>@endif
                            </td>
                            <td class="text-nowrap text-muted">{{ $d['checked_at'] ? \Illuminate\Support\Carbon::parse($d['checked_at'])->diffForHumans() : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Telecaller reports no phones for this company yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            @endif
        </div>
    </div>
</div>
</div>
@endsection
