{{--
    SetuCRM v5 menu: seven sections, each thing in one place.
      Home · Pipeline · Contacts · WhatsApp · Chats · Automation · Settings
    Every section and item carries data-menu-sec / data-menu-item so people can hide and reorder
    them (Settings → Customize menu); window.SETU_MENU holds their layout (App\SetuUi\Menu).
--}}
@php
    $u = auth()->user();
    $pc = fn ($p) => ! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows($p);
    $has = fn ($r) => Route::has($r);
    $is = fn (...$p) => request()->routeIs(...$p);
    $setuSmsUrl = config('services.setu_sms.url');   // the Setu-SMS website (separate site, same database); empty = no link
    $isOwner = $u && ((int) $u->id === (int) ($u->admin_id ?? $u->id));
    $waChats = $is('social.chats') && request('channel') === 'whatsapp';

    // which section the current page belongs to (first match wins)
    $sections = [
        'whatsapp' => $waChats || $is('walite.*', 'groups.*', 'admin.reply-automations.*', 'admin.whatsapp.followup.*', 'admin.whatsapp-accounts.*', 'admin.bulk-action.whatsapp'),
        'home' => $is('admin.dashboard', 'admin.team-notes.*', 'admin.followup.scheduled*', 'pro.insights', 'pro.lookup'),
        'pipeline' => $is('admin.pipelines.*', 'admin.datasource.*'),
        'contacts' => $is('admin.contact.*', 'admin.product.*', 'admin.category.*'),
        'automation' => $is('admin.automation-overview.*', 'admin.stage-change-rules.*', 'admin.formula-rules.*', 'admin.followup.setup*', 'admin.followup.type*', 'admin.followup.manual*',
            'admin.bulk-action.*', 'admin.sms-template.*', 'leadmail.templates.*'),
        'settings' => $is('admin.users.*', 'admin.roles.*', 'admin.tags.*', 'admin.sources.*', 'admin.contact-types.*', 'admin.transports.*', 'admin.brandings.*',
            'admin.call-outcome-types.*', 'admin.connect-websites.*', 'admin.website-integrations.*', 'admin.webhooks.*', 'leadmail.accounts.*', 'social.integrations', 'social.meta.*',
            'admin.sms-provider.*', 'pro.ai-connector', 'pro.telecaller', 'telecaller.night*'),
        'chats' => $is('social.*'),
    ];
    $active = collect($sections)->filter()->keys()->first();

    // WhatsApp / chats unread counts
    $waUnread = 0; $socialUnread = 0; $groupUnread = 0;
    try {
        if ($has('walite.inbox') && $pc('inbox.view')) {
            $waUnread = (int) \App\WaLite\Models\WaLiteChat::whereIn('account_id', \App\WaLite\Services\Access::accounts()->pluck('id'))->sum('unread_count');
        }
        if (class_exists(\App\Social\Models\SocialThread::class) && $pc('inbox.view')) {
            $socialUnread = (int) \App\Social\Models\SocialThread::where('admin_id', (int) ($u->admin_id ?? $u->id))->sum('unread_count');
        }
        if ($has('groups.index') && $pc('whatsapp_lite.groups')) {
            $gids = \App\SetuGroups\Services\Groups::visibleIds();
            $groupUnread = $gids ? (int) \Illuminate\Support\Facades\DB::table('walite_group_messages as m')
                ->leftJoin('walite_group_reads as r', fn ($j) => $j->on('r.group_id', '=', 'm.group_id')->where('r.user_id', auth()->id()))
                ->whereIn('m.group_id', $gids)->where('m.from_me', 0)->where('m.is_history', 0)
                ->where(fn ($w) => $w->whereNull('r.read_at')->orWhereColumn('m.sent_at', '>', 'r.read_at'))->count() : 0;
        }
    } catch (\Throwable $e) { /* tables not migrated yet */ }

    $badge = fn ($n) => $n ? '<span class="badge rounded-pill bg-success ms-auto">'.($n > 99 ? '99+' : $n).'</span>' : '';
    $railCount = $waUnread + $groupUnread;
@endphp
<script>window.SETU_BOARD = {!! json_encode(['collapsed' => (object) (class_exists(\App\SetuUi\Menu::class) ? \App\SetuUi\Menu::boardFor($u) : []), 'url' => Route::has('setu-ui.board.collapse') ? route('setu-ui.board.collapse') : null,
    'toolbar' => class_exists(\App\SetuUi\Menu::class) ? (object) \App\SetuUi\Menu::toolbarFor($u) : null, 'toolbar_url' => Route::has('setu-ui.board.toolbar') ? route('setu-ui.board.toolbar') : null]) !!};</script>
<script>window.SETU_MENU = {!! json_encode(class_exists(\App\SetuUi\Menu::class) ? \App\SetuUi\Menu::layoutFor($u) : null) !!};</script>
<aside class="app-menubar-tabs" id="appMenubar">
    <div class="app-navbar-brand">
        <a class="navbar-brand-logo" href="{{ route('admin.dashboard') }}">
            <img src="{{ asset('assets/images/logo.svg') }}" alt="SetuCRM">
        </a>
    </div>
    <div class="app-navbar-tabs" data-simplebar>
        <ul class="nav" id="appMenubarTabs" role="tablist" aria-orientation="vertical">
            <li class="nav-item" data-menu-sec="home" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Home">
                <a class="menu-link {{ $active === 'home' ? 'active' : '' }}" href="#homeTab" role="tab" aria-controls="homeTab" aria-selected="{{ $active === 'home' ? 'true' : 'false' }}" data-bs-toggle="tab">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path opacity="0.5" d="M2 12.2c0-2.3 0-3.4.5-4.4.5-.9 1.5-1.5 3.4-2.7l2-1.2C9.9 2.6 10.9 2 12 2s2.1.6 4.1 1.9l2 1.2c1.9 1.2 2.9 1.8 3.4 2.7.5 1 .5 2.1.5 4.4v1.5c0 3.9 0 5.9-1.2 7.1C19.7 22 17.8 22 14 22h-4c-3.8 0-5.7 0-6.8-1.2C2 19.6 2 17.6 2 13.7v-1.5Z" stroke="var(--bs-heading-color)" stroke-width="2"/><path d="M12 15v3" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"/></svg>
                </a>
            </li>
            @can('pipeline.view')
            <li class="nav-item" data-menu-sec="pipeline" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Pipeline">
                <a class="menu-link {{ $active === 'pipeline' ? 'active' : '' }}" href="#pagesTab" role="tab" aria-controls="pagesTab" aria-selected="{{ $active === 'pipeline' ? 'true' : 'false' }}" data-bs-toggle="tab">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path opacity="0.5" d="M3 22h18" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"/><rect x="3" y="9" width="4" height="10" rx="1.4" stroke="var(--bs-heading-color)" stroke-width="2"/><rect x="10" y="5" width="4" height="14" rx="1.4" stroke="var(--bs-heading-color)" stroke-width="2"/><rect x="17" y="2" width="4" height="17" rx="1.4" stroke="var(--bs-heading-color)" stroke-width="2"/></svg>
                </a>
            </li>
            @endcan
            @canany(['category.view', 'product.view', 'contact.view'])
            <li class="nav-item" data-menu-sec="contacts" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Contacts">
                <a class="menu-link {{ $active === 'contacts' ? 'active' : '' }}" href="#appsTab" role="tab" aria-controls="appsTab" aria-selected="{{ $active === 'contacts' ? 'true' : 'false' }}" data-bs-toggle="tab">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="9" cy="8" r="3.5" stroke="var(--bs-heading-color)" stroke-width="2"/><path d="M2.5 20c.6-3.4 3.2-6 6.5-6s5.9 2.6 6.5 6" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"/><path opacity="0.5" d="M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14c1.7.8 2.8 2.9 3 6" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"/></svg>
                </a>
            </li>
            @endcanany
            @if ($has('walite.accounts.index') && ($pc('inbox.view') || $pc('whatsapp_lite.groups')))
            <li class="nav-item" data-menu-sec="whatsapp" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="WhatsApp">
                <a class="menu-link {{ $active === 'whatsapp' ? 'active' : '' }}" href="#whatsappTab" role="tab" aria-controls="whatsappTab" aria-selected="{{ $active === 'whatsapp' ? 'true' : 'false' }}" data-bs-toggle="tab">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path opacity="0.5" d="M12 21a9 9 0 1 0-7.8-4.5L3 21l4.6-1.2A9 9 0 0 0 12 21Z" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linejoin="round"/><path d="M9 8.2c.3-.6.6-.6 1-.6.2 0 .4 0 .5.4l.6 1.5c.1.2 0 .4-.1.6l-.4.5c-.1.1-.1.3 0 .5.5.9 1.3 1.7 2.3 2.2.2.1.4.1.5-.1l.5-.6c.2-.2.4-.2.6-.1l1.4.7c.2.1.4.2.4.4 0 .4-.1 1-.6 1.4-.5.4-1.4.6-2.6.1-1.6-.6-3.2-2.1-3.9-3.6-.6-1.2-.5-2.3-.2-2.7Z" fill="var(--bs-heading-color)"/></svg>
                    @if ($railCount)<span class="sui-rail-badge">{{ $railCount > 99 ? '99+' : $railCount }}</span>@endif
                </a>
            </li>
            @endif
            @if ($has('social.chats') && $pc('inbox.view'))
            <li class="nav-item" data-menu-sec="chats" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Chats">
                <a class="menu-link {{ $active === 'chats' ? 'active' : '' }}" href="#chatsTab" role="tab" aria-controls="chatsTab" aria-selected="{{ $active === 'chats' ? 'true' : 'false' }}" data-bs-toggle="tab">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path opacity="0.5" d="M12 21a9 9 0 1 0-7.9-4.6L3 21l4.6-1.2c1.3.8 2.8 1.2 4.4 1.2Z" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linejoin="round"/><path d="M8 10.5h8M8 14h5" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"/></svg>
                    @if ($socialUnread)<span class="sui-rail-badge">{{ $socialUnread > 99 ? '99+' : $socialUnread }}</span>@endif
                </a>
            </li>
            @endif
            <li class="nav-item" data-menu-sec="automation" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Automation">
                <a class="menu-link {{ $active === 'automation' ? 'active' : '' }}" href="#automationTab" role="tab" aria-controls="automationTab" aria-selected="{{ $active === 'automation' ? 'true' : 'false' }}" data-bs-toggle="tab">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8Z" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
            </li>
            <li class="nav-item-hr"></li>
            <li class="nav-item" data-menu-sec="settings" data-menu-fixed="1" data-bs-toggle="tooltip" data-bs-placement="right" data-bs-title="Settings">
                <a class="menu-link {{ $active === 'settings' ? 'active' : '' }}" href="#settingsTab" role="tab" aria-controls="settingsTab" aria-selected="{{ $active === 'settings' ? 'true' : 'false' }}" data-bs-toggle="tab">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="3.5" stroke="var(--bs-heading-color)" stroke-width="2"/><path opacity="0.5" d="M12 2.8v2.4M12 18.8v2.4M2.8 12h2.4M18.8 12h2.4M5.5 5.5l1.7 1.7M16.8 16.8l1.7 1.7M5.5 18.5l1.7-1.7M16.8 7.2l1.7-1.7" stroke="var(--bs-heading-color)" stroke-width="2" stroke-linecap="round"/></svg>
                </a>
            </li>
        </ul>
    </div>

    <div class="app-tab-content">
        <div class="app-side-brands"><a class="navbar-brand-text" href="{{ route('admin.dashboard') }}">Setu CRM</a></div>
        <div class="app-content-inner">
            <div class="tab-content" id="appMenubarTabsContent">

                {{-- ============ Home ============ --}}
                <div class="tab-pane fade {{ $active === 'home' ? 'show active' : '' }}" id="homeTab" data-menu-sec="home" role="tabpanel" tabindex="0">
                    <nav class="app-navbar" data-simplebar><ul class="side-menubar">
                        <li class="menu-heading"><span class="menu-label">Home</span></li>
                        <li class="menu-item" data-menu-item="home.dashboard"><a class="menu-link {{ $is('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><i class="fi fi-rr-house-blank"></i><span class="menu-label">Dashboard</span></a></li>
                        @if ($has('admin.followup.scheduled'))
                        <li class="menu-item" data-menu-item="home.calendar"><a class="menu-link {{ $is('admin.followup.scheduled*') ? 'active' : '' }}" href="{{ route('admin.followup.scheduled') }}"><i class="fi fi-rr-calendar"></i><span class="menu-label">Follow-up calendar</span></a></li>
                        @endif
                        @can('team_notes.view')
                        <li class="menu-item" data-menu-item="home.notes"><a class="menu-link {{ $is('admin.team-notes.*') ? 'active' : '' }}" href="{{ route('admin.team-notes.index') }}"><i class="fi fi-rr-document"></i><span class="menu-label">Team notes</span></a></li>
                        @endcan
                        @if ($has('pro.insights') && $pc('insights.view'))
                        <li class="menu-item" data-menu-item="home.insights"><a class="menu-link {{ $is('pro.insights') ? 'active' : '' }}" href="{{ route('pro.insights') }}"><i class="fi fi-rr-chart-histogram"></i><span class="menu-label">Sales insights</span></a></li>
                        @endif
                        @if ($has('pro.lookup') && $pc('lead_duplicates.find'))
                        <li class="menu-item" data-menu-item="home.find"><a class="menu-link {{ $is('pro.lookup') ? 'active' : '' }}" href="{{ route('pro.lookup') }}" onclick="if (window.SetuPro) { event.preventDefault(); SetuPro.openLookup(''); }"><i class="fi fi-rr-users-alt"></i><span class="menu-label">Find lead</span></a></li>
                        @endif
                    </ul></nav>
                </div>

                {{-- ============ Pipeline ============ --}}
                @can('pipeline.view')
                <div class="tab-pane fade {{ $active === 'pipeline' ? 'show active' : '' }}" id="pagesTab" data-menu-sec="pipeline" role="tabpanel" tabindex="0">
                    <nav class="app-navbar" data-simplebar><ul class="side-menubar">
                        @include('admin.partials.sidebar-pipelines')
                        @can('datasource.view')
                        @isset($dsPipelines)
                        @if ($dsPipelines->isNotEmpty())
                        <li class="menu-heading mt-1"><span class="menu-label">Data source</span></li>
                        @foreach ($dsPipelines as $dsp)
                            @php($dsOn = $is('admin.datasource.index') && (string) (request('ds_pipeline_id') ?? $dsPipelines->first()->id) === (string) $dsp->id)
                            <li class="menu-item" data-menu-item="pipeline.ds{{ $dsp->id }}"><a class="menu-link {{ $dsOn ? 'active' : '' }}" href="{{ route('admin.datasource.index', ['ds_pipeline_id' => $dsp->id]) }}"><i class="fi fi-rr-database"></i><span class="menu-label">{{ $dsp->name }}</span></a></li>
                        @endforeach
                        @endif
                        @endisset
                        @endcan
                    </ul></nav>
                </div>
                @endcan

                {{-- ============ Contacts ============ --}}
                @canany(['category.view', 'product.view', 'contact.view'])
                <div class="tab-pane fade {{ $active === 'contacts' ? 'show active' : '' }}" id="appsTab" data-menu-sec="contacts" role="tabpanel" tabindex="0">
                    <nav class="app-navbar" data-simplebar><ul class="side-menubar">
                        <li class="menu-heading"><span class="menu-label">Contacts</span></li>
                        @can('contact.view')
                        <li class="menu-item" data-menu-item="contacts.contacts"><a class="menu-link {{ $is('admin.contact.*') ? 'active' : '' }}" href="{{ route('admin.contact.index') }}"><i class="fi fi-rr-address-book"></i><span class="menu-label">Contacts</span></a></li>
                        @endcan
                        @canany(['category.view', 'product.view'])<li class="menu-heading mt-1"><span class="menu-label">Products</span></li>@endcanany
                        @can('product.view')
                        <li class="menu-item" data-menu-item="contacts.products"><a class="menu-link {{ $is('admin.product.*') ? 'active' : '' }}" href="{{ route('admin.product.index') }}"><i class="fi fi-rr-box"></i><span class="menu-label">Products</span></a></li>
                        @endcan
                        @can('category.view')
                        <li class="menu-item" data-menu-item="contacts.categories"><a class="menu-link {{ $is('admin.category.*') ? 'active' : '' }}" href="{{ route('admin.category.index') }}"><i class="fi fi-rr-apps"></i><span class="menu-label">Categories</span></a></li>
                        @endcan
                    </ul></nav>
                </div>
                @endcanany

                {{-- ============ WhatsApp ============ --}}
                @if ($has('walite.accounts.index') && ($pc('inbox.view') || $pc('whatsapp_lite.groups')))
                <div class="tab-pane fade {{ $active === 'whatsapp' ? 'show active' : '' }}" id="whatsappTab" data-menu-sec="whatsapp" role="tabpanel" tabindex="0">
                    <nav class="app-navbar" data-simplebar><ul class="side-menubar">
                        <li class="menu-heading"><span class="menu-label">WhatsApp</span></li>
                        @if ($pc('inbox.view') && $has('social.chats'))
                        <li class="menu-item" data-menu-item="whatsapp.chats"><a class="menu-link {{ $waChats ? 'active' : '' }}" href="{{ route('social.chats', ['channel' => 'whatsapp']) }}"><i class="fab fa-whatsapp"></i><span class="menu-label">Chats</span>{!! $badge($waUnread) !!}</a></li>
                        @endif
                        @if ($has('groups.index') && $pc('whatsapp_lite.groups'))
                        <li class="menu-item" data-menu-item="whatsapp.groups"><a class="menu-link {{ $is('groups.index') && ! request('settings') ? 'active' : '' }}" href="{{ route('groups.index') }}"><i class="fi fi-rr-users"></i><span class="menu-label">Groups</span>{!! $badge($groupUnread) !!}</a></li>
                        @endif

                        <li class="menu-heading mt-1"><span class="menu-label">Send &amp; automate</span></li>
                        @if ($pc('inbox.view'))
                        <li class="menu-item" data-menu-item="whatsapp.templates"><a class="menu-link {{ $is('walite.templates.*') ? 'active' : '' }}" href="{{ route('walite.templates.index') }}"><i class="fi fi-rr-comment-alt"></i><span class="menu-label">Templates</span></a></li>
                        @endif
                        @if ($pc('whatsapp_lite.broadcasts'))
                        <li class="menu-item" data-menu-item="whatsapp.broadcasts"><a class="menu-link {{ $is('walite.broadcasts.*') ? 'active' : '' }}" href="{{ route('walite.broadcasts.index') }}"><i class="fi fi-rr-megaphone"></i><span class="menu-label">Broadcasts</span></a></li>
                        @endif
                        @if ($pc('whatsapp_lite.salesbot'))
                        <li class="menu-item" data-menu-item="whatsapp.salesbot"><a class="menu-link {{ $is('walite.bots.*') ? 'active' : '' }}" href="{{ route('walite.bots.index') }}"><i class="fi fi-rr-robot"></i><span class="menu-label">Salesbot</span></a></li>
                        @endif
                        @canany(['reply_automation.view', 'role.view', 'user.view'])
                        <li class="menu-item" data-menu-item="whatsapp.replyrules"><a class="menu-link {{ $is('admin.reply-automations.*') && ! $is('admin.reply-automations.messages*') ? 'active' : '' }}" href="{{ route('admin.reply-automations.index') }}"><i class="fi fi-rr-comment-check"></i><span class="menu-label">Auto-reply rules</span></a></li>
                        <li class="menu-item" data-menu-item="whatsapp.library"><a class="menu-link {{ $is('admin.reply-automations.messages*') ? 'active' : '' }}" href="{{ route('admin.reply-automations.messages') }}"><i class="fi fi-rr-books"></i><span class="menu-label">Reply library</span></a></li>
                        @endcanany
                        @canany(['role.view', 'user.view'])
                        <li class="menu-item" data-menu-item="whatsapp.followups"><a class="menu-link {{ $is('admin.whatsapp.followup.*') ? 'active' : '' }}" href="{{ route('admin.whatsapp.followup.setup') }}"><i class="fi fi-rr-time-forward"></i><span class="menu-label">Follow-up messages</span></a></li>
                        @endcanany
                        @can('bulk_whatsapp.view')
                        <li class="menu-item" data-menu-item="whatsapp.bulk"><a class="menu-link {{ $is('admin.bulk-action.whatsapp') ? 'active' : '' }}" href="{{ route('admin.bulk-action.whatsapp') }}"><i class="fi fi-rr-paper-plane"></i><span class="menu-label">Bulk send (official API)</span></a></li>
                        @endcan

                        <li class="menu-heading mt-1"><span class="menu-label">Setup</span></li>
                        @if ($pc('inbox.view'))
                        <li class="menu-item" data-menu-item="whatsapp.numbers"><a class="menu-link {{ $is('walite.accounts.*') ? 'active' : '' }}" href="{{ route('walite.accounts.index') }}"><i class="fi fi-rr-mobile-notch"></i><span class="menu-label">Linked numbers</span></a></li>
                        @endif
                        @canany(['role.view', 'user.view'])
                        <li class="menu-item" data-menu-item="whatsapp.official"><a class="menu-link {{ $is('admin.whatsapp-accounts.*') ? 'active' : '' }}" href="{{ route('admin.whatsapp-accounts.index') }}"><i class="fi fi-rr-badge-check"></i><span class="menu-label">Official API accounts</span></a></li>
                        @endcanany
                        @if ($has('groups.index') && $pc('whatsapp_lite.groups'))
                        <li class="menu-item" data-menu-item="whatsapp.share"><a class="menu-link {{ $is('groups.index') && request('settings') === 'choose' ? 'active' : '' }}" href="{{ route('groups.index', ['settings' => 'choose']) }}"><i class="fi fi-rr-users-medical"></i><span class="menu-label">Groups to share</span></a></li>
                        <li class="menu-item" data-menu-item="whatsapp.groupsettings"><a class="menu-link {{ $is('groups.index') && request('settings') === '1' ? 'active' : '' }}" href="{{ route('groups.index', ['settings' => 1]) }}"><i class="fi fi-rr-share"></i><span class="menu-label">Groups &amp; shared leads</span></a></li>
                        @endif
                    </ul></nav>
                </div>
                @endif

                {{-- ============ Chats (everything together, Instagram, Messenger) ============ --}}
                @if ($has('social.chats') && $pc('inbox.view'))
                <div class="tab-pane fade {{ $active === 'chats' ? 'show active' : '' }}" id="chatsTab" data-menu-sec="chats" role="tabpanel" tabindex="0">
                    <nav class="app-navbar" data-simplebar><ul class="side-menubar">
                        <li class="menu-heading"><span class="menu-label">Chats</span></li>
                        <li class="menu-item" data-menu-item="chats.all"><a class="menu-link {{ $is('social.chats') && ! in_array(request('channel'), ['whatsapp', 'instagram', 'facebook'], true) ? 'active' : '' }}" href="{{ route('social.chats') }}"><i class="fi fi-rr-comments"></i><span class="menu-label">All chats</span>{!! $badge($waUnread + $socialUnread) !!}</a></li>
                        <li class="menu-item" data-menu-item="chats.instagram"><a class="menu-link {{ $is('social.chats') && request('channel') === 'instagram' ? 'active' : '' }}" href="{{ route('social.chats', ['channel' => 'instagram']) }}"><i class="fab fa-instagram"></i><span class="menu-label">Instagram</span></a></li>
                        <li class="menu-item" data-menu-item="chats.messenger"><a class="menu-link {{ $is('social.chats') && request('channel') === 'facebook' ? 'active' : '' }}" href="{{ route('social.chats', ['channel' => 'facebook']) }}"><i class="fab fa-facebook-messenger"></i><span class="menu-label">Messenger</span></a></li>
                    </ul></nav>
                </div>
                @endif

                {{-- ============ Automation ============ --}}
                <div class="tab-pane fade {{ $active === 'automation' ? 'show active' : '' }}" id="automationTab" data-menu-sec="automation" role="tabpanel" tabindex="0">
                    <nav class="app-navbar" data-simplebar><ul class="side-menubar">
                        @can('pipeline.automation.view')
                        <li class="menu-heading"><span class="menu-label">Pipeline automation</span></li>
                        @php($masters = isset($pipelines) ? $pipelines->where('is_master', true) : collect())
                        @foreach ($masters as $p)
                            @php($autoOn = $is('admin.automation-overview.*') && (string) (request('pipeline_id') ?? $masters->first()->id) === (string) $p->id)
                            <li class="menu-item" data-menu-item="automation.p{{ $p->id }}"><a class="menu-link {{ $autoOn ? 'active' : '' }}" href="{{ route('admin.automation-overview.index', ['pipeline_id' => $p->id]) }}"><i class="fi fi-rr-diagram-project"></i><span class="menu-label">{{ $p->name }}</span></a></li>
                        @endforeach
                        @if ($masters->isEmpty())
                        <li class="menu-item" data-menu-item="automation.overview"><a class="menu-link {{ $is('admin.automation-overview.*') ? 'active' : '' }}" href="{{ route('admin.automation-overview.index') }}"><i class="fi fi-rr-diagram-project"></i><span class="menu-label">Overview</span></a></li>
                        @endif
                        @endcan
                        @canany(['role.view', 'user.view', 'formula.rule.view'])
                        <li class="menu-heading mt-1"><span class="menu-label">Rules</span></li>
                        @canany(['role.view', 'user.view'])
                        <li class="menu-item" data-menu-item="automation.stagerules"><a class="menu-link {{ $is('admin.stage-change-rules.*') ? 'active' : '' }}" href="{{ route('admin.stage-change-rules.index') }}"><i class="fi fi-rr-shuffle"></i><span class="menu-label">Stage change rules</span></a></li>
                        @endcanany
                        @can('formula.rule.view')
                        <li class="menu-item" data-menu-item="automation.formula"><a class="menu-link {{ $is('admin.formula-rules.*') ? 'active' : '' }}" href="{{ route('admin.formula-rules.index') }}"><i class="fi fi-rr-calculator"></i><span class="menu-label">Submission rules</span></a></li>
                        @endcan
                        @endcanany
                        @if (config('features.call_followup_pages'))
                        {{-- Call follow-ups section: hidden for now (config/features.php → CALL_FOLLOWUP_PAGES). --}}
                        @canany(['role.view', 'user.view', 'lead.view'])
                        <li class="menu-heading mt-1"><span class="menu-label">Call follow-ups</span></li>
                        @endcanany
                        @can('lead.view')
                        <li class="menu-item" data-menu-item="automation.manualcalls"><a class="menu-link {{ $is('admin.followup.manual*') ? 'active' : '' }}" href="{{ route('admin.followup.manual.index') }}"><i class="fi fi-rr-phone-plus"></i><span class="menu-label">Manual call follow-ups</span></a></li>
                        @endcan
                        @if ($has('callfollowups.index') && $pc('followup.rules.manage'))
                        <li class="menu-item" data-menu-item="automation.autocalls"><a class="menu-link {{ $is('callfollowups.*') ? 'active' : '' }}" href="{{ route('callfollowups.index') }}"><i class="fi fi-rr-bolt"></i><span class="menu-label">Auto follow-ups</span></a></li>
                        @endif
                        @canany(['role.view', 'user.view'])
                        <li class="menu-item" data-menu-item="automation.callsetup"><a class="menu-link {{ $is('admin.followup.setup*') ? 'active' : '' }}" href="{{ route('admin.followup.setup') }}"><i class="fi fi-rr-settings-sliders"></i><span class="menu-label">Default follow-ups</span></a></li>
                        <li class="menu-item" data-menu-item="automation.reporttypes"><a class="menu-link {{ $is('admin.followup.type*') ? 'active' : '' }}" href="{{ route('admin.followup.type') }}"><i class="fi fi-rr-list-check"></i><span class="menu-label">Call report types</span></a></li>
                        @endcanany
                        @endif
                        @if ($u->can('bulk_sms.view') || $u->can('bulk_email.view') || $u->can('sms.view') || $has('leadmail.templates.index') || ($setuSmsUrl && $pc('sms_chat.view')))
                        <li class="menu-heading mt-1"><span class="menu-label">SMS &amp; email</span></li>
                        @endif
                        @can('bulk_sms.view')
                        <li class="menu-item" data-menu-item="automation.bulksms"><a class="menu-link {{ $is('admin.bulk-action.sms') ? 'active' : '' }}" href="{{ route('admin.bulk-action.sms') }}"><i class="fi fi-rr-comment-sms"></i><span class="menu-label">Bulk SMS</span></a></li>
                        @endcan
                        @if ($setuSmsUrl && $pc('sms_chat.view'))
                        <li class="menu-item" data-menu-item="automation.setusms"><a class="menu-link" href="{{ $setuSmsUrl }}" target="_blank" rel="noopener"><i class="fi fi-rr-comment-sms"></i><span class="menu-label">Setu-SMS</span></a></li>
                        <li class="menu-item" data-menu-item="automation.setusmssettings"><a class="menu-link {{ $is('admin.setusms.settings*') ? 'active' : '' }}" href="{{ route('admin.setusms.settings') }}"><i class="fi fi-rr-settings"></i><span class="menu-label">Setu-SMS settings</span></a></li>
                        @endif
                        @can('sms.view')
                        <li class="menu-item" data-menu-item="automation.smstemplates"><a class="menu-link {{ $is('admin.sms-template.*') ? 'active' : '' }}" href="{{ route('admin.sms-template.index') }}"><i class="fi fi-rr-document"></i><span class="menu-label">SMS templates</span></a></li>
                        @endcan
                        @can('bulk_email.view')
                        <li class="menu-item" data-menu-item="automation.bulkemail"><a class="menu-link {{ $is('admin.bulk-action.email') ? 'active' : '' }}" href="{{ route('admin.bulk-action.email') }}"><i class="fi fi-rr-envelope"></i><span class="menu-label">Bulk email</span></a></li>
                        @endcan
                        @if ($has('leadmail.templates.index'))
                        <li class="menu-item" data-menu-item="automation.emailtemplates"><a class="menu-link {{ $is('leadmail.templates.*') ? 'active' : '' }}" href="{{ route('leadmail.templates.index') }}"><i class="fi fi-rr-envelope-open-text"></i><span class="menu-label">Email templates</span></a></li>
                        @endif
                    </ul></nav>
                </div>

                {{-- ============ Settings ============ --}}
                <div class="tab-pane fade {{ $active === 'settings' ? 'show active' : '' }}" id="settingsTab" data-menu-sec="settings" role="tabpanel" tabindex="0">
                    <nav class="app-navbar" data-simplebar><ul class="side-menubar">
                        @canany(['role.view', 'user.view'])
                        <li class="menu-heading"><span class="menu-label">Team</span></li>
                        @can('user.view')
                        <li class="menu-item" data-menu-item="settings.users"><a class="menu-link {{ $is('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}"><i class="fi fi-rr-employee-man"></i><span class="menu-label">Users</span></a></li>
                        @endcan
                        @can('role.view')
                        <li class="menu-item" data-menu-item="settings.roles"><a class="menu-link {{ $is('admin.roles.*') ? 'active' : '' }}" href="{{ route('admin.roles.index') }}"><i class="fi fi-rr-shield-check"></i><span class="menu-label">Roles &amp; permissions</span></a></li>
                        @endcan
                        @endcanany

                        @if ($isOwner || $u->can('contact.source.view') || $u->can('contact.type.view') || $u->can('contact.transport.view') || $u->can('contact.branding.view') || $u->can('lead.call_outcome.view'))
                        <li class="menu-heading mt-1"><span class="menu-label">Lead fields</span></li>
                        @if ($isOwner)
                        <li class="menu-item" data-menu-item="settings.tags"><a class="menu-link {{ $is('admin.tags.*') ? 'active' : '' }}" href="{{ route('admin.tags.index') }}"><i class="fi fi-rr-tags"></i><span class="menu-label">Tags</span></a></li>
                        @endif
                        @can('contact.source.view')
                        <li class="menu-item" data-menu-item="settings.sources"><a class="menu-link {{ $is('admin.sources.*') ? 'active' : '' }}" href="{{ route('admin.sources.index') }}"><i class="fi fi-rr-bullseye-arrow"></i><span class="menu-label">Lead sources</span></a></li>
                        @endcan
                        @can('contact.type.view')
                        <li class="menu-item" data-menu-item="settings.types"><a class="menu-link {{ $is('admin.contact-types.*') ? 'active' : '' }}" href="{{ route('admin.contact-types.index') }}"><i class="fi fi-rr-list"></i><span class="menu-label">Contact types</span></a></li>
                        @endcan
                        @can('contact.transport.view')
                        <li class="menu-item" data-menu-item="settings.transport"><a class="menu-link {{ $is('admin.transports.*') ? 'active' : '' }}" href="{{ route('admin.transports.index') }}"><i class="fi fi-rr-truck-side"></i><span class="menu-label">Transport</span></a></li>
                        @endcan
                        @can('contact.branding.view')
                        <li class="menu-item" data-menu-item="settings.branding"><a class="menu-link {{ $is('admin.brandings.*') ? 'active' : '' }}" href="{{ route('admin.brandings.index') }}"><i class="fi fi-rr-badge"></i><span class="menu-label">Branding</span></a></li>
                        @endcan
                        @can('lead.call_outcome.view')
                        <li class="menu-item" data-menu-item="settings.outcomes"><a class="menu-link {{ $is('admin.call-outcome-types.*') ? 'active' : '' }}" href="{{ route('admin.call-outcome-types.index') }}"><i class="fi fi-rr-phone-call"></i><span class="menu-label">Call outcomes</span></a></li>
                        @endcan
                        @endif

                        <li class="menu-heading mt-1"><span class="menu-label">Connections</span></li>
                        @if ($has('social.integrations') && $pc('integrations.view'))
                        <li class="menu-item" data-menu-item="settings.integrations"><a class="menu-link {{ $is('social.integrations', 'social.meta.*') ? 'active' : '' }}" href="{{ route('social.integrations') }}"><i class="fi fi-rr-apps"></i><span class="menu-label">Integrations</span></a></li>
                        @endif
                        @canany(['role.view', 'user.view'])
                        @if ($has('leadmail.accounts.index'))
                        <li class="menu-item" data-menu-item="settings.mailboxes"><a class="menu-link {{ $is('leadmail.accounts.*') ? 'active' : '' }}" href="{{ route('leadmail.accounts.index') }}"><i class="fi fi-rr-envelope"></i><span class="menu-label">Email accounts</span></a></li>
                        @endif
                        @endcanany
                        @can('website_integration.view')
                        <li class="menu-item" data-menu-item="settings.website"><a class="menu-link {{ $is('admin.website-integrations.*') ? 'active' : '' }}" href="{{ route('admin.website-integrations.index') }}"><i class="fi fi-rr-shopping-cart"></i><span class="menu-label">Website integrations</span></a></li>
                        @endcan
                        @can('webhook.view')
                        <li class="menu-item" data-menu-item="settings.webhooks"><a class="menu-link {{ $is('admin.webhooks.*') ? 'active' : '' }}" href="{{ route('admin.webhooks.index') }}"><i class="fi fi-rr-link"></i><span class="menu-label">Webhooks</span></a></li>
                        @endcan
                        @can('email_marketing.view')
                        <li class="menu-item" data-menu-item="settings.emailmarketing"><a class="menu-link {{ $is('admin.connect-websites.*') ? 'active' : '' }}" href="{{ route('admin.connect-websites.index') }}"><i class="fi fi-rr-envelope-marketing"></i><span class="menu-label">Email marketing</span></a></li>
                        @endcan
                        @can('sms.view')
                        <li class="menu-item" data-menu-item="settings.smsprovider"><a class="menu-link {{ $is('admin.sms-provider.*') ? 'active' : '' }}" href="{{ route('admin.sms-provider.index') }}"><i class="fi fi-rr-signal-alt"></i><span class="menu-label">SMS provider</span></a></li>
                        @endcan
                        @if ($has('pro.ai-connector') && $pc('ai.manage'))
                        <li class="menu-item" data-menu-item="settings.ai"><a class="menu-link {{ $is('pro.ai-connector') ? 'active' : '' }}" href="{{ route('pro.ai-connector') }}"><i class="fi fi-rr-magic-wand"></i><span class="menu-label">Setu AI</span></a></li>
                        @endif
                        @if ($has('pro.telecaller') && $pc('telecaller.use'))
                        <li class="menu-item" data-menu-item="settings.telecaller"><a class="menu-link {{ $is('pro.telecaller') ? 'active' : '' }}" href="{{ route('pro.telecaller') }}"><i class="fi fi-rr-phone-call"></i><span class="menu-label">Telecaller app</span></a></li>
                        @endif
                        @if ($has('telecaller.night.calls') && $pc('telecaller.use'))
                        <li class="menu-item" data-menu-item="settings.nightcalls"><a class="menu-link {{ $is('telecaller.night.calls') ? 'active' : '' }}" href="{{ route('telecaller.night.calls') }}"><i class="fi fi-rr-phone-incoming"></i><span class="menu-label">Night calls</span></a></li>
                        @endif
                        @if ($has('telecaller.night') && $pc('integrations.manage'))
                        <li class="menu-item" data-menu-item="settings.nightai"><a class="menu-link {{ $is('telecaller.night', 'telecaller.night.update', 'telecaller.night.push') ? 'active' : '' }}" href="{{ route('telecaller.night') }}"><i class="fi fi-rr-moon"></i><span class="menu-label">Night AI settings</span></a></li>
                        @endif

                        <li class="menu-heading mt-1"><span class="menu-label">Menu</span></li>
                        <li class="menu-item" data-menu-item="settings.menu" data-menu-fixed="1"><a class="menu-link" href="#" data-setu-menu-edit><i class="fi fi-rr-apps-sort"></i><span class="menu-label">Customize menu</span></a></li>
                        {{-- My profile, look & theme and log out live in the profile menu (top right) --}}
                    </ul></nav>
                </div>

            </div>
        </div>
    </div>
</aside>
<script>
/* apply the person's menu layout before the menu is painted: moved items, main-menu shortcuts, order, hidden */
(function () {
    var L = window.SETU_MENU; if (!L) return;
    var rail = document.getElementById('appMenubarTabs'); if (!rail) return;
    var content = document.getElementById('appMenubarTabsContent');
    var hr = rail.querySelector('.nav-item-hr');
    var item = function (k) { return content.querySelector('[data-menu-item="' + k + '"]'); };
    content.querySelectorAll('[data-menu-item]').forEach(function (li) { li.dataset.menuHome = li.closest('[data-menu-sec]').dataset.menuSec; });

    // 1. items moved into another section
    Object.keys(L.moves || {}).forEach(function (k) {
        var to = L.moves[k], li = item(k), ul = content.querySelector('.tab-pane[data-menu-sec="' + to + '"] .side-menubar');
        if (!li || !ul || li.dataset.menuHome === to) return;
        var head = ul.querySelector('[data-moved-head]');
        if (!head) { head = document.createElement('li'); head.className = 'menu-heading mt-1'; head.dataset.movedHead = '1'; head.innerHTML = '<span class="menu-label">Added here</span>'; ul.appendChild(head); }
        ul.appendChild(li); li.dataset.menuMoved = to;
    });

    // 2. items put on the main menu (left rail)
    (L.pins || []).forEach(function (k) {
        var li = item(k); if (!li) return;
        var a = li.querySelector('a.menu-link'); if (!a) return;
        var label = (li.querySelector('.menu-label') || a).textContent.trim();
        var icon = a.querySelector('i, svg');
        var p = document.createElement('li');
        p.className = 'nav-item sm-pin'; p.dataset.menuPin = k;
        p.setAttribute('data-bs-toggle', 'tooltip'); p.setAttribute('data-bs-placement', 'right'); p.setAttribute('data-bs-title', label.length > 14 ? label.slice(0, 13) + '…' : label);
        var b = li.querySelector('.badge');
        p.innerHTML = '<a class="menu-link' + (a.classList.contains('active') ? ' active' : '') + '" href="' + a.getAttribute('href') + '" aria-label="' + label.replace(/"/g, '&quot;') + '">' + (icon ? icon.outerHTML : '') + (b ? '<span class="sui-rail-badge">' + b.textContent + '</span>' : '') + '</a>';
        if (a.getAttribute('onclick')) p.firstChild.setAttribute('onclick', a.getAttribute('onclick'));
        if (a.hasAttribute('data-bs-target')) { p.firstChild.setAttribute('data-bs-toggle', 'modal'); p.firstChild.setAttribute('data-bs-target', a.getAttribute('data-bs-target')); }
        if (a.classList.contains('active')) { var sec = rail.querySelector('[data-menu-sec] > .menu-link.active'); if (sec) sec.classList.add('sm-via-pin'); }
        rail.insertBefore(p, hr);
    });

    // 3. order of the main menu (sections and shortcuts)
    var node = function (k) { return k.indexOf('pin:') === 0 ? rail.querySelector('[data-menu-pin="' + k.slice(4) + '"]') : rail.querySelector('[data-menu-sec="' + k + '"]'); };
    (L.order || []).forEach(function (k) { var n = node(k); if (n && k !== 'settings') rail.insertBefore(n, hr); });

    // 4. hidden sections and items
    var active = rail.querySelector('[data-menu-sec] > .menu-link.active');
    var activeSec = active ? active.parentNode.dataset.menuSec : null;
    (L.hidden_secs || []).forEach(function (k) { var n = rail.querySelector('[data-menu-sec="' + k + '"]'); if (n && k !== 'settings' && k !== activeSec) n.hidden = true; });
    (L.hidden_items || []).forEach(function (k) { var li = item(k); if (li && !li.dataset.menuFixed && !li.querySelector('.menu-link.active')) li.hidden = true; });
    content.querySelectorAll('.side-menubar').forEach(function (ul) {
        var head = null, any = false;
        [].slice.call(ul.children).concat([null]).forEach(function (li) {
            if (!li || li.classList.contains('menu-heading')) { if (head) head.hidden = !any; head = li; any = false; }
            else if (!li.hidden && li.classList.contains('menu-item')) any = true;
        });
    });
})();
</script>
