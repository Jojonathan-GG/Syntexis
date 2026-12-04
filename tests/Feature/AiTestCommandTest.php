<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiTestCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_test_command_reports_success(): void
    {
        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => 'pong']]]], 200),
        ]);

        $organization = Organization::factory()->create();

        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);

        $this->artisan('ai:test', ['--organization' => $organization->id])
            ->expectsOutputToContain('connected successfully')
            ->assertSuccessful();
    }

    public function test_ai_test_command_reports_failure(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'bad key']], 401),
        ]);

        $organization = Organization::factory()->create();

        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);

        $this->artisan('ai:test', ['--organization' => $organization->id])
            ->expectsOutputToContain('bad key')
            ->assertFailed();
    }
}
