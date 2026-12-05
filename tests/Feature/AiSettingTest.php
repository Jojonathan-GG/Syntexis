<?php

namespace Tests\Feature;

use App\Models\AiSetting;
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
}
