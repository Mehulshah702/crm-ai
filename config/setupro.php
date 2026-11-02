<?php

// Setu Pro: duplicate control, AI assistant, calls (telecaller app), activity order. See app/SetuPro.
return [
    'layout' => 'admin.layouts.admin',
    'layout_section' => 'content',

    // AI chat model. Any provider with the OpenAI /chat/completions format (OpenRouter, OpenAI, Groq, Together,
    // DeepSeek, Ollama…). Falls back to the WhatsApp auto-reply settings (AI_REPLY_*) when AI_ASSIST_* is empty.
    'ai' => [
        'endpoint' => env('AI_ASSIST_ENDPOINT') ?: env('AI_REPLY_ENDPOINT', 'https://openrouter.ai/api/v1/chat/completions'),
        'key' => env('AI_ASSIST_KEY') ?: env('AI_REPLY_KEY'),
        'model' => env('AI_ASSIST_MODEL') ?: env('AI_REPLY_MODEL'),
        'timeout' => (int) env('AI_ASSIST_TIMEOUT', 60),
        'max_tokens' => (int) env('AI_ASSIST_MAX_TOKENS', 1500),
        'site_name' => env('AI_REPLY_SITE_NAME', 'Setu CRM'),
    ],

    // Speech-to-text for call recordings: an OpenAI-style /audio/transcriptions endpoint
    // (OpenAI whisper-1 / gpt-4o-mini-transcribe, Groq whisper-large-v3…).
    'transcribe' => [
        'endpoint' => env('AI_TRANSCRIBE_ENDPOINT', ''),
        'key' => env('AI_TRANSCRIBE_KEY', ''),
        'model' => env('AI_TRANSCRIBE_MODEL') ?: 'whisper-1',
        'language' => env('AI_TRANSCRIBE_LANGUAGE', ''),   // empty = auto (Hindi, Gujarati, English…)
    ],

    // A lead with no activity for this many days counts as "not contacted" (board badge, nudges, insights).
    'stale_days' => (int) env('SETU_STALE_DAYS', 3),
    'nudge_time' => env('SETU_NUDGE_TIME', '10:00'),        // daily, Asia/Kolkata
    'nudge_max' => 8,                                        // leads listed per person per day

    // When a lead already owned by one person contacts another person: alert both, at most once per this many hours.
    'cross_owner_alert_hours' => 12,

    'recordings_disk' => 'local',
    'recordings_dir' => 'pro-calls',
    'recording_max_mb' => 60,
    'timezone' => 'Asia/Kolkata',
];
