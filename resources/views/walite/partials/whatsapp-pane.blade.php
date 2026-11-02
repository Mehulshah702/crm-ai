{{-- Second-level menu for the "WhatsApp" rail item: everything WhatsApp in one place. --}}
@php
    $waPc = fn ($p) => ! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows($p);
    $waOn = request()->routeIs('walite.*') || request()->routeIs('groups.*') || (request()->routeIs('social.chats') && request('channel') === 'whatsapp');
    $waGroups = Route::has('groups.index') && $waPc('whatsapp_lite.groups');
    $waGroupUnread = 0;
    try {
        if ($waGroups) {
            $ids = \App\SetuGroups\Services\Groups::visibleIds();
            $waGroupUnread = $ids ? (int) \Illuminate\Support\Facades\DB::table('walite_group_messages as m')
                ->leftJoin('walite_group_reads as r', fn ($j) => $j->on('r.group_id', '=', 'm.group_id')->where('r.user_id', auth()->id()))
                ->whereIn('m.group_id', $ids)->where('m.from_me', 0)->where('m.is_history', 0)
                ->where(fn ($w) => $w->whereNull('r.read_at')->orWhereColumn('m.sent_at', '>', 'r.read_at'))->count() : 0;
        }
    } catch (\Throwable $e) { /* tables not migrated yet */ }
@endphp
@if (Route::has('walite.accounts.index'))
<div class="tab-pane fade {{ $waOn ? 'show active' : '' }}" id="whatsappTab" role="tabpanel" tabindex="0">
    <nav class="app-navbar" data-simplebar>
        <ul class="side-menubar">
            <li class="menu-heading"><span class="menu-label">WhatsApp</span></li>
            @if ($waPc('inbox.view') && Route::has('social.chats'))
            <li class="menu-item">
                <a class="menu-link {{ request()->routeIs('social.chats') && request('channel') === 'whatsapp' ? 'active' : '' }}" href="{{ route('social.chats', ['channel' => 'whatsapp']) }}">
                    <i class="fab fa-whatsapp"></i><span class="menu-label">Chats</span>
                </a>
            </li>
            @endif
            @if ($waGroups)
            <li class="menu-item">
                <a class="menu-link {{ request()->routeIs('groups.index') && ! request('settings') ? 'active' : '' }}" href="{{ route('groups.index') }}">
                    <i class="fi fi-rr-users"></i><span class="menu-label">Groups</span>
                    @if ($waGroupUnread)<span class="badge rounded-pill bg-success ms-auto">{{ $waGroupUnread > 99 ? '99+' : $waGroupUnread }}</span>@endif
                </a>
            </li>
            @endif

            @if ($waPc('inbox.view') || $waPc('whatsapp_lite.salesbot') || $waPc('whatsapp_lite.broadcasts'))
            <li class="menu-heading"><span class="menu-label">Automation</span></li>
            @endif
            @if ($waPc('inbox.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('walite.templates.*') ? 'active' : '' }}" href="{{ route('walite.templates.index') }}"><i class="fi fi-rr-comment-alt"></i><span class="menu-label">Templates</span></a></li>
            @endif
            @if ($waPc('whatsapp_lite.salesbot'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('walite.bots.*') ? 'active' : '' }}" href="{{ route('walite.bots.index') }}"><i class="fi fi-rr-robot"></i><span class="menu-label">Salesbot</span></a></li>
            @endif
            @if ($waPc('whatsapp_lite.broadcasts'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('walite.broadcasts.*') ? 'active' : '' }}" href="{{ route('walite.broadcasts.index') }}"><i class="fi fi-rr-megaphone"></i><span class="menu-label">Broadcasts</span></a></li>
            @endif

            <li class="menu-heading"><span class="menu-label">Settings</span></li>
            @if ($waPc('inbox.view'))
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('walite.accounts.*') ? 'active' : '' }}" href="{{ route('walite.accounts.index') }}"><i class="fi fi-rr-mobile-notch"></i><span class="menu-label">Numbers</span></a></li>
            @endif
            @if ($waGroups)
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('groups.index') && request('settings') === 'choose' ? 'active' : '' }}" href="{{ route('groups.index', ['settings' => 'choose']) }}"><i class="fi fi-rr-users-medical"></i><span class="menu-label">Groups to share</span></a></li>
            <li class="menu-item"><a class="menu-link {{ request()->routeIs('groups.index') && request('settings') === '1' ? 'active' : '' }}" href="{{ route('groups.index', ['settings' => 1]) }}"><i class="fi fi-rr-share"></i><span class="menu-label">Groups &amp; shared leads</span></a></li>
            @endif
            @if (Route::has('pro.ai-connector') && $waPc('ai.manage'))
            <li class="menu-item"><a class="menu-link" href="{{ route('pro.ai-connector') }}"><i class="fi fi-rr-magic-wand"></i><span class="menu-label">AI reply suggestions</span></a></li>
            @endif
        </ul>
    </nav>
</div>
@endif
