{{-- Rail item "WhatsApp": its own section with inbox, groups, automation and settings. Included by admin/partials/sidebar. --}}
@php
    $waPc = fn ($p) => ! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows($p);
    $waShow = Route::has('walite.accounts.index') && ($waPc('inbox.view') || $waPc('whatsapp_lite.groups'));
    $waOn = request()->routeIs('walite.*') || request()->routeIs('groups.*') || (request()->routeIs('social.chats') && request('channel') === 'whatsapp');
    $waUnread = 0;
    try {
        if ($waShow && $waPc('inbox.view')) {
            $waUnread = (int) \App\WaLite\Models\WaLiteChat::whereIn('account_id', \App\WaLite\Services\Access::accounts()->pluck('id'))->sum('unread_count');
        }
    } catch (\Throwable $e) { /* tables not migrated yet */ }
@endphp
@if ($waShow)
<li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="WhatsApp">
    <a class="menu-link {{ $waOn ? 'active' : '' }}" href="#whatsappTab" role="tab" aria-controls="whatsappTab" aria-selected="{{ $waOn ? 'true' : 'false' }}" data-bs-toggle="tab">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path opacity="0.5" d="M12 21a9 9 0 1 0-7.8-4.5L3 21l4.6-1.2A9 9 0 0 0 12 21Z" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linejoin="round"/>
            <path d="M9 8.2c.3-.6.6-.6 1-.6.2 0 .4 0 .5.4l.6 1.5c.1.2 0 .4-.1.6l-.4.5c-.1.1-.1.3 0 .5.5.9 1.3 1.7 2.3 2.2.2.1.4.1.5-.1l.5-.6c.2-.2.4-.2.6-.1l1.4.7c.2.1.4.2.4.4 0 .4-.1 1-.6 1.4-.5.4-1.4.6-2.6.1-1.6-.6-3.2-2.1-3.9-3.6-.6-1.2-.5-2.3-.2-2.7Z" fill="var(--bs-heading-color)"/>
        </svg>
        @if ($waUnread)<span class="sui-rail-badge">{{ $waUnread > 99 ? '99+' : $waUnread }}</span>@endif
    </a>
</li>
@endif
