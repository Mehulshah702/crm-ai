<?php

/*
|--------------------------------------------------------------------------
| Bulk gate, webhooks v2, change log and rate limits
|--------------------------------------------------------------------------
|
| Every switch here is OFF by default: with this file untouched SetuCRM behaves
| exactly as before. A feature runs for a company only when its global switch
| below is on AND the company's own setting (setu_settings) is on, so accounts
| are switched on one at a time. See docs/PLAN-bulk-gate.md.
|
*/

return [

    // Global switches (env). Per-company settings are listed under 'company_settings'.
    'flags' => [
        // Write change_events (the durable change log behind sync_changes and webhooks v2).
        'change_log' => (bool) env('CHANGE_LOG_ENABLED', false),

        // Allow webhook endpoints on api_version 2 (batching, fair per-company delivery, new signature).
        'webhooks_v2' => (bool) env('WEBHOOKS_V2_ENABLED', false),

        // Bulk jobs API and worker (bulk_submit / bulk_status / bulk_result / bulk_cancel).
        'bulk_lane' => (bool) env('BULK_LANE_ENABLED', false),

        // Delivery-health alert emails to the super admins.
        'ops_alerts' => (bool) env('OPS_ALERTS_ENABLED', false),
    ],

    // Legacy webhooks: when set (e.g. "webhooks-bulk"), deliveries created during an import,
    // telecaller catch-up, sheet sync or bulk action go to this queue instead of the normal
    // one, so live events never wait behind them. Payloads are unchanged. Empty = off.
    'webhooks_bulk_queue' => env('WEBHOOKS_BULK_QUEUE') ?: null,

    // API / MCP rate limiting: off | observe (headers + counting, never refuses) | enforce (429).
    'rate_limit' => [
        'mode' => env('RATE_LIMIT_MODE', 'off'),
        'store' => env('RATE_LIMIT_STORE', 'database'),   // database | redis
        'live_per_min' => (int) env('RATE_LIMIT_LIVE_PER_MIN', 120),
        'bulk_per_min' => (int) env('RATE_LIMIT_BULK_PER_MIN', 30),
    ],

    // Change log retention for sync_changes.
    'change_log_retention_days' => (int) env('CHANGE_LOG_RETENTION_DAYS', 30),

    // sync_changes never returns a change younger than this, so a change still being
    // committed is not skipped (seconds).
    'change_log_settle_seconds' => (int) env('CHANGE_LOG_SETTLE_SECONDS', 2),

    // Markers of transactions that hold change events (see App\BulkGate\Changes\OpenWrites).
    // The cache store must be shared by every PHP process (null = the default store).
    'change_log_cache_store' => env('CHANGE_LOG_CACHE_STORE'),
    'change_log_open_write_stale_seconds' => (int) env('CHANGE_LOG_OPEN_WRITE_STALE_SECONDS', 300),

    // Bulk lane limits.
    'bulk_lane' => [
        'chunk_size' => 50,
        'max_items_per_min' => (int) env('BULK_LANE_MAX_ITEMS_PER_MIN', 3000),          // whole server
        'company_max_items_per_min' => (int) env('BULK_LANE_COMPANY_MAX_ITEMS_PER_MIN', 600),
    ],

    // Per-company settings (setu_settings keys) that switch features on for one account.
    // Each only has an effect while the matching global switch above is on.
    'company_settings' => [
        'change_log.enabled' => 'change_log',
        'webhooks_v2.enabled' => 'webhooks_v2',
        'bulk_lane.imports' => 'bulk_lane',
        'bulk_lane.telecaller' => 'bulk_lane',
        'bulk_lane.sheets' => 'bulk_lane',
        'bulk_lane.bulk_messages' => 'bulk_lane',
        'bulk_lane.bulk_moves' => 'bulk_lane',
    ],
];
