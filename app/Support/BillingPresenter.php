<?php

namespace App\Support;

use App\Models\Organization;
use App\Services\PlanService;

class BillingPresenter
{
    /**
     * Props for the billing surface (page or settings tab).
     *
     * @return array<string, mixed>
     */
    public static function props(): array
    {
        $organization = Organization::current();
        $plan = PlanService::current();
        $subscription = $organization?->subscription();

        return [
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
            'renewalDate' => $subscription?->ends_at?->toIso8601String(),
            'paymentMethod' => $organization === null ? null : [
                'brand' => $organization->pm_type,
                'last_four' => $organization->pm_last_four,
            ],
            'invoices' => self::invoices($organization),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function invoices(?Organization $organization): array
    {
        if ($organization === null || ! $organization->hasStripeId() || ! PlanService::billingConfigured()) {
            return [];
        }

        try {
            return collect($organization->invoices())
                ->take(12)
                ->map(fn ($invoice): array => [
                    'id' => $invoice->id,
                    'date' => $invoice->date()->toIso8601String(),
                    'amount' => $invoice->total() / 100,
                    'status' => $invoice->status,
                    'pdf_url' => null,
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
