<?php

return [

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
            'monthly' => 29,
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
        'scale' => [
            'label' => 'Scale',
            'price' => env('STRIPE_PRICE_SCALE'),
            'monthly' => 99,
            'limits' => [
                'connections' => null,
                'pipelines' => null,
                'records' => null,
                'runs_per_month' => null,
            ],
            'features' => [
                'Unlimited connections',
                'Unlimited pipelines',
                'Unlimited canonical records',
                'Unlimited pipeline runs',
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
