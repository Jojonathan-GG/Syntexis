<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrialTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_shared_trial_prop_reports_an_active_trial(): void
    {
        $organization = Organization::factory()->create(['trial_ends_at' => now()->addDays(5)]);
        $user = User::factory()->create(['organization_id' => $organization->id]);

        $this->actingAs($user)->get('/dashboard')->assertInertia(
            fn (Assert $page) => $page->where('trial.active', true)->where('trial.daysLeft', 5)
        );
    }

    public function test_guests_get_no_trial_prop(): void
    {
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('trial', null));
    }

    public function test_an_admin_can_end_the_trial_early(): void
    {
        $organization = Organization::factory()->create(['trial_ends_at' => now()->addDays(5)]);
        $admin = User::factory()->create(['organization_id' => $organization->id, 'role' => 'admin']);

        $this->actingAs($admin)->post('/billing/trial/decline')->assertRedirect();

        $this->assertNull($organization->fresh()->trial_ends_at);
    }

    public function test_the_billing_tab_reports_the_trial(): void
    {
        $organization = Organization::factory()->create(['trial_ends_at' => now()->addDays(12)]);
        $admin = User::factory()->create(['organization_id' => $organization->id, 'role' => 'admin']);

        $this->actingAs($admin)
            ->get('/profile?tab=billing')
            ->assertInertia(fn (Assert $page) => $page
                ->where('billing.trial.active', true)
                ->where('billing.trial.daysLeft', 12)
                ->where('billing.planLabel', 'Pro (trial)')
            );
    }

    public function test_a_viewer_cannot_end_the_trial(): void
    {
        $organization = Organization::factory()->create(['trial_ends_at' => now()->addDays(5)]);
        $viewer = User::factory()->create(['organization_id' => $organization->id, 'role' => 'viewer']);

        $this->actingAs($viewer)->post('/billing/trial/decline')->assertForbidden();

        $this->assertNotNull($organization->fresh()->trial_ends_at);
    }
}
