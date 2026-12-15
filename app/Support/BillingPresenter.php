<?php

namespace App\Support;

use App\Models\Organization;
use App\Services\Billing\MidtransService;
use App\Services\Billing\NowPaymentsService;
use App\Services\PlanService;
use App\Services\TrialService;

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
        $trial = TrialService::state($organization);
        $planLabel = PlanService::plans()[$plan]['label'] ?? ucfirst($plan);

        if ($trial['active'] ?? false) {
            $planLabel .= ' (trial)';
        }

        return [
            'plan' => $plan,
            'planLabel' => $planLabel,
            'trial' => $trial,
            'plans' => PlanCatalog::publicPlans(),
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
            'gatewaySubscription' => self::gatewaySubscription($organization),
            'providers' => [
                'midtrans' => MidtransService::configured(),
                'crypto' => NowPaymentsService::configured(),
            ],
        ];
    }

    /**
     * The non-Stripe subscription, presented for the billing UI.
     *
     * @return array<string, mixed>|null
     */
    private static function gatewaySubscription(?Organization $organization): ?array
    {
        $row = $organization?->gatewaySubscription;

        if ($row === null) {
            return null;
        }

        return [
            'provider' => $row->provider,
            'plan_key' => $row->plan_key,
            'planKeyLabel' => PlanService::plans()[$row->plan_key]['label'] ?? ucfirst($row->plan_key),
            'status' => $row->status,
            'period_ends_at' => $row->period_ends_at?->toIso8601String(),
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
