<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BillingAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $organization = Organization::factory()->create(['plan' => 'free']);
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => $role,
        ]);

        $this->actingAs($user);
        session(['current_organization_id' => $organization->id]);

        return $user;
    }

    public function test_a_viewer_cannot_view_the_billing_page(): void
    {
        $this->userWithRole('viewer');

        $this->get('/billing')->assertForbidden();
    }

    public function test_a_viewer_cannot_start_a_checkout(): void
    {
        $this->userWithRole('viewer');

        $this->post('/billing/checkout', ['plan' => 'pro'])->assertForbidden();
    }

    public function test_billing_redirects_admins_into_the_settings_billing_tab(): void
    {
        $this->userWithRole('admin');

        $this->get('/billing')->assertRedirect('/profile?tab=billing');

        $this->get('/profile?tab=billing')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('Profile/Edit')
                ->where('activeTab', 'billing')
                ->has('billing.plan')
        );
    }

    public function test_a_viewer_cannot_view_the_admin_page(): void
    {
        $this->userWithRole('viewer');

        $this->get('/admin')->assertForbidden();
    }

    public function test_only_admins_receive_billing_and_admin_props(): void
    {
        $this->userWithRole('viewer');
        $this->get('/profile')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('billing', [])
                ->where('admin', [])
        );

        $this->userWithRole('admin');
        $this->get('/profile')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->has('billing.plan')
                ->has('admin.users')
        );
    }
}
