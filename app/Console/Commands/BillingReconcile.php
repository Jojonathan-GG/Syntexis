<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\AuditService;
use App\Services\PlanService;
use App\Support\PlanMapper;
use Illuminate\Console\Command;
use Throwable;

class BillingReconcile extends Command
{
    protected $signature = 'billing:reconcile';

    protected $description = 'Repair organizations.plan when it drifts from the Stripe subscription state.';

    public function handle(): int
    {
        if (! PlanService::billingConfigured()) {
            $this->warn('Billing is not configured; nothing to reconcile.');

            return self::SUCCESS;
        }

        $repaired = 0;

        Organization::withoutGlobalScopes()
            ->whereNotNull('stripe_id')
            ->each(function (Organization $organization) use (&$repaired): void {
                try {
                    $expected = $this->expectedPlan($organization);
                } catch (Throwable $exception) {
                    $this->warn("Could not read Stripe state for organization #{$organization->id}: {$exception->getMessage()}");

                    return;
                }

                if ($organization->plan !== $expected) {
                    $previous = $organization->plan;
                    $organization->forceFill(['plan' => $expected])->save();

                    AuditService::record(
                        'billing.plan_reconciled',
                        $organization,
                        "Reconciled plan from {$previous} to {$expected}."
                    );

                    $repaired++;
                }
            });

        $this->info("Reconciled {$repaired} organization(s).");

        return self::SUCCESS;
    }

    private function expectedPlan(Organization $organization): string
    {
        $subscription = $organization->subscription();

        if ($subscription === null || ! $subscription->valid()) {
            return 'free';
        }

        return PlanMapper::fromPrice($subscription->stripe_price) ?? 'free';
    }
}
