@extends(config('setupro.layout'))

@section(config('setupro.layout_section'))
@php
    $inr = fn ($v) => '₹'.number_format((float) $v, 0, '.', ',');
    $who = $userId ? ($users[$userId] ?? '') : ($manager ? 'Whole team' : '');
    $maxFunnel = max(1, collect($funnel)->max('n') ?: 1);
@endphp
<div class="pro-page">
    <div class="pro-page-head">
        <h3>Sales insights</h3>
        <span class="pro-pill">{{ $manager ? $who : 'My work' }}</span>
        <div class="ms-auto">
            @if ($manager)
                <select class="form-select form-select-sm" style="width:auto" onchange="location.href='{{ route('pro.insights') }}' + (this.value ? '?user_id=' + this.value : '')" aria-label="Show insights for">
                    <option value="">Whole team</option>
                    @foreach ($users as $id => $name)<option value="{{ $id }}" @selected($userId == $id)>{{ $name }}</option>@endforeach
                </select>
            @endif
            <button type="button" class="btn btn-sm btn-primary" id="proCoach" style="background:var(--pro-ai);border-color:var(--pro-ai)">✨ AI coach</button>
        </div>
    </div>

    <div class="pro-kpis">
        <div class="pro-kpi"><b>{{ $me['open'] }}</b><span>Open leads · {{ $inr($me['open_value']) }}</span></div>
        <div class="pro-kpi {{ $me['stale'] ? 'is-bad' : 'is-good' }}"><b>{{ $me['stale'] }}</b><span>Not contacted for {{ $staleDays }}+ days</span></div>
        <div class="pro-kpi {{ $me['overdue_tasks'] ? 'is-bad' : '' }}"><b>{{ $me['overdue_tasks'] }}</b><span>Overdue tasks</span></div>
        <div class="pro-kpi"><b>{{ $me['today_tasks'] }}</b><span>Tasks due today</span></div>
        <div class="pro-kpi {{ $me['unanswered_chats'] ? 'is-bad' : '' }}"><b>{{ $me['unanswered_chats'] }}</b><span>Unread WhatsApp chats</span></div>
        <div class="pro-kpi"><b>{{ $me['touched_7d'] }}</b><span>Leads worked on, 7 days</span></div>
        <div class="pro-kpi"><b>{{ $me['calls_7d'] }}</b><span>Calls, 7 days · {{ $me['talk_min_7d'] }} min</span></div>
        <div class="pro-kpi is-good"><b>{{ $me['won_30d'] }}</b><span>Won, 30 days ({{ $me['lost_30d'] }} lost)</span></div>
    </div>
    @if ($manager && ! $userId)<p class="pro-muted mt-n2 mb-3">The numbers above are yours. The team table below shows everyone.</p>@endif

    <div class="pro-card" id="proCoachCard" hidden><h5>✨ AI coach</h5><div class="pro-card-body pro-coach" id="proCoachText"></div></div>

    @if ($team)
    <div class="pro-card">
        <h5>Team this week</h5>
        <div class="pro-card-body p-0" style="overflow-x:auto">
            <table class="pro-table">
                <thead><tr><th>Person</th><th class="num">Open leads</th><th class="num">Value</th><th class="num">Quiet {{ $staleDays }}d+</th><th class="num">Worked on 7d</th>
                    <th class="num">Overdue tasks</th><th class="num">Unread chats</th><th class="num">Calls 7d</th><th class="num">New 7d</th><th class="num">Won 30d</th><th class="num">Lost 30d</th></tr></thead>
                <tbody>
                @foreach ($team as $t)
                    <tr>
                        <td><a href="{{ route('pro.insights', ['user_id' => $t['user_id']]) }}">{{ $t['name'] }}</a></td>
                        <td class="num">{{ $t['open'] }}</td><td class="num">{{ $inr($t['open_value']) }}</td>
                        <td class="num" style="{{ $t['stale'] ? 'color:var(--pro-red);font-weight:700' : '' }}">{{ $t['stale'] }}</td>
                        <td class="num">{{ $t['touched_7d'] }}</td>
                        <td class="num" style="{{ $t['overdue_tasks'] ? 'color:var(--pro-red);font-weight:700' : '' }}">{{ $t['overdue_tasks'] }}</td>
                        <td class="num">{{ $t['unanswered_chats'] }}</td><td class="num">{{ $t['calls_7d'] }}</td><td class="num">{{ $t['new_7d'] }}</td>
                        <td class="num">{{ $t['won_30d'] }}</td><td class="num">{{ $t['lost_30d'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    <div class="pro-grid2">
        <div class="pro-card">
            <h5>Call these leads <span class="pro-muted fw-normal">— no calls, messages or notes for {{ $staleDays }}+ days</span></h5>
            <div class="pro-card-body p-0">
                @if ($stale)
                <table class="pro-table">
                    <thead><tr><th>Lead</th>@if (! $userId)<th>Owner</th>@endif<th>Stage</th><th class="num">Quiet</th><th>Last activity</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($stale as $l)
                        <tr>
                            <td><a href="{{ $l['url'] }}"><b>{{ $l['title'] }}</b></a></td>
                            @if (! $userId)<td>{{ $l['owner'] }}</td>@endif
                            <td>{{ $l['stage'] }}</td>
                            <td class="num" style="color:var(--pro-red);font-weight:700">{{ $l['days'] }}d</td>
                            <td class="pro-muted">{{ \Illuminate\Support\Str::limit($l['last'], 90) }}</td>
                            <td><button type="button" class="btn btn-sm btn-light border" data-ask-lead="{{ $l['id'] }}" title="What should I say?">✨</button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @else
                    <div class="pro-empty pro-ok"><b>All caught up.</b> Every open lead had activity in the last {{ $staleDays }} days.</div>
                @endif
            </div>
        </div>
        <div class="pro-card">
            <h5>Open leads by stage</h5>
            <div class="pro-card-body p-0">
                <table class="pro-table">
                    <thead><tr><th>Pipeline › stage</th><th class="num">Leads</th><th></th><th class="num">Value</th></tr></thead>
                    <tbody>
                    @forelse ($funnel as $f)
                        <tr><td>{{ $f['pipeline'] }} › <b>{{ $f['stage'] }}</b></td><td class="num">{{ $f['n'] }}</td>
                            <td style="width:30%"><div class="pro-bar"><i style="width:{{ round($f['n'] / $maxFunnel * 100) }}%"></i></div></td><td class="num">{{ $inr($f['value']) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="pro-empty">No open leads.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('proCoach');
    btn.addEventListener('click', async function () {
        @if (! $aiReady)
            Swal.fire({ icon: 'info', title: 'AI is not connected yet', text: @json(\App\SetuPro\Services\Ai::whyNotReady()) }); return;
        @endif
        btn.disabled = true; btn.textContent = '✨ Thinking…';
        const card = document.getElementById('proCoachCard'), out = document.getElementById('proCoachText');
        try {
            const r = await fetch(@json(route('pro.coach')), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: JSON.stringify({ user_id: @json($userId) }) });
            const d = await r.json();
            if (!r.ok) throw new Error(d.error || 'Failed');
            card.hidden = false;
            out.innerHTML = d.text.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c])).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/^#{1,4} (.+)$/gm, '<b>$1</b>').replace(/\n/g, '<br>');
        } catch (e) { Swal.fire({ icon: 'error', title: e.message }); }
        btn.disabled = false; btn.textContent = '✨ AI coach';
    });
    document.querySelectorAll('[data-ask-lead]').forEach((b) => b.addEventListener('click', () => window.SetuPro && SetuPro.ask('This lead has gone quiet. Why should I call now and what exactly should I say?', +b.dataset.askLead)));
});
</script>
@endsection
