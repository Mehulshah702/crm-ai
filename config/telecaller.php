<?php

/*
 * Telecaller full sync (app/Telecaller). Telecaller posts every call, lead, note and scheduled call
 * to POST /api/v1/telecaller/webhook, signed with the shared secret; SetuCRM files each one in the
 * workspace whose admin email the event names. The read API lets SetuCRM check the connection.
 */
return [
    // Same value as SETUCRM_WEBHOOK_SECRET in Telecaller's .env.
    'webhook_secret' => env('TELECALLER_WEBHOOK_SECRET'),

    // Telecaller's site and SETUCRM_API_TOKEN from its .env (only for "Check connection").
    'api_url' => rtrim((string) env('TELECALLER_API_URL', ''), '/'),
    'api_token' => env('TELECALLER_API_TOKEN'),

    // Signed events older or newer than this are refused (replays).
    'max_clock_skew' => 300,

    // A stage move from Telecaller runs the stage's automations (WhatsApp, SMS, follow-ups) only for
    // activity this recent, so sending older records later does not message customers about old calls.
    'automation_window_hours' => 24,

    'timezone' => env('TELECALLER_TIMEZONE', 'Asia/Kolkata'),
];
