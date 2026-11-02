<?php

/*
| Social lead channels for SetuCRM: Instagram & Facebook (Meta), LinkedIn Lead Gen Forms, IndiaMART.
| Official APIs only — no unofficial logins — so connected pages and ad accounts stay safe.
*/
return [
    'middleware' => ['web', 'auth', 'admin'],
    'layout' => 'admin.layouts.admin',
    'layout_section' => 'content',

    // Meta app (developers.facebook.com). One app covers Facebook Messenger, Instagram DMs and Lead Ads.
    'meta' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),   // any random string; the same value goes into Meta's webhook settings
        'graph_version' => env('META_GRAPH_VERSION', 'v21.0'),
        'scopes' => [
            'pages_show_list', 'pages_manage_metadata', 'pages_read_engagement', 'pages_messaging',
            'instagram_basic', 'instagram_manage_messages', 'leads_retrieval', 'business_management',
        ],
    ],

    // LinkedIn app (linkedin.com/developers) with the Lead Sync API product.
    'linkedin' => [
        'client_id' => env('LINKEDIN_CLIENT_ID'),
        'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
        'api_version' => env('LINKEDIN_API_VERSION', '202405'),
        'scopes' => ['r_ads', 'r_marketing_leadgen_automation', 'r_organization_admin'],
        'poll_minutes' => 10,
    ],

    // IndiaMART Lead Manager → "CRM Integration API" key (seller.indiamart.com).
    'indiamart' => [
        'poll_minutes' => 10,   // IndiaMART allows one call every 5 minutes per key
    ],

    // Leads created from social channels get these tags, and the source of the same name when it exists.
    'tags' => [
        'facebook_leads' => 'Facebook lead form',
        'facebook' => 'Facebook Messenger',
        'instagram' => 'Instagram',
        'linkedin' => 'LinkedIn lead form',
        'indiamart' => 'IndiaMART',
    ],
];
