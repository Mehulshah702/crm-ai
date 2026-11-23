<?php

namespace App\Social\Http;

use App\Social\Models\SocialAccount;
use App\Social\Models\SocialLeadEvent;
use App\Social\Services\IndiaMart;
use App\Social\Services\LinkedIn;
use App\Social\Services\Meta;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Settings → Integrations (Kommo-style marketplace) and the connect flows for social channels. */
class IntegrationsController extends Controller
{
    private function adminId(): int
    {
        $u = auth()->user();

        return (int) ($u->admin_id ?? $u->id);
    }

    private function isAdmin(): bool
    {
        $u = auth()->user();

        if (class_exists(\App\SetuPro\Services\Perm::class)) {
            return \App\SetuPro\Services\Perm::allows('integrations.manage', $u);   // Users → Roles
        }

        return (int) $u->id === $this->adminId() || (method_exists($u, 'hasRole') && $u->hasRole('Admin'));
    }

    public function index()
    {
        $adminId = $this->adminId();
        $accounts = SocialAccount::where('admin_id', $adminId)->orderBy('provider')->orderBy('name')->get();
        $events = SocialLeadEvent::where('admin_id', $adminId)->latest('id')->limit(25)->get();
        $wa = class_exists(\App\WaLite\Models\WaLiteAccount::class) ? \App\WaLite\Models\WaLiteAccount::where('admin_id', $adminId)->count() : 0;
        $mail = DB::getSchemaBuilder()->hasTable('lead_mail_accounts') ? DB::table('lead_mail_accounts')->where('admin_id', $adminId)->count() : 0;
        $pipelines = DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $adminId)->orderBy('id')->pluck('name', 'id');
        $stages = DB::table('pipleline_stages')->whereIn('pipeline_id', $pipelines->keys())->orderBy('position')->get(['id', 'name', 'pipeline_id'])->groupBy('pipeline_id');
        $users = DB::table('users')->where(fn ($q) => $q->where('id', $adminId)->orWhere('admin_id', $adminId))->orderBy('name')->pluck('name', 'id');

        return view('social.integrations.index', [
            'accounts' => $accounts, 'events' => $events, 'waCount' => $wa, 'mailCount' => $mail,
            'pipelines' => $pipelines, 'stages' => $stages, 'users' => $users, 'isAdmin' => $this->isAdmin(),
            'metaReady' => Meta::configured(), 'linkedinReady' => LinkedIn::configured(),
            'webhookUrl' => route('social.webhook.meta'), 'metaRedirect' => route('social.meta.callback'), 'linkedinRedirect' => route('social.linkedin.callback'),
            'verifyTokenSet' => (string) config('social.meta.verify_token') !== '',
            'connector' => \App\Social\Services\SocialConfig::state($adminId),
            'verifyToken' => (string) config('social.meta.verify_token'),
            'googleRedirect' => \Illuminate\Support\Facades\Route::has('leadmail.google.callback') ? route('leadmail.google.callback') : null,
            'googleReady' => (string) config('services.google.client_id') !== '' && (string) config('services.google.client_secret') !== '',
        ]);
    }

    /** Connector settings (Meta app, LinkedIn app, Google app) saved from this screen. */
    public function saveConnector(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        $provider = (string) $request->input('provider');
        abort_unless(isset(\App\Social\Services\SocialConfig::PROVIDERS[$provider]), 422, 'Unknown connector.');
        \App\Social\Services\SocialConfig::save($this->adminId(), $provider, $request->except(['provider', '_token']), auth()->id());
        [$ok, $msg] = \App\Social\Services\SocialConfig::test($provider);

        return response()->json(['ok' => $ok, 'message' => $ok ? 'Saved. '.$msg : 'Saved, but: '.$msg]);
    }

    public function testConnector(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        [$ok, $msg] = \App\Social\Services\SocialConfig::test((string) $request->input('provider'));

        return response()->json(['ok' => $ok, 'message' => $msg], $ok ? 200 : 422);
    }

    /* --------------------------------------------------------- Meta */

    public function metaConnect(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        $kind = in_array($request->query('kind'), ['instagram', 'facebook', 'facebook_leads'], true) ? $request->query('kind') : 'facebook';
        if (! Meta::configured()) {
            return redirect()->route('social.integrations', ['open' => $kind])->with('sx_error', 'Set up the Meta connector first: enter the App ID and App secret in step 1 below.');
        }
        $state = Str::random(32);
        $request->session()->put('social_meta', ['state' => $state, 'kind' => $kind]);

        return redirect()->away(Meta::loginUrl(route('social.meta.callback'), $state));
    }

    public function metaCallback(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        $s = (array) $request->session()->get('social_meta', []);
        if (! $request->filled('code') || ! hash_equals((string) ($s['state'] ?? ''), (string) $request->query('state'))) {
            return redirect()->route('social.integrations')->with('sx_error', $request->query('error_description') ?: 'Facebook connection was cancelled.');
        }
        try {
            $token = Meta::userToken($request->query('code'), route('social.meta.callback'));
            $pages = Meta::pages($token);
        } catch (\Throwable $e) {
            return redirect()->route('social.integrations')->with('sx_error', $e->getMessage());
        }
        $request->session()->put('social_meta_pages', encrypt($pages));

        return redirect()->route('social.meta.choose', ['kind' => $s['kind'] ?? 'facebook']);
    }

    public function metaChoose(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        $pages = $request->session()->has('social_meta_pages') ? decrypt($request->session()->get('social_meta_pages')) : [];
        $kind = $request->query('kind', 'facebook');

        return view('social.integrations.choose', ['kind' => $kind, 'pages' => $pages, 'label' => SocialAccount::PROVIDERS[$kind] ?? $kind]);
    }

    public function metaSave(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        $kind = $request->input('kind');
        abort_unless(in_array($kind, ['instagram', 'facebook', 'facebook_leads'], true), 422);
        $pages = collect($request->session()->has('social_meta_pages') ? decrypt($request->session()->get('social_meta_pages')) : [])->keyBy('id');
        $chosen = array_map('strval', (array) $request->input('pages', []));
        $made = 0;
        $errors = [];
        foreach ($chosen as $pageId) {
            $p = $pages[$pageId] ?? null;
            if (! $p) {
                continue;
            }
            $ig = $p['instagram_business_account'] ?? null;
            if ($kind === 'instagram' && ! $ig) {
                $errors[] = $p['name'].': no Instagram professional account is linked to this Page.';
                continue;
            }
            try {
                Meta::subscribePage($pageId, $p['access_token']);
            } catch (\Throwable $e) {
                $errors[] = $p['name'].': '.$e->getMessage();
            }
            SocialAccount::withTrashed()->updateOrCreate(
                ['admin_id' => $this->adminId(), 'provider' => $kind, 'external_id' => $kind === 'instagram' ? $ig['id'] : $pageId],
                ['name' => $kind === 'instagram' ? ($ig['name'] ?? $ig['username'] ?? $p['name']) : $p['name'], 'username' => $ig['username'] ?? null,
                    'parent_external_id' => $kind === 'instagram' ? $pageId : null, 'avatar_url' => $kind === 'instagram' ? ($ig['profile_picture_url'] ?? null) : ($p['picture']['data']['url'] ?? null),
                    'access_token' => $p['access_token'], 'status' => 'connected', 'last_error' => null, 'deleted_at' => null, 'created_by' => auth()->id()]
            );
            $made++;
        }
        $request->session()->forget('social_meta_pages');

        return redirect()->route('social.integrations', ['open' => $kind])
            ->with($errors ? 'sx_error' : 'sx_ok', $made ? "Connected $made ".SocialAccount::PROVIDERS[$kind].' channel'.($made === 1 ? '' : 's').'. Choose the pipeline for new leads below.'.($errors ? ' '.implode(' ', $errors) : '') : implode(' ', $errors));
    }

    /* --------------------------------------------------------- LinkedIn */

    public function linkedinConnect(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        if (! LinkedIn::configured()) {
            return redirect()->route('social.integrations', ['open' => 'linkedin'])->with('sx_error', 'Set up the LinkedIn connector first: enter the Client ID and Client secret in step 1 below.');
        }
        $state = Str::random(32);
        $request->session()->put('social_li_state', $state);

        return redirect()->away(LinkedIn::loginUrl(route('social.linkedin.callback'), $state));
    }

    public function linkedinCallback(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        if (! $request->filled('code') || ! hash_equals((string) $request->session()->pull('social_li_state'), (string) $request->query('state'))) {
            return redirect()->route('social.integrations')->with('sx_error', $request->query('error_description') ?: 'LinkedIn connection was cancelled.');
        }
        try {
            $tok = LinkedIn::token($request->query('code'), route('social.linkedin.callback'));
            $accounts = LinkedIn::adAccounts($tok['access_token']);
        } catch (\Throwable $e) {
            return redirect()->route('social.integrations')->with('sx_error', $e->getMessage());
        }
        foreach ($accounts as $a) {
            SocialAccount::withTrashed()->updateOrCreate(['admin_id' => $this->adminId(), 'provider' => 'linkedin', 'external_id' => (string) $a['id']], [
                'name' => $a['name'], 'access_token' => $tok['access_token'], 'refresh_token' => $tok['refresh_token'] ?? null,
                'token_expires_at' => now()->addSeconds((int) ($tok['expires_in'] ?? 5184000)), 'status' => 'connected', 'last_error' => null,
                'deleted_at' => null, 'created_by' => auth()->id(), 'last_sync_at' => now()->subDay(),
            ]);
        }

        return redirect()->route('social.integrations', ['open' => 'linkedin'])->with('sx_ok', count($accounts)
            ? 'Connected '.count($accounts).' LinkedIn ad account'.(count($accounts) === 1 ? '' : 's').'. New form leads are fetched every '.config('social.linkedin.poll_minutes').' minutes.'
            : 'Signed in, but this LinkedIn user manages no ad accounts.');
    }

    /* --------------------------------------------------------- IndiaMART */

    public function indiamartSave(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        // The CRM key is optional: with only the push URL, IndiaMART sends enquiries the moment they arrive.
        $d = $request->validate(['name' => 'required|string|max:120', 'key' => 'nullable|string|min:10|max:200']);
        $key = trim((string) ($d['key'] ?? ''));
        SocialAccount::create(['admin_id' => $this->adminId(), 'provider' => 'indiamart', 'name' => $d['name'],
            'external_id' => 'im-'.substr(hash('sha256', $key !== '' ? $key : Str::random(40)), 0, 16),
            'access_token' => $key !== '' ? $key : null, 'status' => 'connected', 'created_by' => auth()->id(), 'last_sync_at' => now()->subDay(),
            'settings' => ['push_token' => Str::random(48), 'pipeline_id' => DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $this->adminId())->orderBy('id')->value('id'), 'create_leads' => true]]);

        return response()->json(['ok' => true]);
    }

    /** Make (or replace) the secret push URL of an IndiaMART channel; the old URL stops working. */
    public function indiamartPushUrl(SocialAccount $account)
    {
        abort_unless($this->isAdmin() && (int) $account->admin_id === $this->adminId() && $account->provider === 'indiamart', 403);
        $account->settings = array_merge((array) $account->settings, ['push_token' => Str::random(48)]);
        $account->save();

        return response()->json(['ok' => true, 'url' => route('social.webhook.indiamart', $account->setting('push_token'))]);
    }

    /* --------------------------------------------------------- per channel */

    public function settings(Request $request, SocialAccount $account)
    {
        abort_unless($this->isAdmin() && (int) $account->admin_id === $this->adminId(), 403);
        $d = $request->validate(['pipeline_id' => 'nullable|integer', 'stage_id' => 'nullable|integer', 'user_id' => 'nullable|integer',
            'create_leads' => 'nullable|boolean', 'form_ids' => 'nullable|string|max:1000', 'name' => 'nullable|string|max:120']);
        $pipelineOk = ! $d['pipeline_id'] || DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $this->adminId())->where('id', $d['pipeline_id'])->exists();
        abort_unless($pipelineOk, 422, 'Unknown pipeline');
        $account->settings = array_merge((array) $account->settings, [
            'pipeline_id' => $d['pipeline_id'] ?: null, 'stage_id' => $d['stage_id'] ?: null, 'user_id' => $d['user_id'] ?: null,
            'create_leads' => (bool) ($d['create_leads'] ?? true),
            'form_ids' => array_values(array_filter(array_map('trim', explode(',', (string) ($d['form_ids'] ?? ''))))),
        ]);
        if (! empty($d['name'])) {
            $account->name = $d['name'];
        }
        $account->save();

        return response()->json(['ok' => true]);
    }

    /** "Send a test lead": runs the real lead pipeline with sample data (marked as test). */
    public function test(SocialAccount $account)
    {
        abort_unless($this->isAdmin() && (int) $account->admin_id === $this->adminId(), 403);
        $n = random_int(1000, 9999);
        if ($account->provider === 'indiamart') {
            IndiaMart::ingest($account, ['UNIQUE_QUERY_ID' => 'test-'.Str::random(10), 'SENDER_NAME' => 'Test Buyer '.$n, 'SENDER_MOBILE' => '+91-90000'.$n.'1',
                'SENDER_EMAIL' => 'buyer'.$n.'@example.com', 'SENDER_COMPANY' => 'Test Agro Traders', 'SENDER_CITY' => 'Rajkot', 'SENDER_STATE' => 'Gujarat',
                'QUERY_PRODUCT_NAME' => 'Bio Fertilizer', 'QUERY_MESSAGE' => 'Need price for 500 kg. Please call.', 'QUERY_TYPE' => 'W', 'QUERY_TIME' => now()->format('Y-m-d H:i:s')], true);
        } elseif (in_array($account->provider, ['facebook_leads', 'linkedin'], true)) {
            Meta::ingestFormLead($account, 'test-'.Str::random(12), 'test-form', 'Test lead form', [
                'full_name' => 'Test Lead '.$n, 'phone_number' => '+91 90000 '.$n.'2', 'email' => 'lead'.$n.'@example.com',
                'company_name' => 'Test Farms', 'city' => 'Nashik', 'Which product?' => 'Bio Stimulants',
            ], true);
        } else {
            Meta::handle(['object' => $account->provider === 'instagram' ? 'instagram' : 'page', 'entry' => [[
                'id' => $account->external_id, 'time' => now()->getTimestampMs(),
                'messaging' => [['sender' => ['id' => 'test-'.$n], 'recipient' => ['id' => $account->external_id], 'timestamp' => now()->getTimestampMs(),
                    'message' => ['mid' => 'test-'.Str::random(16), 'text' => 'Hi, I saw your post. What is the price of your bio stimulant?']]],
            ]]]);
            \App\Social\Models\SocialThread::where('account_id', $account->id)->where('external_user_id', 'test-'.$n)->whereNull('name')->update(['name' => 'Test Customer '.$n]);
        }
        $ev = SocialLeadEvent::where('account_id', $account->id)->latest('id')->first();

        return response()->json(['ok' => true, 'lead_id' => $ev->lead_id ?? \App\Social\Models\SocialThread::where('account_id', $account->id)->latest('id')->value('lead_id'),
            'status' => $ev->status ?? 'message', 'note' => $ev->error ?? null]);
    }

    /** Try a channel before Meta / LinkedIn approval: a local test channel that only takes test leads. */
    public function sandbox(Request $request)
    {
        abort_unless($this->isAdmin(), 403);
        $p = $request->validate(['provider' => 'required|in:'.implode(',', array_keys(SocialAccount::PROVIDERS))])['provider'];
        $a = SocialAccount::create(['admin_id' => $this->adminId(), 'provider' => $p, 'name' => 'Test '.SocialAccount::PROVIDERS[$p],
            'external_id' => 'sandbox-'.Str::random(10), 'status' => 'test', 'created_by' => auth()->id(),
            'settings' => ['pipeline_id' => DB::table('pipelines')->whereNull('datasource_pipeline_id')->where('admin_id', $this->adminId())->orderBy('id')->value('id'), 'create_leads' => true]]);

        return response()->json(['ok' => true, 'id' => $a->id]);
    }

    public function poll(SocialAccount $account)
    {
        abort_unless($this->isAdmin() && (int) $account->admin_id === $this->adminId(), 403);
        try {
            if ($account->provider === 'indiamart' && ! $account->access_token) {
                return response()->json(['message' => 'Add the CRM key to check IndiaMART now. Push leads arrive by themselves.'], 422);
            }
            $n = $account->provider === 'linkedin' ? LinkedIn::poll($account) : ($account->provider === 'indiamart' ? IndiaMart::poll($account) : 0);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'new' => $n]);
    }

    public function destroy(SocialAccount $account)
    {
        abort_unless($this->isAdmin() && (int) $account->admin_id === $this->adminId(), 403);
        $account->delete();   // soft: conversations and lead history stay

        return response()->json(['ok' => true]);
    }
}
