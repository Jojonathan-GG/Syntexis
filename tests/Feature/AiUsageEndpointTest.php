<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiUsageEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_usage_endpoint_returns_totals_for_the_current_organization(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization, 'admin');

        AiUsageLog::create([
            'organization_id' => $organization->id,
            'kind' => 'chat',
            'status' => 'ok',
            'duration_ms' => 10,
        ]);

        AiUsageLog::create([
            'organization_id' => $organization->id,
            'kind' => 'analyze',
            'status' => 'error',
            'duration_ms' => 10,
        ]);

        $this->actingAs($user)
            ->getJson(route('ai.usage'))
            ->assertOk()
            ->assertJsonPath('requests', 2)
            ->assertJsonPath('errors', 1)
            ->assertJsonPath('success_rate', 50);
    }

    public function test_usage_endpoint_is_admin_only(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->user($organization, 'member'))
            ->getJson(route('ai.usage'))
            ->assertForbidden();
    }

    private function organization(): Organization
    {
        return Organization::factory()->create([
            'name' => 'Test Workspace',
            'slug' => 'test-workspace-'.uniqid(),
        ]);
    }

    private function user(Organization $organization, string $role): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => $role,
            'email_verified_at' => now(),
        ]);
    }
}
