<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Services\AuditService;
use App\Support\PlanMapper;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;

class StripeWebhookController extends CashierWebhookController
{
    /**
     * {@inheritdoc}
     */
    protected function handleCustomerSubscriptionCreated(array $payload)
    {
        $response = parent::handleCustomerSubscriptionCreated($payload);
        $this->syncPlan($payload['data']['object']);

        return $response;
    }

    /**
     * {@inheritdoc}
     */
    protected function handleCustomerSubscriptionUpdated(array $payload)
    {
        $response = parent::handleCustomerSubscriptionUpdated($payload);
        $this->syncPlan($payload['data']['object']);

        return $response;
    }

    /**
     * {@inheritdoc}
     */
    protected function handleCustomerSubscriptionDeleted(array $payload)
    {
        $response = parent::handleCustomerSubscriptionDeleted($payload);

        $organization = $this->organizationFor($payload['data']['object']['customer'] ?? null);

        if ($organization !== null && $organization->plan !== 'free') {
            $organization->forceFill(['plan' => 'free'])->save();
            AuditService::record('billing.plan_changed', $organization, 'Subscription cancelled; workspace moved to the Free plan.');
        }

        return $response;
    }

    /**
     * Mirror the Stripe subscription state onto organizations.plan.
     *
     * @param  array<string, mixed>  $subscription
     */
    private function syncPlan(array $subscription): void
    {
        $organization = $this->organizationFor($subscription['customer'] ?? null);

        if ($organization === null) {
            return;
        }

        $isActive = in_array($subscription['status'] ?? null, ['active', 'trialing'], true);

        // A real subscription supersedes the local Pro trial.
        if ($isActive && $organization->trial_ends_at !== null) {
            $organization->forceFill(['trial_ends_at' => null])->save();
        }

        $priceId = $subscription['items']['data'][0]['price']['id'] ?? null;
        $plan = $isActive ? PlanMapper::fromPrice($priceId) : null;
        $plan ??= 'free';

        if ($organization->plan !== $plan) {
            $organization->forceFill(['plan' => $plan])->save();

            AuditService::record(
                'billing.plan_changed',
                $organization,
                "Workspace plan changed to {$plan}."
            );
        }
    }

    private function organizationFor(?string $customerId): ?Organization
    {
        if ($customerId === null) {
            return null;
        }

        return Organization::withoutGlobalScopes()->where('stripe_id', $customerId)->first();
    }
}
