<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\Dashboard;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiCurationUsageTest extends TestCase
{
    use RefreshDatabase;

    private function enableManaged(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token-secret',
            'ai.managed.daily_request_cap' => 25,
        ]);
    }

    private function adminUser(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
    }

    private function workspaceWithDashboard(): Organization
    {
        $organization = Organization::factory()->create();
        Dashboard::factory()->create([
            'organization_id' => $organization->id,
            'status' => 'confirmed',
            'scope' => 'central',
        ]);

        return $organization;
    }

    public function test_curate_records_a_managed_usage_row(): void
    {
        $this->enableManaged();
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => '{"proposals":[]}']]]], 200)]);
        $organization = $this->workspaceWithDashboard();

        $this->actingAs($this->adminUser($organization))
            ->post(route('dashboard.curate'))
            ->assertRedirect();

        $this->assertDatabaseHas('ai_usage_logs', [
            'organization_id' => $organization->id,
            'kind' => 'curate',
            'source' => 'managed',
        ]);
    }

    public function test_curate_at_cap_flashes_the_quota_message(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 0]);
        $organization = $this->workspaceWithDashboard();

        $this->actingAs($this->adminUser($organization))
            ->post(route('dashboard.curate'))
            ->assertRedirect()
            ->assertSessionHas('error', 'Managed AI quota reached for today — add your own provider in Settings to keep going.');

        Http::assertNothingSent();
    }

    public function test_curate_for_opted_out_org_sends_nothing(): void
    {
        $this->enableManaged();
        $organization = $this->workspaceWithDashboard();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'managed_disabled' => true]);

        $this->actingAs($this->adminUser($organization))
            ->post(route('dashboard.curate'))
            ->assertRedirect()
            ->assertSessionHas('error', 'Managed AI is disabled for this workspace. Configure your own provider in Settings.');

        Http::assertNothingSent();
    }
}
