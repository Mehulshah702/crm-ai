{{-- WhatsApp Lite links for SetuCRM's sidebar (Dashboard menu). Included from admin/partials/sidebar. --}}
@php
    $wlUnread = 0;
    try {
        $wlUnread = (int) \App\WaLite\Models\WaLiteChat::whereIn('account_id', \App\WaLite\Services\Access::accounts()->pluck('id'))->sum('unread_count');
    } catch (\Throwable $e) { /* tables not migrated yet */ }
@endphp
                                <li class="menu-item">
                                    <a class="menu-link {{ request()->routeIs('walite.inbox') ? 'active' : '' }}" href="{{ route('walite.inbox') }}" role="button">
                                        <i class="fab fa-whatsapp"></i>
                                        <span class="menu-label">WhatsApp Inbox</span>
                                        @if ($wlUnread)<span class="badge rounded-pill bg-success ms-auto">{{ $wlUnread }}</span>@endif
                                    </a>
                                </li>
                                @if (Route::has('groups.index') && (! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows('whatsapp_lite.groups')))
                                <li class="menu-item">
                                    <a class="menu-link {{ request()->routeIs('groups.*') ? 'active' : '' }}" href="{{ route('groups.index') }}" role="button">
                                        <i class="fi fi-rr-users"></i>
                                        <span class="menu-label">WhatsApp Groups</span>
                                    </a>
                                </li>
                                @endif
                                <li class="menu-item">
                                    <a class="menu-link {{ request()->routeIs('walite.accounts.*') ? 'active' : '' }}" href="{{ route('walite.accounts.index') }}" role="button">
                                        <i class="fi fi-rr-mobile-notch"></i>
                                        <span class="menu-label">WhatsApp Lite</span>
                                    </a>
                                </li>
                                <li class="menu-item">
                                    <a class="menu-link {{ request()->routeIs('walite.templates.*', 'walite.bots.*', 'walite.broadcasts.*') ? 'active' : '' }}" href="{{ route('walite.bots.index') }}" role="button">
                                        <i class="fi fi-rr-robot"></i>
                                        <span class="menu-label">Salesbot &amp; broadcasts</span>
                                    </a>
                                </li>
