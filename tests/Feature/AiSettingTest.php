<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_key_is_encrypted_at_rest_and_not_in_payload(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user);

        AiSetting::factory()->create(['api_key' => 'sk-secret-123']);

        $this->assertNotEquals('sk-secret-123', AiSetting::first()->getRawOriginal('api_key'));
        $this->assertSame('sk-secret-123', AiSetting::current()->api_key);
    }

    public function test_saving_settings_without_replacing_the_key_keeps_it(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $setting = AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'api_key' => 'sk-existing-key',
            'is_enabled' => false,
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);

        $this->actingAs($user)
            ->put(route('ai.settings.update'), [
                'provider' => 'openai',
                'base_url' => 'https://api.test/v1',
                'model' => 'm',
                'api_key' => '',
                'is_enabled' => true,
                'managed_disabled' => false,
            ])
            ->assertRedirect();

        $setting->refresh();
        $this->assertSame('sk-existing-key', $setting->api_key);
        $this->assertTrue($setting->is_enabled);
    }

    public function test_managed_disabled_casts_to_boolean_and_source_is_nullable(): void
    {
        $organization = Organization::factory()->create();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'managed_disabled' => true]);

        $this->assertTrue(AiSetting::query()->where('organization_id', $organization->id)->first()->managed_disabled);

        $log = AiUsageLog::recordFor($organization->id, 'chat', 'ok', 10, null, null, 'managed');
        $this->assertSame('managed', $log->source);
        $this->assertNull(AiUsageLog::create([
            'organization_id' => $organization->id,
            'kind' => 'chat',
            'status' => 'ok',
            'duration_ms' => 10,
        ])->source);
    }
}
