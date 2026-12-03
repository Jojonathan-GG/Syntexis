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

    public function test_an_admin_can_view_the_billing_page(): void
    {
        $this->userWithRole('admin');

        $this->get('/billing')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('Billing/Index')
        );
    }

    public function test_a_viewer_cannot_view_the_admin_page(): void
    {
        $this->userWithRole('viewer');

        $this->get('/admin')->assertForbidden();
    }

    public function test_only_admins_see_the_billing_navigation_item(): void
    {
        $this->userWithRole('viewer');
        $this->get('/')->assertInertia(
            fn (AssertableInertia $page) => $page->where(
                'navigation',
                fn ($navigation) => collect($navigation)->pluck('route')->doesntContain('billing.index')
            )
        );

        $this->userWithRole('admin');
        $this->get('/')->assertInertia(
            fn (AssertableInertia $page) => $page->where(
                'navigation',
                fn ($navigation) => collect($navigation)->pluck('route')->contains('billing.index')
            )
        );
    }
}
