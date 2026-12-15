<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SyntexisMvpTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_registration_creates_a_workspace_for_the_user(): void
    {
        $this->post('/register', [
            'name' => 'Dana Okafor',
            'email' => 'dana@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'dana@example.test')->firstOrFail();

        $this->assertNotNull($user->organization_id);
        $this->assertSame("Dana Okafor's Workspace", $user->organization->name);
        $this->assertDatabaseMissing('organizations', ['slug' => 'demo-workspace']);
    }

    public function test_dashboard_exposes_workspace_metrics(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization);
        Connection::factory()->count(3)->create(['organization_id' => $organization->id]);

        $this->actingAs($user)->get('/dashboard')->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('Dashboard')
                ->where('stats.connections', 3)
                ->has('metrics')
                ->has('runVolume')
        );
    }

    public function test_user_cannot_view_another_organizations_connection(): void
    {
        $organization = $this->organization();
        $otherOrganization = Organization::factory()->create();
        $connection = Connection::factory()->create(['organization_id' => $otherOrganization->id]);

        $this->actingAs($this->user($organization))
            ->get(route('connections.show', $connection->id))
            ->assertNotFound();
    }

    public function test_connection_creation_rejects_unknown_connector_types(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->user($organization))
            ->post(route('connections.store'), [
                'name' => 'Mystery Source',
                'type' => 'telepathy',
                'status' => 'active',
                'config' => [],
            ])
            ->assertSessionHasErrors('type');
    }

    public function test_navigation_includes_ai_copilot(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->user($organization))->get('/dashboard')->assertInertia(
            fn (AssertableInertia $page) => $page->where(
                'navigation',
                fn ($navigation) => collect($navigation)->contains('route', 'ai.index')
            )
        );
    }

    private function organization(): Organization
    {
        return Organization::factory()->create([
            'name' => 'Test Workspace',
            'slug' => 'test-workspace-'.uniqid(),
        ]);
    }

    private function user(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
        ]);
    }
}
