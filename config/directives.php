<?php

return [
    // Analysis floor: fewer sampled rows than this produce no directives.
    'min_dataset_rows' => 50,
    'min_sample' => 30,
    'dimension_limit' => 2,
    'max_directives' => 5,
    'max_per_check' => 2,

    // Margin gap between a segment and the dataset, in percentage points.
    'margin_gap_points' => 4.0,

    // Discount band analysis.
    'discount_high_threshold' => 0.15,
    'discount_margin_gap_points' => 3.0,

    // High-margin segments worth pushing.
    'margin_premium_points' => 3.0,
    'low_volume_share' => 0.10,

    // Risk checks.
    'concentration_share' => 0.55,
    'status_share' => 0.15,
    'negative_statuses' => ['canceled', 'cancelled', 'refunded', 'failed', 'returned'],

    // Recent-versus-previous window.
    'trend_drop_ratio' => 0.20,
    'trend_min_rows' => 20,
    'window_days' => 14,

    'ai' => [
        'max_items' => 5,
        'title_chars' => 90,
        'summary_chars' => 220,
        'quota_reserve' => 5,
        'min_hours_between' => 24,
    ],
];
