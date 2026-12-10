<?php

namespace Tests\Unit;

use App\Models\Organization;
use App\Services\TrialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrialServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_sets_the_configured_trial_window(): void
    {
        $this->freezeTime();
        $organization = Organization::factory()->create(['trial_ends_at' => null]);

        TrialService::start($organization);

        // The DB column keeps whole seconds, so compare to the second.
        $this->assertSame(now()->addDays(30)->timestamp, $organization->fresh()->trial_ends_at->timestamp);
    }

    public function test_active_is_true_only_inside_the_window(): void
    {
        $this->assertTrue(TrialService::active(Organization::factory()->create(['trial_ends_at' => now()->addMinute()])));
        $this->assertFalse(TrialService::active(Organization::factory()->create(['trial_ends_at' => now()->subMinute()])));
        $this->assertFalse(TrialService::active(Organization::factory()->create(['trial_ends_at' => null])));
        $this->assertFalse(TrialService::active(null));
    }

    public function test_state_counts_remaining_days_and_never_goes_negative(): void
    {
        $active = TrialService::state(Organization::factory()->create(['trial_ends_at' => now()->addDays(10)]));
        $lastDay = TrialService::state(Organization::factory()->create(['trial_ends_at' => now()->addHours(5)]));
        $expired = TrialService::state(Organization::factory()->create(['trial_ends_at' => now()->subDays(3)]));

        $this->assertSame(['active' => true, 'expired' => false, 'daysLeft' => 10], [
            'active' => $active['active'], 'expired' => $active['expired'], 'daysLeft' => $active['daysLeft'],
        ]);
        $this->assertSame(1, $lastDay['daysLeft']);
        $this->assertSame(['active' => false, 'expired' => true, 'daysLeft' => 0], [
            'active' => $expired['active'], 'expired' => $expired['expired'], 'daysLeft' => $expired['daysLeft'],
        ]);
        $this->assertNotNull($active['endsAt']);
    }

    public function test_state_is_null_once_subscribed(): void
    {
        config(['plans.plans.pro.price' => 'price_pro_test']);
        $organization = Organization::factory()->create(['trial_ends_at' => now()->addDays(10)]);
        $organization->subscriptions()->create([
            'type' => 'default',
            'stripe_id' => 'sub_state_test',
            'stripe_status' => 'active',
            'stripe_price' => 'price_pro_test',
            'quantity' => 1,
        ]);

        $this->assertNull(TrialService::state($organization));
    }

    public function test_declining_clears_the_trial(): void
    {
        $organization = Organization::factory()->create(['trial_ends_at' => now()->addDays(10)]);

        TrialService::decline($organization);

        $this->assertNull($organization->fresh()->trial_ends_at);
        $this->assertNull(TrialService::state($organization->fresh()));
    }
}
