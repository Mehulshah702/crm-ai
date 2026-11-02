@extends(config('walite.layout'))

@section(config('walite.layout_section'))
@include('walite.studio._style')
@php
    $runPill = ['running' => 'is-green', 'waiting_reply' => '', 'waiting_time' => 'is-amber', 'done' => 'is-grey', 'stopped' => 'is-grey', 'failed' => 'is-red'];
    $runLabel = ['running' => 'Running', 'waiting_reply' => 'Waiting for reply', 'waiting_time' => 'Waiting', 'done' => 'Finished', 'stopped' => 'Stopped', 'failed' => 'Failed'];
@endphp
<div class="container-fluid wls">
    @include('walite.studio._tabs')
    <div class="wls-head">
        <div>
            <h4>Salesbot</h4>
            <p>Automatic WhatsApp conversations: greet new contacts, answer common questions, qualify leads and hand them to your team.</p>
        </div>
        @if ($isAdmin)<a href="{{ route('walite.bots.create') }}" class="btn btn-primary btn-sm ms-auto"><i class="fi fi-rr-plus"></i> New Salesbot</a>@endif
    </div>

    @if ($bots->isEmpty())
        <div class="wls-card wls-empty">
            <b>No Salesbot yet</b>
            A good first bot: when a new contact writes, greet them, ask what they need, send the catalogue or price list, and create a call task for the owner.
            @if ($isAdmin)<div class="mt-3"><a href="{{ route('walite.bots.create') }}" class="btn btn-primary btn-sm">Start from that example</a></div>@endif
        </div>
    @else
        <div class="wls-card mb-4">
            <table class="wls-table">
                <thead><tr><th style="width:60px">On</th><th>Bot</th><th>Starts when</th><th>Steps</th><th>Conversations</th><th></th></tr></thead>
                <tbody>
                @foreach ($bots as $bot)
                    <tr>
                        <td><button type="button" class="wls-switch {{ $bot->is_active ? 'is-on' : '' }}" data-toggle="{{ $bot->id }}" aria-pressed="{{ $bot->is_active ? 'true' : 'false' }}" aria-label="Switch {{ $bot->name }} {{ $bot->is_active ? 'off' : 'on' }}" @unless($isAdmin) disabled @endunless></button></td>
                        <td class="fw-bold">{{ $bot->name }}</td>
                        <td>
                            {{ \App\WaLite\Automation\Models\Bot::TRIGGERS[$bot->trigger] ?? $bot->trigger }}
                            @if ($bot->trigger === 'keyword')<div class="small text-muted">{{ \Illuminate\Support\Str::limit($bot->trigger_config['keywords'] ?? '', 60) }}</div>@endif
                        </td>
                        <td>{{ count($bot->steps ?? []) }}</td>
                        <td>{{ $bot->runs_count }} @if (($active[$bot->id] ?? 0) > 0)<span class="wls-pill is-green ms-1">{{ $active[$bot->id] }} active</span>@endif</td>
                        <td class="text-end">@if ($isAdmin)<a class="btn btn-sm btn-light border" href="{{ route('walite.bots.edit', $bot) }}"><i class="fi fi-rr-pencil"></i> Edit</a>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <h6 class="fw-bold mb-2">Recent conversations</h6>
        <div class="wls-card">
            @if ($runs->isEmpty())
                <div class="wls-empty">No conversations yet. They appear here as soon as a bot starts.</div>
            @else
            <table class="wls-table">
                <thead><tr><th>Started</th><th>Bot</th><th>Lead / number</th><th>Status</th><th>Last activity</th><th></th></tr></thead>
                <tbody>
                @foreach ($runs as $run)
                    <tr>
                        <td class="text-nowrap">{{ $run->created_at->format('d M, h:i A') }}</td>
                        <td>{{ $run->bot->name ?? 'Deleted bot' }}</td>
                        <td>{{ $run->lead_id ? ($leadTitles[$run->lead_id] ?? 'Lead #'.$run->lead_id) : '+'.$run->phone }}</td>
                        <td><span class="wls-pill {{ $runPill[$run->status] ?? '' }}">{{ $runLabel[$run->status] ?? $run->status }}</span>
                            @if ($run->last_error)<div class="small text-danger">{{ $run->last_error }}</div>@endif</td>
                        <td class="small text-muted">
                            <details><summary>{{ \Illuminate\Support\Str::limit(collect($run->log)->last(), 70) }}</summary>
                                <ol class="mb-0 mt-1 ps-3">@foreach ((array) $run->log as $line)<li>{{ $line }}</li>@endforeach</ol></details>
                        </td>
                        <td class="text-end">@if (in_array($run->status, \App\WaLite\Automation\Models\BotRun::ACTIVE, true))<button class="btn btn-sm btn-light border" data-stop="{{ $run->id }}">Stop</button>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </div>
    @endif
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const post = (url) => fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } }).then((r) => r.json());
    document.querySelectorAll('[data-toggle]').forEach((b) => b.addEventListener('click', async () => {
        const d = await post(@json(url('walite/bots')) + '/' + b.dataset.toggle + '/toggle');
        b.classList.toggle('is-on', !!d.is_active); b.setAttribute('aria-pressed', d.is_active ? 'true' : 'false');
    }));
    document.querySelectorAll('[data-stop]').forEach((b) => b.addEventListener('click', async () => {
        await post(@json(url('walite/bot-runs')) + '/' + b.dataset.stop + '/stop'); location.reload();
    }));
});
</script>
@endsection
