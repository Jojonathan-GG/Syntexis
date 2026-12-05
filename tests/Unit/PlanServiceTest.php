<?php

namespace Tests\Unit;

use App\Exceptions\PlanLimitReachedException;
use App\Models\Connection;
use App\Models\Organization;
use App\Models\Pipeline;
use App\Models\User;
use App\Services\PlanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanServiceTest extends TestCase
{
    use RefreshDatabase;

    private function actingInOrganization(Organization $organization): User
    {
        $user = User::factory()->create(['organization_id' => $organization->id]);
        $this->actingAs($user);
        session(['current_organization_id' => $organization->id]);

        return $user;
    }

    public function test_legacy_plan_value_resolves_to_free_with_free_limits(): void
    {
        $organization = Organization::factory()->create(['plan' => 'starter']);
        $this->actingInOrganization($organization);

        $this->assertSame('free', PlanService::current());
        $this->assertSame(['connections' => 2, 'pipelines' => 1, 'records' => 10000, 'runs_per_month' => 20], PlanService::limits('free'));
    }

    public function test_unknown_plan_key_resolves_to_free_without_throwing(): void
    {
        $organization = Organization::factory()->create(['plan' => 'nonsense']);
        $this->actingInOrganization($organization);

        $this->assertSame('free', PlanService::current());
    }

    public function test_internal_plan_has_unlimited_limits_and_never_blocks(): void
    {
        $organization = Organization::factory()->create(['plan' => 'internal']);
        $this->actingInOrganization($organization);

        $this->assertSame(['connections' => null, 'pipelines' => null, 'records' => null, 'runs_per_month' => null], PlanService::limits('internal'));

        Connection::factory()->count(5)->create(['organization_id' => $organization->id]);

        PlanService::assertCanAdd('connections');
        $this->assertTrue(true);
    }

    public function test_free_plan_blocks_a_third_connection(): void
    {
        $organization = Organization::factory()->create(['plan' => 'free']);
        $this->actingInOrganization($organization);

        Connection::factory()->count(2)->create(['organization_id' => $organization->id]);

        $this->expectException(PlanLimitReachedException::class);
        PlanService::assertCanAdd('connections');
    }

    public function test_free_plan_blocks_a_second_pipeline(): void
    {
        $organization = Organization::factory()->create(['plan' => 'free']);
        $this->actingInOrganization($organization);

        Pipeline::factory()->create(['organization_id' => $organization->id]);

        $this->expectException(PlanLimitReachedException::class);
        PlanService::assertCanAdd('pipelines');
    }

    public function test_billing_is_not_configured_without_stripe_keys(): void
    {
        config([
            'cashier.key' => null,
            'cashier.secret' => null,
        ]);

        $this->assertFalse(PlanService::billingConfigured());
    }

    public function test_billing_is_configured_once_keys_and_prices_are_present(): void
    {
        config([
            'cashier.key' => 'pk_test',
            'cashier.secret' => 'sk_test',
            'plans.plans.pro.price' => 'price_pro_test',
            'plans.plans.pro_plus.price' => 'price_pro_plus_test',
            'plans.plans.apex.price' => 'price_apex_test',
        ]);

        $this->assertTrue(PlanService::billingConfigured());
        $this->assertSame('pro', PlanService::planForPrice('price_pro_test'));
        $this->assertSame('pro_plus', PlanService::planForPrice('price_pro_plus_test'));
        $this->assertSame('apex', PlanService::planForPrice('price_apex_test'));
        $this->assertNull(PlanService::planForPrice('price_unknown'));
    }
}
