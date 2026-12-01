<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Call follow-up management pages
    |--------------------------------------------------------------------------
    |
    | The "Call follow-ups" menu section (Manual call follow-ups, Auto
    | follow-ups, Default follow-ups, Call report types) and its pages are
    | hidden for now. The code stays in the project; the built-in rules that
    | are already in place keep working. Set CALL_FOLLOWUP_PAGES=true in .env
    | (then `php artisan config:clear`) to bring the menu and pages back.
    |
    */

    'call_followup_pages' => (bool) env('CALL_FOLLOWUP_PAGES', false),

    /*
    |--------------------------------------------------------------------------
    | Automatic follow-ups
    |--------------------------------------------------------------------------
    |
    | Off for now: follow-ups are added by the AI (MCP connector) only. When
    | off, nothing books follow-ups on its own:
    |  - the Auto follow-up rules engine (new lead, stage, assigned, idle,
    |    not-answered retry, backfill sweeps),
    |  - the stage follow-up templates ("Default follow-ups", call and
    |    WhatsApp) on a stage change, when a template is set on a stage, and
    |    when a paused pipeline resumes.
    | Set AUTO_FOLLOWUPS=true in .env (then `php artisan config:clear`) to
    | switch them back on.
    |
    */

    'auto_followups' => (bool) env('AUTO_FOLLOWUPS', false),

];
