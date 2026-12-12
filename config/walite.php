<?php

/*
|--------------------------------------------------------------------------
| WhatsApp Lite connector for SetuCRM
|--------------------------------------------------------------------------
| Table/column names below match SetuCRM's schema (checked against the
| migrations on 2026-10-30). Every record is scoped to a company by
| `admin_id`, the same way the rest of SetuCRM does it:
|     $user->admin_id ?? $user->id
*/

return [

    // Node.js gateway that holds the WhatsApp linked-device sessions.
    'gateway' => [
        'url' => env('WALITE_GATEWAY_URL', 'http://127.0.0.1:3100'),
        'key' => env('WALITE_GATEWAY_KEY'),
        'timeout' => 30,
        // Send from disk: give the gateway the file's path on this server instead of the file itself (base64), so a
        // brochure is read in small pieces instead of being held whole in the gateway's memory (~4x less RAM per
        // send). Turn on only once the gateway is updated AND runs on this same server. If the gateway cannot read
        // the file (older gateway, other server, folder not allowed) the message is sent the old way: nothing lost.
        'send_from_disk' => (bool) env('WALITE_SEND_FROM_DISK', false),
    ],

    // Shared secret used to verify webhook calls from the gateway (HMAC-SHA256).
    'webhook_secret' => env('WALITE_WEBHOOK_SECRET'),

    // Blade layout the connector pages extend, and the section they fill.
    'layout' => 'admin.layouts.admin',
    'layout_section' => 'content',

    // Same middleware as SetuCRM's admin panel (logged in, not super admin).
    'middleware' => ['web', 'auth', 'admin'],

    // Users with one of these roles manage every WhatsApp Lite account of their company.
    // The company owner (users.id == admin id) always can. Everyone else sees only
    // the account assigned to them.
    'admin_roles' => ['Admin'],

    // Default country code added when a number is saved without one.
    'default_country_code' => '91',
    // Phones are matched on their last N digits, so "+91 98765-43210" == "9876543210".
    'match_digits' => 10,

    // Where the CRM keeps files it owns (any Laravel disk; keep it private): template / broadcast / Salesbot
    // attachments, and messages from before chat files moved to the gateway. Chat files, received AND sent, are
    // NOT copied here: they stay in the gateway's DATA_DIR/media (one copy) and the CRM streams them from there
    // (App\WaLite\Services\GatewayMedia).
    'media_disk' => env('WALITE_MEDIA_DISK', 'local'),
    'max_upload_mb' => 16,

    // Shown on the connect page; the real value is HISTORY_DAYS in the gateway's .env.
    'history_days' => 30,

    // How often open chat windows check for new messages (milliseconds).
    'poll_ms' => 5000,

    /*
    |----------------------------------------------------------------------
    | SetuCRM tables
    |----------------------------------------------------------------------
    */
    'crm' => [
        'tenant_column' => 'admin_id',

        'users_table' => 'users',
        'user_name_column' => 'name',

        'pipelines_table' => 'pipelines',
        'pipeline_name_column' => 'name',

        'stages_table' => 'pipleline_stages',   // (sic) — SetuCRM's table name
        'stage_name_column' => 'name',
        'stage_pipeline_column' => 'pipeline_id',

        'contacts_table' => 'contacts',
        'contact_name_column' => 'name',
        // Phone numbers live in their own table in SetuCRM.
        'phones_table' => 'contact_company_phones',
        'phones_contact_column' => 'contact_id',
        'phones_number_column' => 'phone',

        'leads_table' => 'leads',
        'lead_name_column' => 'title',
        'lead_contact_column' => 'contact_id',
        'lead_pipeline_column' => 'pipeline_id',
        'lead_stage_column' => 'stage_id',
        'lead_assigned_column' => 'assigned_to',

        // Link to open a lead. {id} and {pipeline_id} are replaced.
        'lead_url' => '/pipelines?pipeline_id={pipeline_id}&lead_id={id}&open_tab=timeline',
    ],

    /*
    |----------------------------------------------------------------------
    | New chats from unknown numbers
    |----------------------------------------------------------------------
    | When on, a message from a number with no lead creates a lead (and a
    | contact, unless one already has the number), assigned to the account's
    | employee. Where it goes (CrmBridge::newLeadRoute): the account's own
    | pipeline and "stage for new leads", else the company default set on
    | WhatsApp Lite → Linked numbers ("Leads from new chats", which can also
    | switch this off per company or add numbers we message first), else the
    | employee's pipeline, else the master pipeline — first stage unless one
    | was chosen. Messages imported from history never create leads, except a
    | customer's message missed while the number was offline (see
    | missed_message_days below). When off,
    | the chat shows as "Not linked" in the Inbox and is linked by hand.
    */
    'auto_create_leads' => env('WALITE_AUTO_CREATE_LEADS', true),

    // Messages of the same customer (same number, even on two of our numbers) are stored one at a time, so
    // two that arrive together cannot make two leads or fight over one chat. This is how many seconds a
    // message waits for the one before it; past that the webhook answers 503 and the gateway retries.
    // The lock lives in the cache: use a driver all PHP processes share (file, database, redis), not "array".
    'ingest_lock_wait' => (int) env('WALITE_INGEST_LOCK_WAIT', 10),

    /*
    | Reconnect catch-up. After a (re)connect WhatsApp re-delivers messages ("append" upserts and history
    | batches, marked catchup by the gateway). They are stored, but handled as bulk: one bulk batch per reconnect
    | (origin walite_sync), webhooks on the bulk lane, one bulk.completed for webhooks v2 in summary mode, no new
    | lead, no Salesbot, no unread count. Only a CUSTOMER message sent while the number was offline (between
    | last_disconnected_at and the reconnect) and younger than catchup_live_max_hours stays live: lead, unread,
    | Salesbot and its own webhook on the live lane, as before. Our own messages in catch-up are never live.
    */
    'catchup_live_max_hours' => (int) env('WALITE_CATCHUP_LIVE_MAX_HOURS', 6),
    // Clock difference allowed between WhatsApp's message time and the gateway's disconnect / connect times.
    'catchup_clock_skew_seconds' => (int) env('WALITE_CATCHUP_CLOCK_SKEW_SECONDS', 120),

    // A Salesbot answers a missed message only if it is at most this many minutes old.
    'bot_reply_max_age_minutes' => (int) env('WALITE_BOT_REPLY_MAX_AGE_MINUTES', 30),

    // Pipeline board: colour the card of a lead that came in through WhatsApp.
    //   'entry_stage' — only while it is still in the stage it was created in (e.g. DATABASE)
    //   'always'      — in every stage
    //   'off'         — never
    'board_highlight' => env('WALITE_BOARD_HIGHLIGHT', 'entry_stage'),
    'lead_title_suffix' => ' Lead',   // matches SetuCRM's "<Contact> Lead" naming

    /*
    |----------------------------------------------------------------------
    | Lead timeline
    |----------------------------------------------------------------------
    | The Timeline tab shows WhatsApp Lite chats as grouped conversation
    | blocks (read live from walite_messages; each user can hide them with
    | the switch on the timeline). Messages within `group_gap_minutes` of
    | each other form one block.
    |
    | 'enabled' below is the OLD behaviour: one plain lead_histories row per
    | message. Off by default because the conversation blocks replace it.
    */
    'timeline_group_gap_minutes' => 60,
    'timeline' => [
        'enabled' => env('WALITE_TIMELINE_ENABLED', false),
        'action_received' => 'WhatsApp Lite Received',
        'action_sent' => 'WhatsApp Lite Sent',
        'include_history' => false,   // don't flood the timeline with the 30-day import
    ],

    // Broadcasts from linked numbers. WhatsApp may ban numbers that send in bulk,
    // so sending is slow on purpose (hard limits are in Automation\Models\Broadcast).
    'broadcast' => [
        'max_recipients' => 1000,
        // Leads with this tag are never broadcast to. Replying "STOP" adds it.
        'optout_tag' => 'No WhatsApp broadcast',
    ],
];
