{{-- Under the pipeline list in the Pipeline menu (Setu Pro). Each item follows the Roles screen. --}}
@php($pc = fn ($p) => \App\SetuPro\Services\Perm::allows($p))
@if ($pc('inbox.view') || $pc('lead_duplicates.find') || $pc('insights.view'))
<li class="menu-heading mt-2"><span class="menu-label">Work</span></li>
@endif
@if (Route::has('social.chats') && $pc('inbox.view'))
<li class="menu-item">
    <a class="menu-link {{ request()->routeIs('social.chats') ? 'active' : '' }}" href="{{ route('social.chats', ['channel' => 'whatsapp']) }}">
        <i class="fab fa-whatsapp" style="color:#25D366"></i><span class="menu-label">WhatsApp inbox</span>
    </a>
</li>
@endif
@if ($pc('lead_duplicates.find'))
<li class="menu-item">
    <a class="menu-link {{ request()->routeIs('pro.lookup') ? 'active' : '' }}" href="{{ route('pro.lookup') }}" onclick="if (window.SetuPro) { event.preventDefault(); SetuPro.openLookup(''); }">
        <i class="fi fi-rr-users-alt"></i><span class="menu-label">Find lead</span>
    </a>
</li>
@endif
@if ($pc('insights.view'))
<li class="menu-item">
    <a class="menu-link {{ request()->routeIs('pro.insights') ? 'active' : '' }}" href="{{ route('pro.insights') }}">
        <i class="fi fi-rr-chart-histogram"></i><span class="menu-label">Sales insights</span>
    </a>
</li>
@endif
@if ($pc('ai.manage') || $pc('telecaller.use'))
<li class="menu-heading mt-2"><span class="menu-label">AI &amp; calls</span></li>
@endif
@if ($pc('ai.manage'))
<li class="menu-item">
    <a class="menu-link {{ request()->routeIs('pro.ai-connector') ? 'active' : '' }}" href="{{ route('pro.ai-connector') }}">
        <i class="fi fi-rr-magic-wand"></i><span class="menu-label">Setu AI connector</span>
    </a>
</li>
@endif
@if ($pc('telecaller.use'))
<li class="menu-item">
    <a class="menu-link {{ request()->routeIs('pro.telecaller') ? 'active' : '' }}" href="{{ route('pro.telecaller') }}">
        <i class="fi fi-rr-phone-call"></i><span class="menu-label">Telecaller app</span>
    </a>
</li>
@endif
