@extends(config('setupro.layout'))

@section(config('setupro.layout_section'))
{{-- Find lead opens full screen on this page (setu-pro.js); this is what shows behind it. --}}
<div class="pro-page">
    <div class="pro-page-head"><h3>Find a lead</h3></div>
    <p class="pro-muted">Search the whole company by mobile number, email or name.</p>
    <button type="button" class="btn btn-primary" onclick="window.SetuPro && SetuPro.openLookup(@json($q))">Open search</button>
</div>
@endsection
