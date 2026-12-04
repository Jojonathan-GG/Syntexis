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

];
