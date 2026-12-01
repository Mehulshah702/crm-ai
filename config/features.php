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

];
