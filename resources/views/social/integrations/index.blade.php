@extends(config('social.layout'))

@section(config('social.layout_section'))
@php
    $by = $accounts->groupBy('provider');
    $tiles = [
        'messengers' => [
            ['key' => 'whatsapp', 'name' => 'WhatsApp Lite', 'icon' => 'fab fa-whatsapp', 'tone' => '#1FAF55', 'count' => $waCount, 'href' => route('walite.accounts.index'), 'desc' => 'Your team\'s WhatsApp numbers via QR link'],
            ['key' => 'instagram', 'name' => 'Instagram', 'icon' => 'fab fa-instagram', 'tone' => '#C13584', 'count' => count($by['instagram'] ?? []), 'desc' => 'Direct messages from your professional account'],
            ['key' => 'facebook', 'name' => 'Facebook Messenger', 'icon' => 'fab fa-facebook-messenger', 'tone' => '#0866FF', 'count' => count($by['facebook'] ?? []), 'desc' => 'Messages to your Facebook Page'],
        ],
        'sources' => [
            ['key' => 'facebook_leads', 'name' => 'Facebook Lead Ads', 'icon' => 'fab fa-facebook', 'tone' => '#0866FF', 'count' => count($by['facebook_leads'] ?? []), 'desc' => 'Instant forms on Facebook & Instagram ads'],
            ['key' => 'linkedin', 'name' => 'LinkedIn Lead Gen', 'icon' => 'fab fa-linkedin', 'tone' => '#0A66C2', 'count' => count($by['linkedin'] ?? []), 'desc' => 'Lead Gen Forms on LinkedIn ads'],
            ['key' => 'indiamart', 'name' => 'IndiaMART', 'icon' => 'fi fi-rr-shop', 'tone' => '#2E3192', 'count' => count($by['indiamart'] ?? []), 'desc' => 'Buyer enquiries from Lead Manager'],
            ['key' => 'website', 'name' => 'Website forms', 'icon' => 'fi fi-rr-globe', 'tone' => '#5B6B7C', 'count' => null, 'href' => Route::has('admin.connect-websites.index') ? route('admin.connect-websites.index') : null, 'desc' => 'Forms on your own website'],
        ],
        'email' => [
            ['key' => 'google', 'name' => 'Google sign-in (Gmail)', 'icon' => 'fab fa-google', 'tone' => '#4285F4', 'count' => $googleReady ? 1 : 0, 'desc' => 'One-time Google app so people can connect Gmail with one click'],
            ['key' => 'mail', 'name' => 'Email (Gmail / SMTP)', 'icon' => 'fi fi-rr-envelope', 'tone' => '#EA4335', 'count' => $mailCount, 'href' => Route::has('leadmail.accounts.index') ? route('leadmail.accounts.index') : null, 'desc' => 'Send lead emails from your mailbox'],
        ],
        'ai' => array_values(array_filter([
            ! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows('ai.manage') ? ['key' => 'setu_ai', 'name' => 'Setu AI', 'icon' => 'fi fi-rr-magic-wand', 'tone' => '#6C4CF5', 'count' => Route::has('pro.ai-connector') && \App\SetuPro\Services\Ai::ready() ? 1 : 0, 'href' => Route::has('pro.ai-connector') ? route('pro.ai-connector') : null, 'desc' => 'Connect OpenAI, Claude, Gemini, Groq or OpenRouter for the assistant and summaries'] : null,
            ! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows('telecaller.use') ? ['key' => 'telecaller', 'name' => 'Telecaller app', 'icon' => 'fi fi-rr-phone-call', 'tone' => '#0E9F6E', 'count' => Route::has('pro.telecaller') ? \Illuminate\Support\Facades\DB::table('setu_api_tokens')->where('admin_id', auth()->user()->admin_id ?? auth()->id())->count() : 0, 'href' => Route::has('pro.telecaller') ? route('pro.telecaller') : null, 'desc' => 'Log every call, save recordings, AI call summaries'] : null,
            Route::has('telecaller.settings') && (! class_exists(\App\SetuPro\Services\Perm::class) || \App\SetuPro\Services\Perm::allows('integrations.manage')) ? ['key' => 'telecaller_sync', 'name' => 'Telecaller sync', 'icon' => 'fi fi-rr-headset', 'tone' => '#0F766E', 'count' => \Illuminate\Support\Facades\DB::table('telecaller_calls')->where('admin_id', auth()->user()->admin_id ?? auth()->id())->exists() ? 1 : 0, 'href' => route('telecaller.settings'), 'desc' => 'Calls, recordings, AI summaries, leads and scheduled calls from the Telecaller app, filed on your pipeline'] : null,
        ])),
        'automation' => [
            ['key' => 'bots', 'name' => 'Salesbot', 'icon' => 'fi fi-rr-robot', 'tone' => '#7B61FF', 'count' => null, 'href' => Route::has('walite.bots.index') ? route('walite.bots.index') : null, 'desc' => 'Automatic WhatsApp conversations'],
            ['key' => 'broadcasts', 'name' => 'Broadcasts', 'icon' => 'fi fi-rr-megaphone', 'tone' => '#F2994A', 'count' => null, 'href' => Route::has('walite.broadcasts.index') ? route('walite.broadcasts.index') : null, 'desc' => 'Send one message to many leads'],
        ],
    ];
    $sections = ['ai' => 'AI & calls', 'messengers' => 'Messengers', 'sources' => 'Lead sources', 'email' => 'Email', 'automation' => 'Automation'];
    $statusPill = ['connected' => ['Connected', 'is-ok'], 'test' => ['Test channel', 'is-test'], 'error' => ['Error', 'is-err'], 'reconnect' => ['Reconnect', 'is-err'], 'paused' => ['Paused', '']];
@endphp
<div class="ig">
    <div class="ig-top">
        <h4>Integrations</h4>
        <div class="ig-tabs" role="tablist" aria-label="Filter integrations">
            <button class="is-on" data-sec="all" role="tab">All</button>
            @foreach ($sections as $k => $v)<button data-sec="{{ $k }}" role="tab">{{ $v }}</button>@endforeach
            <button data-sec="installed" role="tab"><i class="ig-dot"></i> Installed</button>
        </div>
    </div>

    @if (session('sx_ok'))<div class="alert alert-success small py-2 mx-4">{{ session('sx_ok') }}</div>@endif
    @if (session('sx_error'))<div class="alert alert-danger small py-2 mx-4">{{ session('sx_error') }}</div>@endif

    <div class="ig-body">
        @foreach (array_keys($sections) as $sec)
            @php($list = $tiles[$sec] ?? [])
            @continue(! $list)
            <section class="ig-sec" data-sec="{{ $sec }}">
                <h5>{{ $sections[$sec] }}</h5>
                <div class="ig-grid">
                    @foreach ($list as $t)
                        @php($installed = ($t['count'] ?? 0) > 0)
                        <button type="button" class="ig-tile {{ $installed ? 'is-installed' : '' }}" data-tile="{{ $t['key'] }}" @isset($t['href']) data-href="{{ $t['href'] }}" @endisset>
                            <span class="ig-logo" style="--tone: {{ $t['tone'] }}"><i class="{{ $t['icon'] }}"></i></span>
                            <span class="ig-name">{{ $t['name'] }}</span>
                            <span class="ig-desc">{{ $t['desc'] }}</span>
                            <span class="ig-state">@if ($installed)<i class="fi fi-rr-check"></i> Installed{{ $t['count'] > 1 ? ' · '.$t['count'] : '' }}@else<i class="fi fi-rr-plus-small"></i> {{ isset($t['href']) ? 'Open' : 'Install' }}@endif</span>
                        </button>
                    @endforeach
                </div>
            </section>
        @endforeach

        @if ($events->isNotEmpty())
        <section class="ig-sec" data-sec="sources">
            <h5>Latest leads from social channels</h5>
            <div class="ig-card">
                <table class="ig-table">
                    <thead><tr><th>Received</th><th>Channel</th><th>Form / product</th><th>Lead</th><th>Result</th></tr></thead>
                    <tbody>
                    @foreach ($events as $e)
                        <tr>
                            <td class="text-nowrap">{{ optional($e->received_at)->format('d M, h:i A') }}</td>
                            <td>{{ \App\Social\Models\SocialAccount::PROVIDERS[$e->provider] ?? $e->provider }}@if ($e->is_test) <span class="ig-pill is-test">Test</span>@endif</td>
                            <td>{{ $e->form_name ?: '—' }}</td>
                            <td>@if ($e->lead_id)<a href="{{ url('pipelines') }}?lead_id={{ $e->lead_id }}">Lead #{{ $e->lead_id }}</a>@else — @endif</td>
                            <td><span class="ig-pill {{ ['created' => 'is-ok', 'matched' => '', 'skipped' => 'is-test', 'error' => 'is-err'][$e->status] ?? '' }}">{{ ucfirst($e->status) }}</span>
                                @if ($e->error)<div class="small text-muted">{{ $e->error }}</div>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @endif
    </div>
</div>

{{-- Channel drawer (one per connectable tile) --}}
<div class="ig-drawer" id="igDrawer" hidden role="dialog" aria-modal="true" aria-labelledby="igDrawerTitle">
    <div class="ig-drawer-in">
        <div class="ig-drawer-head"><h5 id="igDrawerTitle"></h5><button type="button" class="btn-close" data-close aria-label="Close"></button></div>
        <div class="ig-drawer-body" id="igDrawerBody"></div>
    </div>
</div>

@foreach (['instagram', 'facebook', 'facebook_leads', 'linkedin', 'indiamart', 'google'] as $prov)
@php($cp = in_array($prov, ['instagram', 'facebook', 'facebook_leads'], true) ? 'meta' : (in_array($prov, ['linkedin', 'google'], true) ? $prov : null))
@php($cs = $cp ? $connector[$cp] : [])
@php($cReady = $cp === 'meta' ? $metaReady : ($cp === 'linkedin' ? $linkedinReady : ($cp === 'google' ? $googleReady : true)))
@php($cFrom = $cp ? collect($cs)->pluck('from')->filter()->unique()->implode(', ') : '')
<template id="tpl-{{ $prov }}">
    @if ($cp && $isAdmin)
    <div class="ig-conn {{ $cReady ? 'is-ready' : '' }}">
        <div class="ig-conn-head">
            <b>Step 1 · {{ ['meta' => 'Your Meta app', 'linkedin' => 'Your LinkedIn app', 'google' => 'Your Google app'][$cp] }}</b>
            <span class="ig-pill {{ $cReady ? 'is-ok' : 'is-err' }}">{{ $cReady ? 'Ready' : 'Not set up' }}</span>
            @if ($cReady && $cFrom === 'env')<small class="text-muted">from the server settings</small>@endif
        </div>
        <details {{ $cReady ? '' : 'open' }}>
            <summary>{{ $cReady ? 'See or change the app details' : 'Set it up (one time, about 10 minutes)' }}</summary>
            <ol class="ig-conn-steps">
                @if ($cp === 'meta')
                    <li>At <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com/apps</a> create a <b>Business</b> app. Add <b>Facebook Login for Business</b>, <b>Messenger</b>, <b>Instagram</b> and <b>Webhooks</b>.</li>
                    <li>Facebook Login → Settings → <b>Valid OAuth redirect URI</b>:</li>
                    <li class="ig-copy"><input readonly value="{{ $metaRedirect }}" aria-label="Redirect URI"><button type="button" class="btn btn-sm btn-light border" data-copyv>Copy</button></li>
                    <li>Webhooks → <b>Page</b> and <b>Instagram</b> → callback URL and verify token (subscribe to <code>messages</code> and <code>leadgen</code>):</li>
                    <li class="ig-copy"><input readonly value="{{ $webhookUrl }}" aria-label="Webhook URL"><button type="button" class="btn btn-sm btn-light border" data-copyv>Copy</button></li>
                    <li class="ig-copy"><input readonly value="{{ $verifyToken ?: 'made for you when you save below' }}" aria-label="Verify token"><button type="button" class="btn btn-sm btn-light border" data-copyv @disabled(! $verifyToken)>Copy</button></li>
                    <li>App settings → Basic: copy the <b>App ID</b> and <b>App secret</b> here:</li>
                @elseif ($cp === 'linkedin')
                    <li>At <a href="https://www.linkedin.com/developers/apps" target="_blank" rel="noopener">linkedin.com/developers/apps</a> create an app linked to your company page and request the <b>Lead Sync API</b> product.</li>
                    <li>Auth → <b>Authorized redirect URL</b>:</li>
                    <li class="ig-copy"><input readonly value="{{ $linkedinRedirect }}" aria-label="Redirect URL"><button type="button" class="btn btn-sm btn-light border" data-copyv>Copy</button></li>
                    <li>Auth → copy the <b>Client ID</b> and <b>Primary client secret</b> here:</li>
                @else
                    <li>At <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">console.cloud.google.com</a> enable the <b>Gmail API</b>, set up the OAuth consent screen, then Create credentials → <b>OAuth client ID</b> → Web application.</li>
                    <li><b>Authorized redirect URI</b>:</li>
                    <li class="ig-copy"><input readonly value="{{ $googleRedirect }}" aria-label="Redirect URI"><button type="button" class="btn btn-sm btn-light border" data-copyv>Copy</button></li>
                    <li>Copy the <b>Client ID</b> and <b>Client secret</b> here:</li>
                @endif
            </ol>
            <form class="ig-conn-form" data-connector="{{ $cp }}">
                @if ($cp === 'meta')
                    <label>App ID<input class="form-control form-control-sm" name="meta_app_id" value="{{ $cs['meta.app_id']['value'] ?? '' }}" autocomplete="off" inputmode="numeric"></label>
                    <label>App secret<input class="form-control form-control-sm" name="meta_app_secret" type="password" autocomplete="new-password" placeholder="{{ ($cs['meta.app_secret.key']['set'] ?? false) ? 'saved — leave empty to keep' : '' }}"></label>
                @elseif ($cp === 'linkedin')
                    <label>Client ID<input class="form-control form-control-sm" name="linkedin_client_id" value="{{ $cs['linkedin.client_id']['value'] ?? '' }}" autocomplete="off"></label>
                    <label>Client secret<input class="form-control form-control-sm" name="linkedin_client_secret" type="password" autocomplete="new-password" placeholder="{{ ($cs['linkedin.client_secret.key']['set'] ?? false) ? 'saved — leave empty to keep' : '' }}"></label>
                @else
                    <label>Client ID<input class="form-control form-control-sm" name="google_client_id" value="{{ $cs['google.client_id']['value'] ?? '' }}" autocomplete="off"></label>
                    <label>Client secret<input class="form-control form-control-sm" name="google_client_secret" type="password" autocomplete="new-password" placeholder="{{ ($cs['google.client_secret.key']['set'] ?? false) ? 'saved — leave empty to keep' : '' }}"></label>
                @endif
                <div class="ig-conn-btns"><button class="btn btn-sm btn-primary">Save and check</button>
                    @if ($cReady)<button type="button" class="btn btn-sm btn-light border" data-conn-test="{{ $cp }}">Check again</button>@endif</div>
            </form>
            @if ($cp !== 'google')<p class="text-muted small mb-0">These addresses must be public HTTPS, so set this up on the live site. While Meta / LinkedIn haven't approved your app, only people with a role on the app can connect.</p>@endif
        </details>
    </div>
    @if ($cp !== 'google')<div class="ig-step2"><b>Step 2 · Connect your {{ $cp === 'meta' ? 'Page / Instagram account' : 'LinkedIn ad account' }}</b></div>@endif
    @endif
    @if ($prov === 'google')
        <p class="ig-lead">With this set up, everyone can connect their Gmail in one click under <b>Email accounts</b> and send lead emails from it. SMTP mailboxes work without it.</p>
        @if (Route::has('leadmail.accounts.index'))<a class="btn btn-sm btn-primary" href="{{ route('leadmail.accounts.index') }}">Open Email accounts</a>@endif
    @else
    <p class="ig-lead">
        @switch($prov)
            @case('instagram') Instagram direct messages arrive in <b>Chats</b> next to WhatsApp. The first message from someone new creates a lead in the pipeline you choose; your team replies from SetuCRM. @break
            @case('facebook') Messages to your Facebook Page arrive in <b>Chats</b>. The first message from someone new creates a lead; your team replies from SetuCRM. @break
            @case('facebook_leads') Every Instant Form submitted on your Facebook or Instagram ads becomes a lead within seconds, with all the answers saved as a note. @break
            @case('linkedin') Lead Gen Form submissions from your LinkedIn ad accounts become leads, checked every {{ config('social.linkedin.poll_minutes') }} minutes. @break
            @case('indiamart') Buyer enquiries from IndiaMART Lead Manager become leads the moment they arrive (Push API), with the CRM key as a backup check every {{ config('social.indiamart.poll_minutes') }} minutes. Repeat buyers are matched to their existing lead by phone. @break
        @endswitch
    </p>

    @if ($isAdmin)
        <div class="ig-actions">
            @if ($prov === 'indiamart')
                <form class="ig-inline" data-indiamart>
                    <input class="form-control form-control-sm" name="name" placeholder="Name, e.g. Unicrop IndiaMART" required maxlength="120">
                    <input class="form-control form-control-sm" name="key" placeholder="CRM key (optional, for the backup check)" minlength="10">
                    <button class="btn btn-sm btn-primary">Connect</button>
                </form>
            @elseif ($prov === 'linkedin')
                <a class="btn btn-sm btn-primary {{ $cReady ? '' : 'disabled' }}" @if (! $cReady) aria-disabled="true" title="Set up step 1 first" @endif href="{{ route('social.linkedin.connect') }}"><i class="fab fa-linkedin"></i> Connect LinkedIn</a>
            @else
                <a class="btn btn-sm btn-primary {{ $cReady ? '' : 'disabled' }}" @if (! $cReady) aria-disabled="true" title="Set up step 1 first" @endif href="{{ route('social.meta.connect', ['kind' => $prov]) }}"><i class="fab fa-facebook"></i> Connect with Facebook</a>
            @endif
            <button type="button" class="btn btn-sm btn-light border" data-sandbox="{{ $prov }}" title="Try lead creation with sample data before Meta / LinkedIn approval">Add a test channel</button>
        </div>
    @endif

    <div class="ig-chlist">
        @forelse ($by[$prov] ?? [] as $a)
            @php([$pl, $pc] = $statusPill[$a->status] ?? [ucfirst($a->status), ''])
            <div class="ig-ch" data-ch="{{ $a->id }}">
                <div class="ig-ch-head">
                    @if ($a->avatar_url)<img src="{{ $a->avatar_url }}" alt="" class="ig-av">@else<span class="ig-av ig-av-ph">{{ mb_substr($a->name, 0, 1) }}</span>@endif
                    <div class="flex-grow-1 min-w-0"><b class="text-truncate d-block">{{ $a->name }}</b>
                        <small class="text-muted">{{ $a->username ? '@'.$a->username.' · ' : '' }}@if ($a->last_event_at)last activity {{ $a->last_event_at->diffForHumans() }}@else no activity yet @endif</small></div>
                    <span class="ig-pill {{ $pc }}">{{ $pl }}</span>
                </div>
                @if ($a->last_error)<div class="ig-err">{{ $a->last_error }}</div>@endif
                @if ($prov === 'indiamart' && $isAdmin)
                    @php($pushUrl = $a->setting('push_token') ? route('social.webhook.indiamart', $a->setting('push_token')) : null)
                    <div class="ig-push">
                        <div class="ig-push-head"><b>Instant push URL</b>
                            <span class="ig-pill {{ $a->access_token ? 'is-ok' : '' }}">{{ $a->access_token ? 'Backup check on' : 'Push only' }}</span></div>
                        @if ($pushUrl)
                            <div class="ig-push-row"><input class="form-control form-control-sm" readonly value="{{ $pushUrl }}" aria-label="IndiaMART push URL" data-push-url>
                                <button type="button" class="btn btn-sm btn-light border" data-copy>Copy</button>
                                <button type="button" class="btn btn-sm btn-link" data-push-new="{{ route('social.indiamart.push-url', $a) }}">New URL</button></div>
                            <small class="text-muted">Give this URL to IndiaMART (Lead Manager → CRM Integration → Push API). It must be your live HTTPS address; on this computer it only works through a tunnel.</small>
                        @else
                            <button type="button" class="btn btn-sm btn-primary" data-push-new="{{ route('social.indiamart.push-url', $a) }}">Create push URL</button>
                        @endif
                    </div>
                    @php($imLog = $events->where('account_id', $a->id)->take(6))
                    @if ($imLog->isNotEmpty())
                        <ul class="ig-log" aria-label="Latest enquiries">
                            @foreach ($imLog as $e)
                                <li><span>{{ optional($e->received_at)->format('d M, h:i A') }}</span><span class="text-truncate">{{ $e->form_name ?: 'Enquiry' }}</span>
                                    @if ($e->lead_id)<a href="{{ url('pipelines') }}?lead_id={{ $e->lead_id }}">Lead #{{ $e->lead_id }}</a>@else<span>—</span>@endif
                                    <span class="ig-pill {{ ['created' => 'is-ok', 'skipped' => 'is-test', 'error' => 'is-err'][$e->status] ?? '' }}">{{ ucfirst($e->status) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                @endif
                @if ($isAdmin)
                <form class="ig-ch-form" data-settings="{{ route('social.account.settings', $a) }}">
                    <label>New leads go to
                        <select class="form-select form-select-sm" name="pipeline_id" data-pipe>
                            <option value="">Don't create leads</option>
                            @foreach ($pipelines as $pid => $pname)<option value="{{ $pid }}" @selected($a->setting('pipeline_id') == $pid)>{{ $pname }}</option>@endforeach
                        </select></label>
                    <label>Stage
                        <select class="form-select form-select-sm" name="stage_id" data-stage data-current="{{ $a->setting('stage_id') }}"></select></label>
                    <label>Responsible user
                        <select class="form-select form-select-sm" name="user_id"><option value="">Nobody (company)</option>
                            @foreach ($users as $uid => $uname)<option value="{{ $uid }}" @selected($a->setting('user_id') == $uid)>{{ $uname }}</option>@endforeach</select></label>
                    @if ($prov === 'facebook_leads')
                        <label class="ig-wide">Only these form IDs <span class="fw-normal text-muted">(optional, comma separated)</span>
                            <input class="form-control form-control-sm" name="form_ids" value="{{ implode(', ', (array) $a->setting('form_ids', [])) }}"></label>
                    @endif
                    <div class="ig-ch-btns ig-wide">
                        <button class="btn btn-sm btn-primary">Save</button>
                        <button type="button" class="btn btn-sm btn-light border" data-test="{{ route('social.account.test', $a) }}">Send a test {{ in_array($prov, ['instagram', 'facebook']) ? 'message' : 'lead' }}</button>
                        @if (($prov === 'linkedin' || ($prov === 'indiamart' && $a->access_token)) && $a->status !== 'test')<button type="button" class="btn btn-sm btn-light border" data-poll="{{ route('social.account.poll', $a) }}">Check now</button>@endif
                        <button type="button" class="btn btn-sm btn-link text-danger ms-auto" data-remove="{{ route('social.account.destroy', $a) }}" data-name="{{ $a->name }}">Disconnect</button>
                    </div>
                </form>
                @endif
            </div>
        @empty
            <div class="ig-empty">Nothing connected yet.</div>
        @endforelse
    </div>

    @if (false)
    <details class="ig-setup">
        <summary>How to set up (one time, for your developer)</summary>
        @if (in_array($prov, ['instagram', 'facebook', 'facebook_leads']))
            <ol>
                <li>Create a <b>Business</b> app at developers.facebook.com and add <b>Facebook Login for Business</b>, <b>Messenger</b>, <b>Instagram</b> and <b>Webhooks</b>.</li>
                <li>Valid OAuth redirect URI: <code>{{ $metaRedirect }}</code></li>
                <li>Webhooks → Page and Instagram: callback URL <code>{{ $webhookUrl }}</code> with the verify token from <code>META_WEBHOOK_VERIFY_TOKEN</code>; subscribe to <code>messages</code> and <code>leadgen</code>. The URL must be public HTTPS (your live server, or a tunnel for testing).</li>
                <li>Put <code>META_APP_ID</code>, <code>META_APP_SECRET</code> and <code>META_WEBHOOK_VERIFY_TOKEN</code> in <code>.env</code>. Status here: app {{ $metaReady ? 'set' : 'not set' }}, verify token {{ $verifyTokenSet ? 'set' : 'not set' }}.</li>
                <li>While the app is in development, people with a role on the app can use it. For everyone else, Meta must approve <code>pages_messaging</code>, <code>instagram_manage_messages</code> and <code>leads_retrieval</code> (App Review + business verification).</li>
            </ol>
        @elseif ($prov === 'linkedin')
            <ol>
                <li>Create an app at linkedin.com/developers linked to your company page, and request the <b>Lead Sync API</b> product (LinkedIn approves it).</li>
                <li>Authorized redirect URL: <code>{{ $linkedinRedirect }}</code></li>
                <li>Put <code>LINKEDIN_CLIENT_ID</code> and <code>LINKEDIN_CLIENT_SECRET</code> in <code>.env</code>. Status here: {{ $linkedinReady ? 'set' : 'not set' }}.</li>
            </ol>
        @else
            <ol>
                <li><b>Instant (Push API):</b> connect the channel, copy its push URL, then in the IndiaMART seller panel open Lead Manager → <b>Import / Export leads</b> → <b>CRM Integration</b> → <b>Push API</b> and paste the URL. IndiaMART sends every new enquiry to it at once. The URL must be public HTTPS (your live server).</li>
                <li><b>Backup (Pull API):</b> on the same IndiaMART page generate the <b>CRM key</b> and paste it when connecting. SetuCRM then also asks IndiaMART every {{ config('social.indiamart.poll_minutes') }} minutes, so nothing is missed if a push fails (IndiaMART allows one request per 5 minutes).</li>
                <li>Repeat enquiries are recognised by their IndiaMART query ID and are never added twice.</li>
            </ol>
        @endif
    </details>
    @endif
    @if ($prov === 'indiamart')
    <details class="ig-setup">
        <summary>How to set up IndiaMART</summary>
        <ol>
            <li><b>Instant (Push API):</b> connect the channel, copy its push URL, then in the IndiaMART seller panel open Lead Manager → <b>Import / Export leads</b> → <b>CRM Integration</b> → <b>Push API</b> and paste the URL.</li>
            <li><b>Backup (Pull API):</b> on the same IndiaMART page generate the <b>CRM key</b> and paste it when connecting. SetuCRM then also asks IndiaMART every {{ config('social.indiamart.poll_minutes') }} minutes, so nothing is missed.</li>
            <li>Repeat enquiries are recognised by their IndiaMART query ID and are never added twice.</li>
        </ol>
    </details>
    @endif
    @endif
</template>
@endforeach

<style>
.ig-push { border: 1px solid var(--bs-border-color); border-radius: 6px; padding: 10px 12px; margin: 10px 0; background: var(--bs-tertiary-bg); }
.ig-push-head { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; font-size: 13px; }
.ig-push-row { display: flex; gap: 6px; align-items: center; margin-bottom: 4px; }
.ig-push-row input { font-family: ui-monospace, Menlo, monospace; font-size: 12px !important; }
.ig-log { list-style: none; padding: 0; margin: 0 0 10px; font-size: 12px; border: 1px solid var(--bs-border-color); border-radius: 6px; }
.ig-log li { display: grid; grid-template-columns: 110px minmax(0, 1fr) auto auto; gap: 10px; align-items: center; padding: 6px 10px; border-top: 1px solid var(--bs-border-color); }
.ig-log li:first-child { border-top: 0; }
.ig-log li > span:first-child { color: var(--bs-secondary-color); }
.ig { min-height: calc(100vh - var(--app-header-height, 58px) - 40px); background: var(--bs-body-bg); border: 1px solid var(--bs-border-color); border-radius: 6px; overflow: clip; }
.ig-top { display: flex; align-items: center; gap: 24px; padding: 0 24px; height: 64px; border-bottom: 1px solid var(--bs-border-color); background: var(--bs-tertiary-bg); }
.ig-top h4 { margin: 0; font-family: 'PT Sans Caption', 'PT Sans', sans-serif; font-size: 13px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; }
.ig-tabs { display: flex; border: 1px solid var(--bs-border-color); border-radius: 4px; overflow: hidden; }
.ig-tabs button { border: 0; border-right: 1px solid var(--bs-border-color); background: none; padding: 5px 14px; font-size: 13px; color: var(--bs-secondary-color); }
.ig-tabs button:last-child { border-right: 0; }
.ig-tabs button.is-on { background: rgba(var(--bs-primary-rgb), .14); color: var(--bs-primary); font-weight: 700; }
.ig-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #2FB67C; margin-right: 4px; }
.ig-body { padding: 8px 24px 40px; max-width: 1280px; }
.ig-sec { margin-top: 20px; }
.ig-sec h5 { font-size: 15px; font-weight: 700; margin: 0 0 12px; }
.ig-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(168px, 1fr)); gap: 16px; }
.ig-tile { display: flex; flex-direction: column; gap: 6px; text-align: left; background: none; border: 0; padding: 0; color: var(--bs-body-color); }
.ig-logo { height: 84px; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 32px; color: #fff; background: var(--tone); box-shadow: inset 0 0 0 1px rgba(0,0,0,.06); transition: transform .12s; }
.ig-tile:hover .ig-logo, .ig-tile:focus-visible .ig-logo { transform: translateY(-2px); }
.ig-name { font-size: 14px; font-weight: 700; line-height: 1.2; }
.ig-desc { font-size: 12px; color: var(--bs-secondary-color); line-height: 1.35; min-height: 32px; }
.ig-state { align-self: flex-start; font-size: 12px; border: 1px solid var(--bs-border-color); border-radius: 4px; padding: 2px 10px; color: var(--bs-secondary-color); }
.ig-tile.is-installed .ig-state { border-color: transparent; color: #1E9E5A; padding-left: 0; font-weight: 700; }
.ig-card { border: 1px solid var(--bs-border-color); border-radius: 6px; overflow: hidden; }
.ig-table { width: 100%; font-size: 13px; }
.ig-table th { font-size: 12px; color: var(--bs-secondary-color); padding: 8px 12px; border-bottom: 1px solid var(--bs-border-color); font-weight: 700; }
.ig-table td { padding: 9px 12px; border-bottom: 1px solid var(--bs-border-color); vertical-align: top; }
.ig-table tr:last-child td { border-bottom: 0; }
.ig-pill { display: inline-block; font-size: 11px; font-weight: 700; padding: 1px 8px; border-radius: 4px; background: var(--bs-tertiary-bg); color: var(--bs-secondary-color); }
.ig-pill.is-ok { background: rgba(47,182,124,.15); color: #1E9E5A; }
.ig-pill.is-test { background: rgba(242,153,74,.18); color: #A35A12; }
.ig-pill.is-err { background: rgba(var(--bs-danger-rgb), .12); color: var(--bs-danger); }
/* drawer */
.ig-drawer { position: fixed; inset: 0; z-index: 1065; background: rgba(15, 34, 49, .45); display: flex; justify-content: flex-end; }
.ig-drawer[hidden] { display: none; }
.ig-drawer-in { width: min(640px, 100vw); height: 100%; background: var(--bs-body-bg); box-shadow: -12px 0 32px rgba(0,0,0,.2); display: flex; flex-direction: column; }
.ig-drawer-head { display: flex; align-items: center; justify-content: space-between; padding: 18px 24px; border-bottom: 1px solid var(--bs-border-color); }
.ig-drawer-head h5 { margin: 0; font-size: 18px; font-weight: 700; }
.ig-drawer-body { padding: 18px 24px 40px; overflow-y: auto; font-size: 13px; }
.ig-lead { font-size: 14px; line-height: 1.55; }
.ig-actions { display: flex; flex-wrap: wrap; gap: 8px; margin: 14px 0 18px; }
.ig-inline { display: flex; flex-wrap: wrap; gap: 6px; flex: 1 1 100%; }
.ig-inline input { flex: 1 1 200px; }
.ig-ch { border: 1px solid var(--bs-border-color); border-radius: 6px; padding: 12px; margin-bottom: 10px; }
.ig-ch-head { display: flex; align-items: center; gap: 10px; }
.ig-av { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; flex: none; }
.ig-av-ph { display: inline-flex; align-items: center; justify-content: center; background: var(--bs-tertiary-bg); font-weight: 700; }
.ig-err { margin-top: 8px; font-size: 12px; color: var(--bs-danger); }
.ig-ch-form { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin-top: 12px; }
.ig-ch-form label { font-size: 12px; font-weight: 700; color: var(--bs-secondary-color); display: flex; flex-direction: column; gap: 3px; margin: 0; }
.ig-wide { grid-column: 1 / -1; }
.ig-ch-btns { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.ig-empty { color: var(--bs-secondary-color); padding: 10px 0; }
.ig-conn { border: 1px solid var(--bs-border-color); border-radius: 8px; padding: 12px 14px; margin: 4px 0 14px; background: var(--bs-tertiary-bg); }
.ig-conn.is-ready { background: none; }
.ig-conn-head { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 14px; }
.ig-conn details { margin-top: 8px; }
.ig-conn summary { cursor: pointer; font-weight: 700; color: var(--bs-primary); font-size: 13px; }
.ig-conn-steps { margin: 10px 0; padding-left: 18px; line-height: 1.6; }
.ig-copy { list-style: none; margin: 2px 0 8px -18px; display: flex; gap: 6px; }
.ig-copy input { flex: 1; min-width: 0; font-family: ui-monospace, Menlo, monospace; font-size: 12px; border: 1px solid var(--bs-border-color); border-radius: 6px; padding: 4px 8px; background: var(--bs-body-bg); color: var(--bs-body-color); }
.ig-conn-form { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 8px; }
.ig-conn-form label { font-size: 12px; font-weight: 700; color: var(--bs-secondary-color); display: flex; flex-direction: column; gap: 3px; margin: 0; }
.ig-conn-btns { grid-column: 1 / -1; display: flex; gap: 6px; }
.ig-step2 { margin: 6px 0 -6px; font-size: 14px; }
@media (max-width: 720px) { .ig-conn-form { grid-template-columns: 1fr; } }
.ig-setup { margin-top: 18px; border: 1px solid var(--bs-border-color); border-radius: 6px; padding: 10px 14px; background: var(--bs-tertiary-bg); }
.ig-setup summary { cursor: pointer; font-weight: 700; }
.ig-setup ol { margin: 10px 0 0; padding-left: 18px; line-height: 1.7; }
.ig-setup code { word-break: break-all; }
@media (max-width: 720px) { .ig-ch-form { grid-template-columns: 1fr; } .ig-top { flex-wrap: wrap; height: auto; padding: 10px 16px; } .ig-body { padding: 8px 16px 40px; } }
@media (prefers-reduced-motion: reduce) { .ig-logo { transition: none; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const STAGES = @json($stages);
    const names = { instagram: 'Instagram', facebook: 'Facebook Messenger', facebook_leads: 'Facebook Lead Ads', linkedin: 'LinkedIn Lead Gen Forms', indiamart: 'IndiaMART', google: 'Google sign-in (Gmail)' };
    const note = (m, k) => window.SetuToast ? SetuToast(m, k || 'success') : alert(m);
    const drawer = document.getElementById('igDrawer'), body = document.getElementById('igDrawerBody');
    const call = (url, method, data) => fetch(url, { method, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'Content-Type': 'application/json' }, body: data ? JSON.stringify(data) : undefined })
        .then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message || d.error || 'Failed'); return d; });

    function fillStages(form) {
        const pipe = form.querySelector('[data-pipe]'), st = form.querySelector('[data-stage]');
        const list = STAGES[pipe.value] || [];
        st.innerHTML = '<option value="">First stage</option>' + list.map((s) => '<option value="' + s.id + '">' + s.name.replace(/</g, '&lt;') + '</option>').join('');
        if (st.dataset.current) st.value = st.dataset.current;
        st.disabled = !pipe.value;
    }
    function open(key) {
        const tpl = document.getElementById('tpl-' + key);
        if (!tpl) return;
        document.getElementById('igDrawerTitle').textContent = names[key] || key;
        body.innerHTML = ''; body.appendChild(tpl.content.cloneNode(true));
        body.querySelectorAll('.ig-ch-form').forEach((f) => { fillStages(f); f.querySelector('[data-pipe]').addEventListener('change', () => { f.querySelector('[data-stage]').dataset.current = ''; fillStages(f); }); });
        drawer.hidden = false; drawer.dataset.key = key;
        const u = new URL(location.href); u.searchParams.set('open', key); history.replaceState(null, '', u);
        setTimeout(() => (drawer.querySelector('[data-close]') || drawer).focus(), 30);
    }
    function close() { drawer.hidden = true; const u = new URL(location.href); u.searchParams.delete('open'); history.replaceState(null, '', u); }

    document.querySelectorAll('[data-tile]').forEach((t) => t.addEventListener('click', () => { if (t.dataset.href) location.href = t.dataset.href; else open(t.dataset.tile); }));
    drawer.addEventListener('click', (e) => { if (e.target === drawer || e.target.closest('[data-close]')) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !drawer.hidden) close(); });
    document.querySelectorAll('[data-sec].ig-tabs button, .ig-tabs button').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('.ig-tabs button').forEach((x) => x.classList.toggle('is-on', x === b));
        const s = b.dataset.sec;
        document.querySelectorAll('.ig-sec').forEach((sec) => { sec.hidden = s !== 'all' && s !== 'installed' && sec.dataset.sec !== s; });
        document.querySelectorAll('.ig-tile').forEach((t) => { t.hidden = s === 'installed' && !t.classList.contains('is-installed'); });
    }));

    body.addEventListener('submit', async (e) => {
        e.preventDefault();
        const f = e.target;
        try {
            if (f.matches('[data-connector]')) {
                const btn = f.querySelector('button'); btn.disabled = true; btn.textContent = 'Checking…';
                const d = await call(@json(route('social.connector.save')), 'POST', Object.assign({ provider: f.dataset.connector }, Object.fromEntries(new FormData(f))));
                note(d.message, d.ok ? 'success' : 'warning');
                setTimeout(() => { location.href = location.pathname + '?open=' + drawer.dataset.key; }, d.ok ? 900 : 2500);
                return;
            }
            if (f.matches('[data-indiamart]')) { await call(@json(route('social.indiamart.save')), 'POST', Object.fromEntries(new FormData(f))); location.reload(); return; }
            if (f.matches('[data-settings]')) {
                const d = Object.fromEntries(new FormData(f)); d.create_leads = !!d.pipeline_id;
                await call(f.dataset.settings, 'POST', d);
                note('Saved');
            }
        } catch (err) { note(err.message, 'error'); const b = f.querySelector('button'); if (b) { b.disabled = false; b.textContent = 'Save and check'; } }
    });
    body.addEventListener('click', async (e) => {
        const cv = e.target.closest('[data-copyv]');
        if (cv) {
            const inp = cv.parentElement.querySelector('input');
            try { await navigator.clipboard.writeText(inp.value); } catch (err) { inp.select(); document.execCommand('copy'); }
            cv.textContent = 'Copied'; setTimeout(() => { cv.textContent = 'Copy'; }, 1500);
            return;
        }
        const ct = e.target.closest('[data-conn-test]');
        if (ct) {
            ct.disabled = true;
            try { const d = await call(@json(route('social.connector.test')), 'POST', { provider: ct.dataset.connTest }); note(d.message); }
            catch (err) { note(err.message, 'error'); }
            ct.disabled = false;
            return;
        }
        const cp = e.target.closest('[data-copy]');
        if (cp) {
            const inp = cp.parentElement.querySelector('[data-push-url]');
            try { await navigator.clipboard.writeText(inp.value); } catch (err) { inp.select(); document.execCommand('copy'); }
            cp.textContent = 'Copied'; setTimeout(() => { cp.textContent = 'Copy'; }, 1500);
            return;
        }
        const pn = e.target.closest('[data-push-new]');
        if (pn) {
            const had = !!pn.parentElement.querySelector('[data-push-url]');
            if (had) {
                const ok = await Swal.fire({ icon: 'warning', title: 'Make a new push URL?', text: 'The current URL stops working. Update it in IndiaMART afterwards.', showCancelButton: true, confirmButtonText: 'Make new URL' });
                if (!ok.isConfirmed) return;
            }
            try { await call(pn.dataset.pushNew, 'POST'); location.href = location.pathname + '?open=indiamart'; } catch (err) { Swal.fire({ icon: 'error', title: err.message }); }
            return;
        }
        const b = e.target.closest('[data-test], [data-poll], [data-remove], [data-sandbox]'); if (!b) return;
        try {
            if (b.dataset.sandbox) { await call(@json(route('social.sandbox')), 'POST', { provider: b.dataset.sandbox }); location.href = location.pathname + '?open=' + b.dataset.sandbox; return; }
            if (b.dataset.test) {
                b.disabled = true;
                const d = await call(b.dataset.test, 'POST');
                b.disabled = false;
                const lead = d.lead_id ? 'Lead #' + d.lead_id + (d.status === 'matched' ? ' (matched an existing lead)' : ' created') : (d.note || 'No lead created — choose a pipeline and save first.');
                const r = await Swal.fire({ icon: d.lead_id ? 'success' : 'info', title: 'Test sent', text: lead, showCancelButton: !!d.lead_id, confirmButtonText: d.lead_id ? 'Open lead' : 'OK', cancelButtonText: 'Close' });
                if (r.isConfirmed && d.lead_id) location.href = @json(url('pipelines')) + '?lead_id=' + d.lead_id;
                else location.href = location.pathname + '?open=' + drawer.dataset.key;
            }
            if (b.dataset.poll) { const d = await call(b.dataset.poll, 'POST'); note(d.new + ' new lead' + (d.new === 1 ? '' : 's')); }
            if (b.dataset.remove) {
                const r = await Swal.fire({ title: 'Disconnect "' + b.dataset.name + '"?', text: 'New messages and leads stop arriving. Conversations and leads already in SetuCRM stay.', showCancelButton: true, confirmButtonText: 'Disconnect', confirmButtonColor: '#dc3545' });
                if (!r.isConfirmed) return;
                await call(b.dataset.remove, 'DELETE'); location.href = location.pathname + '?open=' + drawer.dataset.key;
            }
        } catch (err) { b.disabled = false; note(err.message, 'error'); }
    });
    const want = new URLSearchParams(location.search).get('open'); if (want) open(want);
});
</script>
@endsection
