<?php

return [

    // Master switch. false = no deliveries are created at all.
    'enabled' => env('WEBHOOKS_ENABLED', true),

    // Queue the send jobs go to. A worker of its own (config/queue.php) so a
    // slow customer URL never delays stage-rule WhatsApp / email / SMS.
    'queue' => env('WEBHOOKS_QUEUE', 'webhooks'),

    // Seconds to wait for the customer's server.
    'timeout' => (int) env('WEBHOOKS_TIMEOUT', 10),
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
