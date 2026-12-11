<?php

declare(strict_types=1);

$cacheTtl = env('DECISIONS_CACHE_TTL');

return [
    /*
    |--------------------------------------------------------------------------
    | OpenRouter API Key
    |--------------------------------------------------------------------------
    |
    | Your OpenRouter API key used to authenticate Decisions API requests.
    |
    */
    'api_key' => env('OPENROUTER_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Decisions API Endpoint
    |--------------------------------------------------------------------------
    |
    | The full endpoint URL for submitting OpenRouter Decisions requests.
    |
    */
    'endpoint' => env('DECISIONS_ENDPOINT', 'https://openrouter.ai/api/alpha/decisions'),

    /*
    |--------------------------------------------------------------------------
    | Default Model & Fallbacks
    |--------------------------------------------------------------------------
    |
    | The primary decision model and ordered fallback chain used when a
    | failover-eligible error occurs (connection error, timeout, 429, 5xx, 402,
    | or invalid response output). Client 400/422 errors never fail over.
    |
    */
    'model' => env('DECISIONS_MODEL', 'typesafe/jev-1.14'),

    'fallbacks' => [
        'openai/gpt-6-luna-decisions',
    ],

    /*
    |--------------------------------------------------------------------------
    | Box-Capable Model Patterns
    |--------------------------------------------------------------------------
    |
    | Wildcard patterns matching models that support Box questions. Requests
    | containing Box questions validate against these patterns and skip
    | non-matching fallback models.
    |
    */
    'box_models' => [
        'typesafe/jev-1.14*',
        '~typesafe/jev-latest',
    ],

    /*
    |--------------------------------------------------------------------------
    | Request Timeouts & Retries
    |--------------------------------------------------------------------------
    |
    | Timeout in seconds per attempt, connect timeout in seconds, number of
    | retries per model on transient errors, and base delay in milliseconds.
    |
    */
    'timeout' => (int) env('DECISIONS_TIMEOUT', 20),

    'connect_timeout' => (int) env('DECISIONS_CONNECT_TIMEOUT', 5),

    'retries' => (int) env('DECISIONS_RETRIES', 1),

    'retry_delay_ms' => (int) env('DECISIONS_RETRY_DELAY_MS', 250),

    /*
    |--------------------------------------------------------------------------
    | Optional OpenRouter Attribution Headers
    |--------------------------------------------------------------------------
    */
    'headers' => [
        'http_referer' => env('DECISIONS_HTTP_REFERER'),
        'x_title' => env('DECISIONS_X_TITLE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Optional Provider Routing Preferences
    |--------------------------------------------------------------------------
    |
    | Passed as the top-level `provider` field on Decisions API requests when
    | non-null (see OpenRouter ProviderPreferences schema).
    |
    */
    'provider' => null,

    /*
    |--------------------------------------------------------------------------
    | Response Cache
    |--------------------------------------------------------------------------
    |
    | Caches responses by SHA-256 hash of (model, questions, state, assets).
    | `store` null uses the default Laravel cache store; `ttl` null caches
    | forever (or provide integer seconds).
    |
    */
    'cache' => [
        'enabled' => (bool) env('DECISIONS_CACHE_ENABLED', false),
        'store' => env('DECISIONS_CACHE_STORE'),
        'ttl' => $cacheTtl !== null && $cacheTtl !== '' ? (int) $cacheTtl : null,
        'prefix' => env('DECISIONS_CACHE_PREFIX', 'decisions:'),
    ],
];
