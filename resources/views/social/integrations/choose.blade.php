@extends(config('social.layout'))

@section(config('social.layout_section'))
<div class="py-4" style="max-width:720px">
    <h4 class="fw-bold mb-1">Choose what to connect — {{ $label }}</h4>
    <p class="text-muted small mb-3">
        @if ($kind === 'instagram') Pick the Facebook Pages whose linked Instagram professional account should send DMs to SetuCRM.
        @elseif ($kind === 'facebook_leads') Pick the Pages that run your lead ads. New form submissions become leads.
        @else Pick the Pages whose Messenger conversations should come into SetuCRM. @endif
    </p>
    @if (! $pages)
        <div class="alert alert-warning small">Facebook returned no Pages. Make sure you are an admin of the Page and allowed SetuCRM to see it, then <a href="{{ route('social.meta.connect', ['kind' => $kind]) }}">try again</a>.</div>
    @else
    <form method="POST" action="{{ route('social.meta.save') }}" class="border rounded-2 overflow-hidden">
        @csrf
        <input type="hidden" name="kind" value="{{ $kind }}">
        @foreach ($pages as $p)
            @php($ig = $p['instagram_business_account'] ?? null)
            <label class="d-flex align-items-center gap-3 px-3 py-2 border-bottom m-0" style="cursor:pointer">
                <input type="checkbox" class="form-check-input m-0" name="pages[]" value="{{ $p['id'] }}" @disabled($kind === 'instagram' && ! $ig) @checked(count($pages) === 1)>
                <span class="flex-grow-1">
                    <b>{{ $p['name'] }}</b>
                    @if ($kind === 'instagram')
                        <small class="d-block text-muted">{{ $ig ? 'Instagram: @'.($ig['username'] ?? $ig['id']) : 'No Instagram professional account linked to this Page' }}</small>
                    @endif
                </span>
            </label>
        @endforeach
        <div class="d-flex gap-2 p-3">
            <button class="btn btn-primary btn-sm">Connect selected</button>
            <a href="{{ route('social.integrations') }}" class="btn btn-light border btn-sm">Cancel</a>
        </div>
    </form>
    @endif
</div>
@endsection
