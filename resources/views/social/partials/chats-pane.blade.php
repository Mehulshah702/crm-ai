{{-- Second-level menu for "Chats": inbox, WhatsApp Lite tools and social channels. --}}
@php($chOn = request()->routeIs('social.*') || request()->routeIs('walite.*') || request()->routeIs('pro.*'))
@php($pc = fn ($p) => ! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows($p))
<div class="tab-pane fade {{ $chOn ? 'show active' : '' }}" id="chatsTab" role="tabpanel" tabindex="0">
    <nav class="app-navbar" data-simplebar>
        <ul class="side-menubar">
            @if ($pc('inbox.view'))<li class="menu-heading"><span class="menu-label">Chats</span></li>@endif
            @if ($pc('inbox.view'))
            <li class="menu-item">
                <a class="menu-link {{ request()->routeIs('social.chats') ? 'active' : '' }}" href="{{ route('social.chats') }}">
                    <i class="fi fi-rr-comments"></i><span class="menu-label">All chats</span>
                </a>
            </li>
            @endif
            @if (Route::has('walite.inbox'))
            @if ($pc('inbox.view'))
            <li class="menu-item">
                <a class="menu-link {{ request()->routeIs('walite.inbox') ? 'active' : '' }}" href="{{ route('walite.inbox') }}">
                    <i class="fab fa-whatsapp"></i><span class="menu-label">WhatsApp inbox</span>
                </a>
            </li>
            @endif
            @if ($pc('inbox.view'))<li class="menu-heading"><span class="menu-label">WhatsApp Lite</span></li>@endif
            @if ($pc('inbox.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('walite.accounts.*') ? 'active' : '' }}" href="{{ route('walite.accounts.index') }}"><i class="fi fi-rr-mobile-notch"></i><span class="menu-label">Numbers</span></a></li>
            @endif
            @if ($pc('inbox.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('walite.templates.*') ? 'active' : '' }}" href="{{ route('walite.templates.index') }}"><i class="fi fi-rr-comment-alt"></i><span class="menu-label">Templates</span></a></li>
            @endif
            @if ($pc('whatsapp_lite.salesbot'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('walite.bots.*') ? 'active' : '' }}" href="{{ route('walite.bots.index') }}"><i class="fi fi-rr-robot"></i><span class="menu-label">Salesbot</span></a></li>
            @endif
            @if ($pc('whatsapp_lite.broadcasts'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('walite.broadcasts.*') ? 'active' : '' }}" href="{{ route('walite.broadcasts.index') }}"><i class="fi fi-rr-megaphone"></i><span class="menu-label">Broadcasts</span></a></li>
            @endif
            @endif
            @if (Route::has('pro.ai-connector'))
            @if ($pc('ai.manage') || $pc('telecaller.use') || $pc('insights.view') || $pc('lead_duplicates.find'))<li class="menu-heading"><span class="menu-label">AI &amp; calls</span></li>@endif
            @if ($pc('ai.manage'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('pro.ai-connector') ? 'active' : '' }}" href="{{ route('pro.ai-connector') }}"><i class="fi fi-rr-magic-wand"></i><span class="menu-label">Setu AI connector</span></a></li>
            @endif
            @if ($pc('telecaller.use'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('pro.telecaller') ? 'active' : '' }}" href="{{ route('pro.telecaller') }}"><i class="fi fi-rr-phone-call"></i><span class="menu-label">Telecaller app</span></a></li>
            @endif
            @if ($pc('insights.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('pro.insights') ? 'active' : '' }}" href="{{ route('pro.insights') }}"><i class="fi fi-rr-chart-histogram"></i><span class="menu-label">Sales insights</span></a></li>
            @endif
            @if ($pc('lead_duplicates.find'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('pro.lookup') ? 'active' : '' }}" href="{{ route('pro.lookup') }}"><i class="fi fi-rr-users-alt"></i><span class="menu-label">Find lead</span></a></li>
            @endif
            @endif
            @if ($pc('integrations.view'))<li class="menu-heading"><span class="menu-label">Channels</span></li>@endif
            @if ($pc('integrations.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('social.integrations') && request('open') === 'instagram' ? 'active' : '' }}" href="{{ route('social.integrations', ['open' => 'instagram']) }}"><i class="fab fa-instagram"></i><span class="menu-label">Instagram</span></a></li>
            @endif
            @if ($pc('integrations.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('social.integrations') && request('open') === 'facebook' ? 'active' : '' }}" href="{{ route('social.integrations', ['open' => 'facebook']) }}"><i class="fab fa-facebook-messenger"></i><span class="menu-label">Facebook Messenger</span></a></li>
            @endif
            @if ($pc('integrations.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('social.integrations') && in_array(request('open'), ['facebook_leads', 'linkedin', 'indiamart']) ? 'active' : '' }}" href="{{ route('social.integrations', ['open' => 'facebook_leads']) }}"><i class="fi fi-rr-form"></i><span class="menu-label">Lead forms</span></a></li>
            @endif
            @if ($pc('integrations.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('social.integrations') && ! request('open') ? 'active' : '' }}" href="{{ route('social.integrations') }}"><i class="fi fi-rr-apps"></i><span class="menu-label">All integrations</span></a></li>
            @endif
        </ul>
    </nav>
</div>
