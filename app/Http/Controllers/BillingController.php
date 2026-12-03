<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\PlanService;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(): Response
    {
        $organization = Organization::current();
        $plan = PlanService::current();

        return Inertia::render('Billing/Index', [
            'plan' => $plan,
            'planLabel' => PlanService::plans()[$plan]['label'] ?? ucfirst($plan),
            'plans' => collect(PlanService::plans())
                ->except('internal')
                ->map(fn (array $definition, string $key): array => [
                    'key' => $key,
                    'label' => $definition['label'],
                    'monthly' => $definition['monthly'],
                    'features' => $definition['features'],
                    'limits' => $definition['limits'],
                ])
                ->values()
                ->all(),
            'limits' => PlanService::limits($plan),
            'usage' => PlanService::usage(),
            'billingConfigured' => PlanService::billingConfigured(),
            'hasSubscription' => $organization?->subscribed() ?? false,
            'renewalDate' => $organization?->subscription()?->ends_at?->toIso8601String(),
            'paymentMethod' => $organization === null ? null : [
                'brand' => $organization->pm_type,
                'last_four' => $organization->pm_last_four,
            ],
            'invoices' => [],
        ]);
    }
}
