<?php

namespace Tests\Feature;

use App\Models\DataRecord;
use App\Models\Dataset;
use App\Models\Organization;
use App\Services\PlanService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_pro_organization_resolves_its_plan_without_a_session(): void
    {
        // Queued jobs have no session; resolving via the session bound org
        // would silently downgrade a paying workspace to Free limits.
        $organization = Organization::factory()->create([
            'plan' => 'pro',
            'stripe_id' => 'cus_queue',
        ]);

        $this->assertSame('pro', PlanService::currentFor($organization));
    }

    public function test_the_records_cap_uses_the_owning_organizations_plan_not_the_session(): void
    {
        $free = Organization::factory()->create(['plan' => 'free']);
        $pro = Organization::factory()->create(['plan' => 'pro']);

        $freeDataset = Dataset::factory()->create(['organization_id' => $free->id]);
        DataRecord::factory()->count(9999)->create([
            'organization_id' => $free->id,
            'dataset_id' => $freeDataset->id,
        ]);

        $proDataset = Dataset::factory()->create(['organization_id' => $pro->id]);
        DataRecord::factory()->count(9999)->create([
            'organization_id' => $pro->id,
            'dataset_id' => $proDataset->id,
        ]);

        // Free would tip over 10,000 with 2 more rows.
        $this->assertTrue(PlanService::wouldExceedRecords($free->id, 2));

        // Pro has a 500,000 cap and must be unaffected.
        $this->assertFalse(PlanService::wouldExceedRecords($pro->id, 2));
    }

    public function test_the_webhook_route_is_exempt_from_csrf_but_billing_routes_are_not(): void
    {
        // Laravel 13 stores exemptions on PreventRequestForgery::$neverVerify.
        $property = new \ReflectionProperty(
            PreventRequestForgery::class,
            'neverVerify'
        );
        $property->setAccessible(true);

        $paths = (array) $property->getValue();

        $this->assertContains('stripe/webhook', $paths, 'Stripe cannot send a CSRF token.');
        $this->assertNotContains('billing/checkout', $paths);
        $this->assertNotContains('billing/swap', $paths);
    }
}
