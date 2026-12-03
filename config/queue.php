<?php

// Webhook lane queues (config/webhooks.php). An empty lane falls back to the normal queue.
$webhookNormal = env('WEBHOOKS_QUEUE', 'webhooks') ?: 'webhooks';
$webhookLive = env('WEBHOOKS_LIVE_QUEUE', 'webhooks-live') ?: $webhookNormal;
$webhookLow = env('WEBHOOKS_LOW_QUEUE', 'webhooks-low') ?: $webhookNormal;
$webhookBulk = env('WEBHOOKS_BULK_QUEUE', 'webhooks-bulk') ?: $webhookNormal;
$v2 = env('WEBHOOKS_V2_QUEUE', 'webhooks-v2') ?: 'webhooks-v2';

return [

    /*
    |--------------------------------------------------------------------------
    | Default Queue Connection Name
    |--------------------------------------------------------------------------
    |
    | Laravel's queue API supports an assortment of back-ends via a single
    | API, giving you convenient access to each back-end using the same
    | syntax for every one. Here you may define a default connection.
    |
    */

    'default' => env('QUEUE_CONNECTION', 'sync'),

    /*
    |--------------------------------------------------------------------------
    | Scheduled Queue Workers
    |--------------------------------------------------------------------------
    |
    | Workers the scheduler starts every minute (app/Console/Kernel.php), so
    | the queue runs on hosting without a process supervisor. Each process
    | works its queues in the order listed and exits when they are empty.
    |
    | "automation" holds what a lead or contact is waiting on: stage-rule
    | WhatsApp / email / SMS, the automation a sheet import hands off, and
    | WhatsApp reply automation. "bulk" holds campaign sends, one job per
    | recipient, kept apart so a 5,000-message campaign never delays the
    | welcome message of a lead that arrived a minute ago. When there is no
    | campaign running, the bulk worker helps with automation.
    |
    | Raise a count to send faster; every process is one more PHP process
    | and one more database connection on the server.
    |
    */

    'scheduled_workers' => [
        'automation' => [
            'queues' => 'automation,default',
            'processes' => (int) env('QUEUE_AUTOMATION_WORKERS', 2),
        ],
        // Outgoing webhooks, on workers of their own so a slow customer URL
        // (up to config('webhooks.timeout') seconds) never holds up the
        // stage-rule WhatsApp / email / SMS above. Four lanes (config/webhooks.php,
        // App\Services\Webhooks\WebhookLanes): live WhatsApp events have workers that
        // take nothing else, the normal workers take live jobs first, and the low
        // (follow-ups, notes) and bulk lanes have workers of their own, so a live
        // event never waits behind a low or bulk job.
        'webhooks-live' => [
            'queues' => $webhookLive,
            'processes' => (int) env('QUEUE_WEBHOOK_LIVE_WORKERS', 4),
        ],
        'webhooks' => [
            'queues' => implode(',', array_unique([$webhookLive, $webhookNormal])),
            'processes' => (int) env('QUEUE_WEBHOOK_WORKERS', 2),
        ],
        'webhooks-low' => [
            'queues' => $webhookLow,
            'processes' => $webhookLow !== $webhookNormal ? (int) env('QUEUE_WEBHOOK_LOW_WORKERS', 1) : 0,
        ],
        'bulk' => [
            'queues' => 'bulk,automation,default',
            'processes' => (int) env('QUEUE_BULK_WORKERS', 1),
        ],
        // Bulk gate: webhooks made by imports / syncs / bulk actions / the nightly follow-up job,
        // kept apart from live ones. On by default (WEBHOOKS_BULK_QUEUE=webhooks-bulk).
        'webhooks-bulk' => [
            'queues' => $webhookBulk,
            'processes' => $webhookBulk !== $webhookNormal ? (int) env('QUEUE_WEBHOOK_BULK_WORKERS', 1) : 0,
        ],
        // Bulk gate: webhooks v2 sends (fairly scheduled by webhooks:v2-pump), in the same lanes
        // ("<WEBHOOKS_V2_QUEUE>-live", "-low", "-bulk"). Only with WEBHOOKS_V2_ENABLED.
        'webhooks-v2-live' => [
            'queues' => $v2.'-live',
            'processes' => env('WEBHOOKS_V2_ENABLED') ? (int) env('QUEUE_WEBHOOK_V2_LIVE_WORKERS', 2) : 0,
        ],
        'webhooks-v2' => [
            'queues' => $v2.'-live,'.$v2,
            'processes' => env('WEBHOOKS_V2_ENABLED') ? (int) env('QUEUE_WEBHOOK_V2_WORKERS', 2) : 0,
        ],
        'webhooks-v2-low' => [
            'queues' => $v2.'-low',
            'processes' => env('WEBHOOKS_V2_ENABLED') ? (int) env('QUEUE_WEBHOOK_V2_LOW_WORKERS', 1) : 0,
        ],
        'webhooks-v2-bulk' => [
            'queues' => $v2.'-bulk',
            'processes' => env('WEBHOOKS_V2_ENABLED') ? (int) env('QUEUE_WEBHOOK_V2_BULK_WORKERS', 1) : 0,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Connections
    |--------------------------------------------------------------------------
    |
    | Here you may configure the connection information for each server that
    | is used by your application. A default configuration has been added
    | for each back-end shipped with Laravel. You are free to add more.
    |
    | Drivers: "sync", "database", "beanstalkd", "sqs", "redis", "null"
    |
    */

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver' => 'database',
            'table' => 'jobs',
            'queue' => 'default',
            // Longer than the slowest job (SendWhatsappReplyJob allows 180s
            // for an AI reply). A job still running past this is handed to a
            // second worker, which would send its message twice.
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 240),
            'after_commit' => false,
        ],

        'beanstalkd' => [
            'driver' => 'beanstalkd',
            'host' => 'localhost',
            'queue' => 'default',
            'retry_after' => 90,
            'block_for' => 0,
            'after_commit' => false,
        ],

        'sqs' => [
            'driver' => 'sqs',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'prefix' => env('SQS_PREFIX', 'https://sqs.us-east-1.amazonaws.com/your-account-id'),
            'queue' => env('SQS_QUEUE', 'default'),
            'suffix' => env('SQS_SUFFIX'),
            'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
            'after_commit' => false,
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => env('REDIS_QUEUE', 'default'),
            'retry_after' => 90,
            'block_for' => null,
            'after_commit' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Job Batching
    |--------------------------------------------------------------------------
    |
    | The following options configure the database and table that store job
    | batching information. These options can be updated to any database
    | connection and table which has been defined by your application.
    |
    */

    'batching' => [
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'job_batches',
    ],

    /*
    |--------------------------------------------------------------------------
    | Failed Queue Jobs
    |--------------------------------------------------------------------------
    |
    | These options configure the behavior of failed queue job logging so you
    | can control which database and table are used to store the jobs that
    | have failed. You may change them to any database / table you wish.
    |
    */

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'mysql'),
        'table' => 'failed_jobs',
    ],

];
