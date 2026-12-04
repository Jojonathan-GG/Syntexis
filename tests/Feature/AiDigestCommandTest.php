<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\Organization;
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
}
