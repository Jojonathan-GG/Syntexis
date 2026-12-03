<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Services\Ai\AiException;
use App\Services\Ai\AiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_is_configured_requires_enabled_key_base_url_and_model(): void
    {
        $disabled = AiSetting::factory()->create(['is_enabled' => false, 'api_key' => 'k']);
        $enabled = AiSetting::factory()->create([
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);

        $this->assertFalse((new AiService($disabled))->isConfigured());
        $this->assertTrue((new AiService($enabled))->isConfigured());
    }

    public function test_test_connection_throws_friendly_exception_on_error(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'bad key']], 401)]);

        $service = new AiService(AiSetting::factory()->create([
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]));

        $this->expectException(AiException::class);

        $service->testConnection();
    }

    public function test_endpoint_appends_chat_completions(): void
    {
        $service = new AiService(AiSetting::factory()->create([
            'base_url' => 'https://api.test/v1/',
        ]));

        $this->assertSame('https://api.test/v1/chat/completions', $service->endpoint());
    }
}
