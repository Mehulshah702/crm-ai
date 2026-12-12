<?php

return [

    // Master switch. false = no deliveries are created at all.
    'enabled' => env('WEBHOOKS_ENABLED', true),

    // Queue the send jobs go to. A worker of its own (config/queue.php) so a
    // slow customer URL never delays stage-rule WhatsApp / email / SMS.
    'queue' => env('WEBHOOKS_QUEUE', 'webhooks'),

    // Lanes (App\Services\Webhooks\WebhookLanes). Each delivery goes to a queue chosen by its
    // event, so a flood of one kind (18,000 followup.missed at midnight, a telecaller sync) can
    // never hold up live WhatsApp events. Order: bulk (any delivery with a bulk_batch_id, see
    // bulkgate.webhooks_bulk_queue) > live > low > normal ('queue' above). A lane whose queue is
    // set empty in .env falls back to the normal queue (the behaviour before lanes).
    'live_queue' => env('WEBHOOKS_LIVE_QUEUE', 'webhooks-live') ?: null,
    'low_queue' => env('WEBHOOKS_LOW_QUEUE', 'webhooks-low') ?: null,

    // Events of the live lane: what a chat bot waits on. Override with a CSV in WEBHOOKS_LIVE_EVENTS.
    'live_events' => env('WEBHOOKS_LIVE_EVENTS')
        ? array_values(array_filter(array_map('trim', explode(',', (string) env('WEBHOOKS_LIVE_EVENTS')))))
        : [
            'walite.message.received', 'walite.message.sent', 'walite.message.edited', 'walite.message.deleted',
            'walite.group.message.received', 'walite.group.message.sent', 'walite.group.message.edited', 'walite.group.message.deleted',
            // A number going down / coming back: the Spark's auto-restarter (wa-autostart-events) acts on it at once.
            'walite.account.status_changed', 'walite.gateway.memory',
            'whatsapp.message.received', 'whatsapp.message.sent',
            // SMS conversations (Setu-SMS). The delivered tick is not live: it goes to the normal lane.
            'sms.received', 'sms.sent', 'sms.failed',
            'lead.created',
        ],

    // Events of the low lane: nobody waits on them second by second, and they come in floods.
    // Override with a CSV in WEBHOOKS_LOW_EVENTS.
    'low_events' => env('WEBHOOKS_LOW_EVENTS')
        ? array_values(array_filter(array_map('trim', explode(',', (string) env('WEBHOOKS_LOW_EVENTS')))))
        : ['followup.missed', 'followup.created', 'followup.completed', 'followup.updated', 'note.created'],

    // webhooks:lag (every minute) warns when the oldest waiting delivery of a lane is older than this
    // (seconds). Shown on Super admin → Delivery health and in ops:delivery-health alerts.
    'lag_alert_seconds' => [
        'live' => (int) env('WEBHOOKS_LAG_LIVE_SECONDS', 120),
        'normal' => (int) env('WEBHOOKS_LAG_NORMAL_SECONDS', 900),
        'low' => (int) env('WEBHOOKS_LAG_LOW_SECONDS', 7200),
        'bulk' => (int) env('WEBHOOKS_LAG_BULK_SECONDS', 7200),
    ],

    // Seconds to wait for the customer's server.
    'timeout' => (int) env('WEBHOOKS_TIMEOUT', 10),

    // Live lane: a slow receiver must not hold a live worker, so a shorter timeout, and two quick retries
    // (seconds) before the delivery joins the normal retry ladder below.
    'live_timeout' => (int) env('WEBHOOKS_LIVE_TIMEOUT', 5),
    'live_retry_seconds' => [15, 60],
    'connect_timeout' => 5,

    // Minutes to wait before each retry. 6 retries = 7 attempts over ~31 h.
    'retry_minutes' => [1, 5, 15, 60, 360, 1440],

    // After this many events in a row that failed every attempt, the
    // endpoint is switched off and the admin sees why on the Webhooks page.
    'disable_after_failures' => (int) env('WEBHOOKS_DISABLE_AFTER', 25),

    // Delivery log is kept this many days (webhooks:prune).
    'keep_days' => (int) env('WEBHOOKS_KEEP_DAYS', 30),

    // Only https:// URLs, and never private / internal addresses, unless
    // turned on for local development.
    'allow_http' => env('WEBHOOKS_ALLOW_HTTP', false),
    'allow_private_hosts' => env('WEBHOOKS_ALLOW_PRIVATE_HOSTS', false),

    // Most URLs a single company may register.
    'max_endpoints_per_company' => 10,

    'user_agent' => 'SetuCRM-Webhooks/1.0',
];
