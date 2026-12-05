<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_plans_match_the_published_pricing(): void
    {
        $plans = config('plans.plans');

        $this->assertSame(19, $plans['pro']['monthly']);
        $this->assertSame(29, $plans['pro_plus']['monthly']);
        $this->assertSame(50, $plans['apex']['monthly']);
        $this->assertSame(0, $plans['free']['monthly']);
        $this->assertSame(['Pro', 'Pro Plus', 'Apex'], [
            $plans['pro']['label'],
            $plans['pro_plus']['label'],
            $plans['apex']['label'],
        ]);
    }

    public function test_scale_plan_is_gone(): void
    {
        $this->assertArrayNotHasKey('scale', config('plans.plans'));
        $this->assertArrayHasKey('apex', config('plans.plans'));
        $this->assertArrayHasKey('internal', config('plans.plans'));
    }

    public function test_paid_limits_escalate_from_pro_through_apex(): void
    {
        foreach (['connections', 'pipelines', 'records', 'runs_per_month'] as $resource) {
            $this->assertLessThan(
                config("plans.plans.pro_plus.limits.{$resource}"),
                config("plans.plans.pro.limits.{$resource}"),
                "Pro limits must be tighter than Pro Plus on {$resource}."
            );
            $this->assertLessThan(
                config("plans.plans.apex.limits.{$resource}"),
                config("plans.plans.pro_plus.limits.{$resource}"),
                "Pro Plus limits must be tighter than Apex on {$resource}."
            );
        }
    }

    public function test_checkout_accepts_the_new_plan_keys(): void
    {
        // Without Stripe credentials checkout short-circuits after validation,
        // so a missing 'plan' validation error proves the key was accepted.
        config(['cashier.key' => null, 'cashier.secret' => null]);

        $this->actingAsAdmin();

        foreach (['pro', 'pro_plus', 'apex'] as $plan) {
            $this->post('/billing/checkout', ['plan' => $plan])
                ->assertRedirect()
                ->assertSessionHasNoErrors()
                ->assertSessionHas('error');
        }
    }

    public function test_checkout_rejects_the_removed_scale_plan(): void
    {
        config(['cashier.key' => null, 'cashier.secret' => null]);

        $this->actingAsAdmin();

        $this->post('/billing/checkout', ['plan' => 'scale'])
            ->assertSessionHasErrors('plan');
    }

    private function actingAsAdmin(): User
    {
        $organization = Organization::factory()->create(['plan' => 'free']);
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
        ]);

        $this->actingAs($user);
        session(['current_organization_id' => $organization->id]);

        return $user;
    }
}
