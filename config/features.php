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

    // Owner rule 19 Dec 2026: a lead coming into a pipeline (new, or from the Data Source) gets a "First call" manual call card.
    'first_call_card' => (bool) env('FIRST_CALL_CARD', true),
    'first_call_card_delay' => (int) env('FIRST_CALL_CARD_DELAY', 120),

    /*
    |--------------------------------------------------------------------------
    | Follow-ups: AI only
    |--------------------------------------------------------------------------
    |
    | On for now: follow-ups are created and changed automatically only by
    | the AI (MCP tool calls; see App\Support\AiContext).
    | People can still complete, reschedule, delete or change the channel of
    | a follow-up with the lead panel's buttons, a stage change still
    | cancels the lead's open follow-ups, and a connected call still
    | completes today's call follow-up. Blocked while on:
    |  - the nightly job re-booking a missed follow-up for today (it still
    |    marks overdue ones as missed),
    |  - a person closing a lead (won / lost) completing its follow-ups,
    |  - removing a stage template deleting its follow-ups,
    |  - follow-ups sent in from the Telecaller app.
    | Set FOLLOWUPS_AI_ONLY=false in .env (then `php artisan config:clear`)
    | to give these back.
    |
    */

    'followups_ai_only' => (bool) env('FOLLOWUPS_AI_ONLY', true),

];
