<?php

return [

    // Days of Pro granted to every new workspace before it picks a plan.
    'trial_days' => 30,

    /*
    |--------------------------------------------------------------------------
    | Plans
    |--------------------------------------------------------------------------
    |
    | The single source of truth for plan limits. `null` means unlimited.
    | `price` is the Stripe price env var name; `free` and `internal` have none.
    |
    */

    'plans' => [
        'free' => [
            'label' => 'Free',
            'price' => null,
            'monthly' => 0,
            'limits' => [
                'connections' => 2,
                'pipelines' => 1,
                'records' => 10000,
                'runs_per_month' => 20,
            ],
            'features' => [
                '2 source connections',
                '1 pipeline',
                '10,000 canonical records',
                '20 pipeline runs per month',
                'Email alerts on run failures',
            ],
        ],
        'pro' => [
            'label' => 'Pro',
            'price' => env('STRIPE_PRICE_PRO'),
            'monthly' => 19,
            'idr_monthly' => 199000,
            'limits' => [
                'connections' => 25,
                'pipelines' => 10,
                'records' => 500000,
                'runs_per_month' => 500,
            ],
            'features' => [
                '25 source connections',
                '10 pipelines',
                '500,000 canonical records',
                '500 pipeline runs per month',
                'Weekly digest email',
            ],
        ],
        'pro_plus' => [
            'label' => 'Pro Plus',
            'price' => env('STRIPE_PRICE_PRO_PLUS'),
            'monthly' => 29,
            'idr_monthly' => 299000,
            'limits' => [
                'connections' => 50,
                'pipelines' => 25,
                'records' => 2000000,
                'runs_per_month' => 2000,
            ],
            'features' => [
                '50 source connections',
                '25 pipelines',
                '2,000,000 canonical records',
                '2,000 pipeline runs per month',
                'Weekly digest email',
            ],
        ],
        'apex' => [
            'label' => 'Apex',
            'price' => env('STRIPE_PRICE_APEX'),
            'monthly' => 50,
            'idr_monthly' => 599000,
            'limits' => [
                'connections' => 100,
                'pipelines' => 50,
                'records' => 10000000,
                'runs_per_month' => 10000,
            ],
            'features' => [
                'Weekly digest email',
                '100 source connections',
                '50 pipelines',
                '10,000,000 canonical records',
                '10,000 pipeline runs per month',
                'Priority support',
            ],
        ],
        'internal' => [
            'label' => 'Internal',
            'price' => null,
            'monthly' => 0,
            'limits' => [
                'connections' => null,
                'pipelines' => null,
                'records' => null,
                'runs_per_month' => null,
            ],
            'features' => [
                'Unlimited everything',
            ],
        ],
    ],

];
