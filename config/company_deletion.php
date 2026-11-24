<?php

return [
    /*
    | Who gets the warning email when a company delete is requested
    | (comma-separated). Empty = every super admin user (users.is_super_admin = 1).
    */
    'alert_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('COMPANY_DELETE_ALERT_EMAILS', ''))))),

    // Days the review link in that email stays valid.
    'link_days' => (int) env('COMPANY_DELETE_LINK_DAYS', 14),
];
