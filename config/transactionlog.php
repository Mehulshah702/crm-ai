<?php

/*
|--------------------------------------------------------------------------
| Transaction log (super admin → Transaction logs)
|--------------------------------------------------------------------------
|
| One row for every request that comes into SetuCRM (API, webhooks, MCP, and
| the things people do in the app) and for every call SetuCRM makes out
| (WhatsApp, SMS, AI, Google, customers' webhooks ...), tied together by a
| trace id so one transaction can be read from start to finish.
|
| Off by default: set TXLOG_ENABLED=true in .env and run `php artisan config:clear`.
| See docs/transaction-log.md.
*/

return [

    'enabled' => (bool) env('TXLOG_ENABLED', false),

    /** Database connection for the two log tables (null = the default connection). */
    'connection' => env('TXLOG_DB_CONNECTION'),

    'retention' => [
        /** Rows (who / what / status / time) are kept this long. */
        'meta_days' => (int) env('TXLOG_RETENTION_DAYS', 90),
        /** Request / response bodies of successful calls are kept this long. Failed calls keep theirs as long as the row. */
        'bodies_days' => (int) env('TXLOG_BODIES_DAYS', 14),
    ],

    /** Largest body stored, in bytes. Longer bodies are cut and marked "truncated". */
    'caps' => [
        'body' => 16384,          // API / webhook / outgoing call bodies
        'ui_body' => 4096,        // things people do in the app
        'mcp_request' => 4096,    // MCP polls a lot: keep the arguments, only a taste of the answer
        'mcp_response' => 2048,
        'headers' => 8192,
    ],

    /** Page views (GET) inside the app are not logged unless you turn this on. Saves (POST/PUT/PATCH/DELETE) are. */
    'log_ui_gets' => (bool) env('TXLOG_UI_GETS', false),
    'log_ui_posts' => (bool) env('TXLOG_UI_POSTS', true),

    /** Queue jobs: "off", "failed" (default) or "all". Calls a job makes are always logged. */
    'log_jobs' => env('TXLOG_JOBS', 'failed'),

    /** Emails sent (recipients and subject only, never the body). */
    'log_mail' => (bool) env('TXLOG_MAIL', true),

    /** Send the trace id back as X-Setu-Trace-Id so a caller can quote it. */
    'response_header' => true,

    /** Records touched per transaction that are listed on the detail page. */
    'max_affected' => 200,

    /** "Slow" filter default, in ms. */
    'slow_ms' => (int) env('TXLOG_SLOW_MS', 2000),

    /** Paths never logged (Str::is patterns, no leading slash). */
    'exclude_paths' => [
        'up', 'superadmin/transaction-logs*', 'broadcasting/*', 'livewire/*', '_ignition/*', '_debugbar/*',
        'build/*', 'assets/*', 'storage/*', 'favicon.ico', 'robots.txt',
    ],

    /** Paths that are machine-to-machine: every method is logged, with full bodies. */
    'machine_paths' => ['api/*', 'walite/webhook', 'social/webhook/*', 'auth/google/callback', 'contacts/google-drive/callback'],

    /** Which integration an incoming path belongs to (first match wins). */
    'inbound' => [
        ['api/mcp/*', 'mcp'],
        ['api/v1/telecaller/*', 'telecaller'],
        ['api/v1/callyzer/*', 'callyzer'],
        ['api/msg91/*', 'msg91'],
        ['api/pro/*', 'setu-pro'],
        ['api/v1/website-events/*', 'website-events'],
        ['api/v1/webhooks/receive/*', 'stage-webhook'],
        ['api/v1/leads', 'leads-api'],
        ['api/v2/*', 'bulk-gate-api'],
        ['walite/webhook', 'whatsapp-lite'],
        ['social/webhook/meta', 'meta'],
        ['social/webhook/indiamart/*', 'indiamart'],
        ['auth/google/*', 'google-oauth'],
        ['contacts/google-drive/callback', 'google-oauth'],
    ],

    /** Which integration an outgoing call belongs to, by host (fnmatch; "host" or "host:port"). First match wins. */
    'hosts' => [
        ['generativelanguage.googleapis.com', 'ai'],
        ['*.googleapis.com', 'google'],
        ['accounts.google.com', 'google'],
        ['*.facebook.com', 'meta'],
        ['*.instagram.com', 'meta'],
        ['*.msg91.com', 'msg91'],
        ['api.openai.com', 'ai'],
        ['api.anthropic.com', 'ai'],
        ['openrouter.ai', 'ai'],
        ['api.groq.com', 'ai'],
        ['*.linkedin.com', 'linkedin'],
        ['*.indiamart.com', 'indiamart'],
    ],

    /** What each integration key is called on the page. */
    'labels' => [
        'mcp' => 'MCP', 'telecaller' => 'Telecaller', 'callyzer' => 'Callyzer', 'msg91' => 'MSG91 WhatsApp',
        'setu-pro' => 'Setu Pro app', 'website-events' => 'Website events', 'stage-webhook' => 'Stage webhook',
        'leads-api' => 'Leads API', 'bulk-gate-api' => 'Bulk gate API', 'whatsapp-lite' => 'WhatsApp Lite',
        'meta' => 'Meta (Facebook / Instagram)', 'indiamart' => 'IndiaMART', 'google-oauth' => 'Google sign-in',
        'google' => 'Google', 'ai' => 'AI provider', 'linkedin' => 'LinkedIn', 'customer-webhook' => 'Customer webhook',
        'whatsapp-lite-gateway' => 'WhatsApp Lite gateway', 'telecaller-api' => 'Telecaller API', 'email' => 'Email',
        'queue' => 'Queue job', 'web-ui' => 'In the app', 'api' => 'Other API', 'external' => 'Other (outgoing)',
    ],

    /** Incoming integration → kind. Anything not listed is "api". (Outgoing calls are "http", a customer's webhook "webhook".) */
    'kinds' => [
        'mcp' => 'mcp',
        'telecaller' => 'webhook', 'callyzer' => 'webhook', 'msg91' => 'webhook', 'whatsapp-lite' => 'webhook',
        'meta' => 'webhook', 'indiamart' => 'webhook', 'stage-webhook' => 'webhook', 'website-events' => 'webhook',
        'web-ui' => 'ui',
    ],
];
