{{-- Rail item "Chats" (Kommo: Chats has its own place in the left rail). Included by admin/partials/sidebar. --}}
@php
    $pc = fn ($p) => ! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows($p);
    $chShow = $pc('inbox.view') || $pc('integrations.view') || $pc('ai.manage') || $pc('telecaller.use') || $pc('insights.view') || $pc('lead_duplicates.find');
    $chOn = (request()->routeIs('social.*') && ! (request()->routeIs('social.chats') && request('channel') === 'whatsapp')) || request()->routeIs('pro.*');
    $chUnread = 0;
    try {
        if ($pc('inbox.view') && class_exists(\App\WaLite\Models\WaLiteChat::class)) {
            $chUnread += (int) \App\WaLite\Models\WaLiteChat::whereIn('account_id', \App\WaLite\Services\Access::accounts()->pluck('id'))->sum('unread_count');
        }
        $chUnread += (int) \App\Social\Models\SocialThread::where('admin_id', (int) (auth()->user()->admin_id ?? auth()->id()))->sum('unread_count');
    } catch (\Throwable $e) { /* tables not migrated yet */ }
@endphp
@if ($chShow)
<li class="nav-item" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Chats">
    <a class="menu-link {{ $chOn ? 'active' : '' }}" href="#chatsTab" role="tab" aria-controls="chatsTab" aria-selected="{{ $chOn ? 'true' : 'false' }}" data-bs-toggle="tab">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path opacity="0.5" d="M12 21C16.9706 21 21 16.9706 21 12C21 7.02944 16.9706 3 12 3C7.02944 3 3 7.02944 3 12C3 13.6 3.42 15.1 4.15 16.4L3 21L7.6 19.85C8.9 20.58 10.4 21 12 21Z" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linejoin="round"/>
            <path d="M8 10.5H16M8 14H13" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"/>
        </svg>
        @if ($chUnread)<span class="sui-rail-badge">{{ $chUnread > 99 ? '99+' : $chUnread }}</span>@endif
    </a>
</li>
@endif
