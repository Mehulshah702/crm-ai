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

    // Legacy webhooks: deliveries created during an import, telecaller catch-up, sheet sync, bulk
    // action or the nightly follow-up job go to this queue instead of the normal one, so live events
    // never wait behind them. Payloads are unchanged. ON by default ("webhooks-bulk"); set
    // WEBHOOKS_BULK_QUEUE= (empty) to send them to the normal queue as before.
    'webhooks_bulk_queue' => env('WEBHOOKS_BULK_QUEUE', 'webhooks-bulk') ?: null,

    // Safety net (App\BulkGate\Burst): more than max_per_min events of one NON-live type for one company within a
    // minute, outside any bulk batch, and the rest of that minute's go to the bulk lane (rolling batch, logged).
    // 0 = off.
    'burst' => [
        'max_per_min' => (int) env('BULKGATE_BURST_MAX_PER_MIN', 60),
    ],

    // Scheduled runs that are usually small but can be big: after this many events in one run, the rest of the
    // run is one bulk batch (followups:plan, telecaller:sync-followups).
    'run_bulk_after' => (int) env('BULKGATE_RUN_BULK_AFTER', 20),

    // API / MCP rate limiting: off | observe (headers + counting, never refuses) | enforce (429).
    'rate_limit' => [
        'mode' => env('RATE_LIMIT_MODE', 'off'),
        'store' => env('RATE_LIMIT_STORE', 'database'),   // database | redis
        'live_per_min' => (int) env('RATE_LIMIT_LIVE_PER_MIN', 600),
        'bulk_per_min' => (int) env('RATE_LIMIT_BULK_PER_MIN', 60),
        // Whole server, all companies together (0 = no server cap). Bulk calls are refused once less than
        // server_live_reserve of it is left, so live calls still get through; live calls only when it is empty.
        'server_per_min' => (int) env('RATE_LIMIT_SERVER_PER_MIN', 2000),
        'server_live_reserve' => (float) env('RATE_LIMIT_SERVER_LIVE_RESERVE', 0.25),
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

    // Delivery-health alerts (OPS_ALERTS_ENABLED): checked every 5 minutes, at most one email per
    // company and problem per cooldown. Recipients: OPS_ALERT_EMAILS (comma-separated), else every super admin.
    'ops_alerts' => [
        'emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('OPS_ALERT_EMAILS', ''))))),
        'delay_seconds' => (int) env('OPS_ALERT_DELAY_SECONDS', 300),
        'failures_per_hour' => (int) env('OPS_ALERT_FAILURES_PER_HOUR', 50),
        'cooldown_minutes' => (int) env('OPS_ALERT_COOLDOWN_MINUTES', 60),
    ],

    // Webhooks v2 delivery (only for endpoints switched to api_version 2).
    'webhooks_v2' => [
        'queue' => env('WEBHOOKS_V2_QUEUE', 'webhooks-v2'),
        // POSTs one endpoint may have open (sending or waiting to retry) at once.
        'endpoint_inflight' => (int) env('WEBHOOKS_V2_ENDPOINT_INFLIGHT', 2),
        // …and live sends (WhatsApp, SMS, new leads) up to this many.
        'live_endpoint_inflight' => (int) env('WEBHOOKS_V2_LIVE_ENDPOINT_INFLIGHT', 4),
        // Retry waits after a failed attempt (seconds); after the last one the send is failed.
        'retry_seconds' => [30, 120, 600, 1800, 7200, 21600],
        // A bulk batch with no new change for this long is summed up as bulk.completed.
        'bulk_idle_seconds' => (int) env('WEBHOOKS_V2_BULK_IDLE_SECONDS', 60),
        // How long a bulk.completed result_file_url works.
        'result_file_ttl_days' => (int) env('WEBHOOKS_V2_RESULT_FILE_TTL_DAYS', 7),
    ],

    // Telecaller sync: an event about something older than this many minutes is "catch-up"
    // (e.g. "Send older records"), and catch-up events of one company share a bulk batch
    // until none has arrived for batch_idle_seconds. Fresher events stay live (no batch).
    'telecaller' => [
        'catchup_after_minutes' => (int) env('TELECALLER_CATCHUP_AFTER_MINUTES', 15),
        'batch_idle_seconds' => (int) env('TELECALLER_BATCH_IDLE_SECONDS', 120),
    ],

    // MCP tools that change many records at once: each call runs as one bulk batch
    // (origin bulk_action). Imports and sheet syncs tag themselves (origin import / sheet_sync).
    'mcp_bulk_tools' => [
        'bulk_update_leads', 'change_leads_pipeline', 'walite_move_whatsapp_leads',
        'start_bulk_batch', 'resend_bulk_batch', 'retry_failed_bulk_recipients', 'retry_bulk_recipient',
        'send_bulk_sms', 'send_bulk_whatsapp', 'send_bulk_email',
        'bulk_delete_contacts', 'delete_contacts', 'convert_datasource_contacts',
        // Stage / data-source set-up that re-plans or moves many leads, sheet syncs, broadcasts, imports.
        'set_stage_followups', 'remove_stage_followups', 'update_builtin_followup_rules',
        'set_datasource_stage_connection', 'update_datasource_pipeline', 'sync_google_sheet_import', 'add_google_sheet_import',
        'walite_create_broadcast', 'walite_broadcast_action', 'delete_automations', 'import_contacts', 'revert_contact_import',
        // Deletes and moves that reach every lead of a pipeline, stage, user, number or company.
        'delete_pipeline', 'delete_stage', 'set_pipeline_vacation', 'delete_user', 'delete_company', 'walite_delete_account',
    ],

    // Tools that are bulk only when they get more than one record in this argument (one record stays live).
    // groups_share_lead is not here: it takes exactly one lead.
    'mcp_bulk_tools_when_many' => [
        'walite_run_salesbot' => 'lead_ids',
    ],

    // Bulk lane limits.
    'bulk_lane' => [
        'chunk_size' => 50,
        'max_items_per_min' => (int) env('BULK_LANE_MAX_ITEMS_PER_MIN', 3000),          // whole server
        'company_max_items_per_min' => (int) env('BULK_LANE_COMPANY_MAX_ITEMS_PER_MIN', 600), // per company (setting bulk_lane.max_items_per_min overrides)
        'max_items_per_job' => (int) env('BULK_LANE_MAX_ITEMS_PER_JOB', 10000),
        // Board bulk actions on more leads than this go to the lane (company setting bulk_lane.bulk_moves).
        'board_threshold' => (int) env('BULK_LANE_BOARD_THRESHOLD', 200),
        'max_open_jobs_per_company' => (int) env('BULK_LANE_MAX_OPEN_JOBS', 20),
        'workers' => (int) env('BULK_LANE_WORKERS', 1),
        // Adaptive throttle: when any of these is over its limit the chunk size halves (down to 10)
        // and the worker pauses; it grows back by 10 per healthy chunk.
        'throttle' => [
            'webhook_backlog' => (int) env('BULK_LANE_MAX_WEBHOOK_BACKLOG', 2000),   // pending v1 deliveries + v2 items
            'p95_chunk_ms' => (int) env('BULK_LANE_MAX_P95_CHUNK_MS', 20000),
            'db_threads_running' => (int) env('BULK_LANE_MAX_DB_THREADS_RUNNING', 25),
            'pause_seconds' => (int) env('BULK_LANE_PAUSE_SECONDS', 2),
        ],
        // How long a bulk_result link works.
        'result_ttl_hours' => (int) env('BULK_LANE_RESULT_TTL_HOURS', 72),
    ],

    // Per-company settings (setu_settings keys) that switch features on for one account.
    // Each only has an effect while the matching global switch above is on.
    'company_settings' => [
        'change_log.enabled' => 'change_log',
        'webhooks_v2.enabled' => 'webhooks_v2',
        'bulk_lane.api' => 'bulk_lane',            // bulk_submit / bulk_status / bulk_result / bulk_cancel
        'bulk_lane.imports' => 'bulk_lane',
        'bulk_lane.telecaller' => 'bulk_lane',
        'bulk_lane.sheets' => 'bulk_lane',
        'bulk_lane.bulk_messages' => 'bulk_lane',
        'bulk_lane.bulk_moves' => 'bulk_lane',
    ],
];
