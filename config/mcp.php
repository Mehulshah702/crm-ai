<?php

return [

    /*
    |--------------------------------------------------------------------------
    | MCP connections
    |--------------------------------------------------------------------------
    |
    | One entry per admin/tenant this app exposes an MCP endpoint for. Each is
    | reachable at POST /api/mcp/{slug} and gated by its own bearer token —
    | the slug in the URL plus that token together select the tenant, and
    | nothing in a tool call's arguments can point it at a different one.
    |
    | To onboard another admin: add an entry below, plus its
    | MCP_TOKEN_<KEY> in .env (add tenant_admin_email to pin that token to one admin). No other code
    | changes — every tool already takes the resolved tenant admin as a
    | plain argument.
    */
    'connections' => [

        'main' => [
            'token' => env('MCP_TOKEN_MAIN'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Master token
    |--------------------------------------------------------------------------
    |
    | Reuses the "main" connection's token as a root credential valid for
    | EVERY connection above, in addition to that connection's own token.
    | Anyone holding this value can act as any configured admin — treat it
    | exactly like a superadmin password, not a per-client secret.
    */
    'master_token' => env('MCP_TOKEN_MAIN'),

];
