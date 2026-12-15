<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI request limit
    |--------------------------------------------------------------------------
    |
    | Maximum number of AI requests (chat + analysis) an organization may make
    | per minute. This protects the provider budget if a workspace is busy or
    | a client loops unexpectedly.
    |
    */

    'rate_limit_per_minute' => (int) env('AI_RATE_LIMIT_PER_MINUTE', 20),

    /*
    |--------------------------------------------------------------------------
    | Output token budget
    |--------------------------------------------------------------------------
    |
    | Hard ceiling on the tokens the model may generate per reply. Keeping it
    | bounded protects the workspace budget from runaway completions.
    |
    */

    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 800),

    /*
    |--------------------------------------------------------------------------
    | Managed AI (platform-provided)
    |--------------------------------------------------------------------------
    |
    | Zero-config AI fallback backed by Cloudflare Workers AI. Credentials come
    | from the environment and are never exposed to users. Organizations
    | without their own provider use managed AI under a hard daily cap.
    |
    */

    'managed' => [
        'enabled' => (bool) env('AI_MANAGED_ENABLED', true),
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        'api_token' => env('CLOUDFLARE_AI_API_TOKEN'),
        'base_url' => env('CLOUDFLARE_AI_BASE_URL', 'https://api.cloudflare.com/client/v4'),
        // Cheapest chat model on Workers AI — the managed gateway is a
        // zero-config fallback, so burn-rate beats brilliance here.
        'model' => env('CLOUDFLARE_AI_MODEL', '@cf/meta/llama-3.2-3b-instruct'),
        'daily_request_cap' => (int) env('AI_MANAGED_DAILY_CAP', 25),
    ],

];
