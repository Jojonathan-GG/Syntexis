<?php

namespace Tests\Feature;

use App\Models\AiDigest;
use App\Models\AiSetting;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiDigestCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_generates_a_digest_for_each_configured_organization(): void
    {
        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => 'All good']]]], 200),
        ]);

        $organization = Organization::factory()->create(['slug' => 'digest-'.uniqid()]);

        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);

        $this->artisan('ai:digest')->assertSuccessful();

        $this->assertDatabaseHas('ai_digests', [
            'organization_id' => $organization->id,
            'summary' => 'All good',
        ]);
    }

    public function test_command_skips_organizations_without_ai_settings(): void
    {
        Http::fake();

        Organization::factory()->create(['slug' => 'empty-'.uniqid()]);

        $this->artisan('ai:digest')->assertSuccessful();

        $this->assertDatabaseCount('ai_digests', 0);
        Http::assertNothingSent();
    }

    public function test_command_records_digest_usage(): void
    {
        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => 'All good']]]], 200),
        ]);

        $organization = Organization::factory()->create(['slug' => 'digest-usage-'.uniqid()]);

        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);

        $this->artisan('ai:digest')->assertSuccessful();

        $this->assertDatabaseHas('ai_usage_logs', [
            'organization_id' => $organization->id,
            'kind' => 'digest',
            'status' => 'ok',
            'model' => 'm',
        ]);
    }

    public function test_digest_endpoint_returns_the_latest_digest(): void
    {
        $organization = Organization::factory()->create(['slug' => 'digest-api-'.uniqid()]);

        AiDigest::create([
            'organization_id' => $organization->id,
            'summary' => 'Latest digest',
            'generated_at' => now(),
        ]);

        $this->actingAs($this->user($organization))
            ->getJson(route('ai.digest'))
            ->assertOk()
            ->assertJsonPath('summary', 'Latest digest')
            ->assertJsonStructure(['summary', 'generated_at']);
    }

    public function test_digest_endpoint_returns_null_when_missing(): void
    {
        $organization = Organization::factory()->create(['slug' => 'digest-empty-'.uniqid()]);

        $this->actingAs($this->user($organization))
            ->getJson(route('ai.digest'))
            ->assertOk()
            ->assertJsonPath('summary', null);
    }

    private function user(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
    }

    public function test_digest_generated_for_org_without_byok_when_managed_available(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token-secret',
        ]);

        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Managed digest']]]], 200)]);

        $organization = Organization::factory()->create(['slug' => 'managed-digest-'.uniqid()]);

        $this->artisan('ai:digest', ['--organization' => $organization->id])
            ->assertSuccessful();

        $this->assertDatabaseHas('ai_usage_logs', [
            'organization_id' => $organization->id,
            'kind' => 'digest',
            'source' => 'managed',
        ]);
    }

    public function test_digest_skips_opted_out_org_without_byok(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token-secret',
        ]);

        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'x']]]], 200)]);

        $organization = Organization::factory()->create(['slug' => 'optout-digest-'.uniqid()]);
        AiSetting::factory()->create(['organization_id' => $organization->id, 'managed_disabled' => true]);

        $this->artisan('ai:digest', ['--organization' => $organization->id])
            ->assertSuccessful();

        Http::assertNothingSent();
    }
}
