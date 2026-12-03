{{--
    "Setu-SMS link": is Setu-SMS in step with this account? Setu-SMS keeps its OWN copy of people, leads and contacts (docs/setu-sms-sync.md) and asks for changes.
    $link = App\SetuSms\Sync\Status::forCompany($adminId). Shown on the SMS Template list when the Setu-SMS link is set up.
--}}
@php
    $ago = function ($iso) {
        if (! $iso) { return null; }
        $t = \Illuminate\Support\Carbon::parse($iso);
        return $t->diffForHumans(null, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW, true);
    };
    $names = ['auth/check' => 'Sign-in checks', 'directory' => 'People, roles, templates', 'rows' => 'First load / repairs', 'changes' => 'Changes of leads and contacts',
        'fingerprint' => 'Audit (every 5 min)', 'render' => 'Template text', 'timeline' => 'Timeline write-backs'];
    $lastChange = $link['calls']['changes'] ?? null;
    $stale = $lastChange && \Illuminate\Support\Carbon::parse($lastChange)->lt(now()->subMinutes(5));
    $state = ! $lastChange ? ['Waiting for Setu-SMS to connect', 'secondary'] : ($stale ? ['Setu-SMS has not asked for changes for over 5 minutes', 'warning'] : ($link['waiting'] > 0 ? ['Behind by '.$link['waiting'].' change'.($link['waiting'] === 1 ? '' : 's'), 'info'] : ['In step', 'success']));
@endphp
<div class="card overflow-hidden mb-3">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="card-title mb-0"><i class="fi fi-rr-refresh me-1"></i> Setu-SMS link <span class="text-muted fw-normal small">· its own database, kept in step with this account</span></h6>
        <span class="badge bg-{{ $state[1] }}">{{ $state[0] }}</span>
    </div>
    <div class="card-body py-2">
        <div class="row g-2 small">
            @foreach ($names as $key => $label)
                <div class="col-sm-6 col-lg-4">
                    <span class="text-muted">{{ $label }}:</span>
                    {{ ($t = $ago($link['calls'][$key] ?? null)) ? $t.' ago' : 'not yet' }}
                </div>
            @endforeach
            <div class="col-sm-6 col-lg-4">
                <span class="text-muted">Last nudge to Setu-SMS:</span>
                @if ($link['nudge'])
                    {{ $ago($link['nudge']['at']) }} ago
                    @unless ($link['nudge']['ok']) <span class="text-danger">(it did not answer: it pulls every minute anyway)</span> @endunless
                @else
                    none yet
                @endif
            </div>
            <div class="col-sm-6 col-lg-4">
                <span class="text-muted">Changes waiting for it:</span> {{ $link['waiting'] }}
            </div>
        </div>
    </div>
</div>
