<?php

return [
    /*
     * Observe and emit events. This is separate from enforcement below.
     */
    'enabled' => env('CIRCUIT_BREAKER_ENABLED', true),

    /*
     * Actually block (open the circuit and fail the call) when a limit trips.
     * Off by default: the package observes and fires events until you opt in,
     * so it can never break a legitimate workload on a false anomaly.
     */
    'enforce' => env('CIRCUIT_BREAKER_ENFORCE', false),

    // null = all environments, or restrict, e.g. ['production'].
    'environments' => null,

    // On an internal error, allow the request rather than blocking it.
    'fail_open' => env('CIRCUIT_BREAKER_FAIL_OPEN', true),

    // Cache store for the spend window and the open-circuit flag. null = default.
    'cache_store' => env('CIRCUIT_BREAKER_CACHE'),

    /*
     * Requests to these hosts are governed. A host matches a key exactly or as
     * a subdomain of it.
     */
    'providers' => [
        'api.openai.com' => 'openai',
        'api.anthropic.com' => 'anthropic',
        'generativelanguage.googleapis.com' => 'gemini',
        'api.mistral.ai' => 'mistral',
        'api.groq.com' => 'groq',
        'api.cohere.ai' => 'cohere',
        'api.deepseek.com' => 'deepseek',
        'api.x.ai' => 'xai',
    ],

    'loop' => [
        // Maximum AI calls allowed within one request lifecycle.
        'max_calls_per_request' => (int) env('CIRCUIT_BREAKER_MAX_CALLS', 25),

        // Maximum times the same request fingerprint may repeat in one request.
        // A self-recursing agent trips this first.
        'max_repeats' => (int) env('CIRCUIT_BREAKER_MAX_REPEATS', 5),
    ],

    'spend' => [
        // Rolling window for per-principal accounting.
        'window_seconds' => (int) env('CIRCUIT_BREAKER_WINDOW', 60),

        // Estimated input tokens per principal per window before the circuit opens.
        'max_estimated_tokens' => (int) env('CIRCUIT_BREAKER_MAX_TOKENS', 200000),

        // AI calls per principal per window before the circuit opens.
        'max_calls' => (int) env('CIRCUIT_BREAKER_MAX_WINDOW_CALLS', 120),

        // How long the circuit stays open for a principal once tripped.
        'cooldown_seconds' => (int) env('CIRCUIT_BREAKER_COOLDOWN', 300),
    ],
];
