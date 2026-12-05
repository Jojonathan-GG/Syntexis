<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DashboardEmptyStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_empty_collections_for_a_fresh_workspace(): void
    {
        $organization = Organization::factory()->create([
            'name' => 'Fresh Workspace',
            'slug' => 'fresh-workspace-'.uniqid(),
        ]);

        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(
                fn (AssertableInertia $page) => $page
                    ->component('Dashboard')
                    ->where('dashboard', null)
                    ->where('proposals', [])
                    ->where('datasets', [])
            );
    }

    public function test_insights_renders_empty_collections_for_a_fresh_workspace(): void
    {
        $user = $this->freshWorkspaceUser();

        $this->actingAs($user)
            ->get(route('insights.index'))
            ->assertOk()
            ->assertInertia(
                fn (AssertableInertia $page) => $page
                    ->component('Insights/Index')
                    ->where('alerts.data', [])
                    ->where('datasets', [])
            );
    }

    public function test_admin_renders_empty_collections_for_a_fresh_workspace(): void
    {
        $user = $this->freshWorkspaceUser();

        $this->actingAs($user)
            ->get('/profile?tab=admin')
            ->assertOk()
            ->assertInertia(
                fn (AssertableInertia $page) => $page
                    ->component('Profile/Edit')
                    ->where('activeTab', 'admin')
                    ->has('admin.users', 1)
                    ->where('admin.auditLogs', [])
            );
    }

    private function freshWorkspaceUser(): User
    {
        $organization = Organization::factory()->create([
            'name' => 'Fresh Workspace',
            'slug' => 'fresh-workspace-'.uniqid(),
        ]);

        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
    }
}
