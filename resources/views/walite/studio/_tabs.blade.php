{{-- Shared header for the WhatsApp Lite section: one place to move between inbox, numbers and automation. --}}
<nav class="wls-tabs" aria-label="WhatsApp Lite">
    <a href="{{ route('social.chats', ['channel' => 'whatsapp']) }}"><i class="fab fa-whatsapp"></i> Chats</a>
    @if (Route::has('groups.index'))<a href="{{ route('groups.index') }}" class="{{ request()->routeIs('groups.*') ? 'is-on' : '' }}"><i class="fi fi-rr-users"></i> Groups</a>@endif
    <a href="{{ route('walite.templates.index') }}" class="{{ request()->routeIs('walite.templates.*') ? 'is-on' : '' }}"><i class="fi fi-rr-comment-alt"></i> Templates</a>
    <a href="{{ route('walite.bots.index') }}" class="{{ request()->routeIs('walite.bots.*') ? 'is-on' : '' }}"><i class="fi fi-rr-robot"></i> Salesbot</a>
    <a href="{{ route('walite.broadcasts.index') }}" class="{{ request()->routeIs('walite.broadcasts.*') ? 'is-on' : '' }}"><i class="fi fi-rr-megaphone"></i> Broadcasts</a>
    <a href="{{ route('walite.accounts.index') }}" class="{{ request()->routeIs('walite.accounts.*') ? 'is-on' : '' }}"><i class="fi fi-rr-mobile-notch"></i> Numbers</a>
</nav>
