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

    public function test_test_connection_refuses_unsafe_provider_url(): void
    {
        Http::fake();

        $service = new AiService(AiSetting::factory()->create([
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'http://127.0.0.1/v1',
            'model' => 'm',
        ]));

        try {
            $service->testConnection();
            $this->fail('Expected an AiException for an unsafe provider URL.');
        } catch (AiException $exception) {
            $this->assertStringContainsString('public HTTPS', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_provider_auth_errors_are_friendly(): void
    {
        $this->assertProviderError(401, 'API key');
    }

    public function test_provider_rate_limits_are_friendly(): void
    {
        $this->assertProviderError(429, 'rate limiting');
    }

    public function test_provider_outages_are_friendly(): void
    {
        $this->assertProviderError(503, 'temporarily unavailable');
    }

    private function assertProviderError(int $status, string $needle): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => '']], $status),
        ]);

        $service = new AiService(AiSetting::factory()->create([
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]));

        try {
            $service->testConnection();
            $this->fail("Expected an AiException for status {$status}.");
        } catch (AiException $exception) {
            $this->assertStringContainsStringIgnoringCase($needle, $exception->getMessage());
        }
    }

    public function test_endpoint_appends_chat_completions(): void
    {
        $service = new AiService(AiSetting::factory()->create([
            'base_url' => 'https://api.test/v1/',
        ]));

        $this->assertSame('https://api.test/v1/chat/completions', $service->endpoint());
    }

    public function test_run_for_json_sends_a_single_call_without_tools(): void
    {
        Http::fake([
            'https://api.test/v1/chat/completions' => Http::response([
                'choices' => [['message' => ['content' => '{"proposals":[]}']]],
            ], 200),
        ]);

        $service = new AiService(AiSetting::factory()->create([
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]));

        $content = $service->runForJson([
            ['role' => 'system', 'content' => 's'],
            ['role' => 'user', 'content' => 'u'],
        ]);

        $this->assertSame('{"proposals":[]}', $content);
    }

    public function test_run_for_json_throws_friendly_exception_on_error(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'bad key']], 401)]);

        $service = new AiService(AiSetting::factory()->create([
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]));

        $this->expectException(AiException::class);

        $service->runForJson([['role' => 'user', 'content' => 'u']]);
    }
}
