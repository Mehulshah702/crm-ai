<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // SetuCRM Helper (helper.setucrm.com): new companies and employees are pushed to its incoming webhook.
    // The super admin screen (Helper sync) can override both; the token is an admin token (sk_admin_...).
    'helper' => [
        'url' => env('HELPER_URL', 'https://helper.setucrm.com'),
        'token' => env('HELPER_ADMIN_TOKEN'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', env('APP_URL') . '/auth/google/callback'),
        // Restricted to the Google Picker API — used client-side by the
        // Contacts → Connect Google Drive sheet picker, safe to expose.
        'picker_api_key' => env('GOOGLE_PICKER_API_KEY'),
    ],

    // Separate OAuth client from 'google' above — used only by the super
    // admin Google login, so it isn't tied to the same app as Drive/Sheets.
    'google_login' => [
        'client_id' => env('GOOGLE_LOGIN_CLIENT_ID'),
        'client_secret' => env('GOOGLE_LOGIN_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_LOGIN_REDIRECT_URI', env('APP_URL') . '/auth/google/callback'),
    ],

    'callyzer' => [
        'webhook_secret' => env('CALLYZER_WEBHOOK_SECRET'),
    ],

    'msg91' => [
        'authkey'         => env('MSG91_AUTHKEY'),
        'whatsapp_number' => env('MSG91_WHATSAPP_INTEGRATED_NUMBER'),
    ],

    /*
     * AI-chosen WhatsApp replies. Off until a model is wired into
     * App\Services\AiReplyResolver — see that class for what "wiring it up"
     * means. While this is false, automations set to AI mode fall back to their
     * keyword branches, so turning it on is a switch, not a migration.
     */
    'ai_reply' => [
        'enabled' => env('AI_REPLY_ENABLED', false),

        // Which driver class talks to the provider. 'openai' covers every
        // provider that speaks the OpenAI /chat/completions format — OpenRouter,
        // OpenAI, Groq, Together, DeepSeek, Ollama and friends. A provider with a
        // different request shape gets its own driver class rather than flags.
        'driver'   => env('AI_REPLY_DRIVER', 'openai'),
        'endpoint' => env('AI_REPLY_ENDPOINT', 'https://openrouter.ai/api/v1/chat/completions'),
        'key'      => env('AI_REPLY_KEY'),
        'model'    => env('AI_REPLY_MODEL', 'google/gemma-4-26b-a4b-it:free'),

        // A customer is waiting on this reply, so fail fast: a slow provider
        // should hand back to keyword matching, not hold the webhook open.
        'timeout'  => env('AI_REPLY_TIMEOUT', 20),

        // Reasoning models write out their working before the answer. Too small a
        // budget truncates them mid-thought and the reply is lost, so this is
        // generous — the answer is only ever a handful of tokens.
        'max_tokens' => env('AI_REPLY_MAX_TOKENS', 1024),

        // Ask the provider for a JSON object rather than free text. This is what
        // keeps a reasoning model's chain of thought out of the answer — the
        // working goes to its own field and the content is just the decision.
        // Providers that reject response_format are retried without it, so this
        // is safe to leave on; turn it off only to rule it out while debugging.
        'json_mode' => env('AI_REPLY_JSON_MODE', true),

        // OpenRouter uses these for attribution on its dashboard; harmless
        // elsewhere. Anything set here is sent as extra request headers.
        'headers' => array_filter([
            'HTTP-Referer' => env('AI_REPLY_SITE_URL'),
            'X-Title'      => env('AI_REPLY_SITE_NAME'),
        ]),
    ],

    // Setu-SMS: the separate SMS website and app that share this database (docs/setu-sms.md). Both empty = the link is switched off.
    'setu_sms' => [
        'url' => env('SETU_SMS_URL'),         // https://sms.example.com (the nav link, and where rules send SMS requests)
        'secret' => env('SETU_SMS_SECRET'),   // the same value as SETUCRM_SHARED_SECRET in Setu-SMS's .env
        // "something changed" hints sent to Setu-SMS so it syncs at once (docs/setu-sms-sync.md). false = pull only: Setu-SMS still catches up every minute.
        'nudge' => env('SETU_SMS_NUDGE', true),
        // Hand-over only: while the OLD Setu-SMS website is still live the directory answer also carries the Setu-SMS templates under the old key `sms_templates`.
        // Switch to false (or delete Directory::legacy) once the new website is deployed. MSG91 templates are never in it either way.
        'legacy_template_key' => env('SETU_SMS_LEGACY_TEMPLATE_KEY', true),
    ],

];
