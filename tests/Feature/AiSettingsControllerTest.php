<?php

namespace Tests\Feature;

use App\Models\AiDigest;
use App\Models\AiSetting;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AiSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_cannot_save_ai_settings(): void
    {
        $organization = $this->organization();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'member',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->put(route('ai.settings.update'), ['is_enabled' => true])
            ->assertForbidden();
    }

    public function test_non_admin_cannot_test_connection(): void
    {
        $organization = $this->organization();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'member',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)->post(route('ai.test'))->assertForbidden();
    }

    public function test_admin_save_encrypts_key_and_key_absent_from_inertia_payload(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->user($organization))
            ->put(route('ai.settings.update'), [
                'provider' => 'openai',
                'base_url' => 'https://api.test/v1',
                'model' => 'm',
                'api_key' => 'sk-abc',
                'is_enabled' => true,
            ])
            ->assertRedirect();

        $this->assertSame('sk-abc', AiSetting::current()->api_key);
        $this->get(route('ai.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('aiSettings')
                ->missing('api_key'));
    }

    public function test_admin_save_without_key_keeps_existing_key(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization);

        $this->actingAs($user)->put(route('ai.settings.update'), [
            'provider' => 'openai',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
            'api_key' => 'sk-abc',
            'is_enabled' => true,
        ]);

        $this->actingAs($user)->put(route('ai.settings.update'), [
            'provider' => 'openai',
            'base_url' => 'https://api.test/v1',
            'model' => 'm2',
            'api_key' => '',
            'is_enabled' => true,
        ])->assertRedirect();

        $this->assertSame('sk-abc', AiSetting::current()->api_key);
        $this->assertSame('m2', AiSetting::current()->model);
    }

    public function test_connection_failure_flashes_friendly_error(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'bad key']], 401)]);

        $organization = $this->organization();
        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);

        $this->actingAs($this->user($organization))
            ->post(route('ai.test'))
            ->assertRedirect()
            ->assertSessionHas('error', 'bad key');
    }

    public function test_admin_page_exposes_ai_settings_without_api_key(): void
    {
        $organization = $this->organization();
        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'provider' => 'openai',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
            'api_key' => 'sk-secret',
            'is_enabled' => true,
        ]);

        $this->actingAs($this->user($organization))
            ->get(route('admin.index'))
            ->assertRedirect(route('profile.edit', ['tab' => 'admin']));

        $this->actingAs($this->user($organization))
            ->get(route('profile.edit', ['tab' => 'admin']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('aiSettings')
                ->where('aiSettings.provider', 'openai')
                ->where('aiSettings.has_api_key', true)
                ->missing('aiSettings.api_key'));
    }

    public function test_admin_cannot_save_plain_http_provider_url(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->user($organization))
            ->put(route('ai.settings.update'), [
                'provider' => 'openai',
                'base_url' => 'http://api.test/v1',
                'model' => 'm',
                'api_key' => 'sk-abc',
                'is_enabled' => true,
            ])
            ->assertSessionHasErrors('base_url');
    }

    public function test_admin_cannot_save_private_network_provider_url(): void
    {
        $organization = $this->organization();

        foreach (['https://127.0.0.1/v1', 'https://localhost/v1', 'https://192.168.1.10/v1'] as $url) {
            $this->actingAs($this->user($organization))
                ->put(route('ai.settings.update'), [
                    'provider' => 'openai',
                    'base_url' => $url,
                    'model' => 'm',
                    'api_key' => 'sk-abc',
                    'is_enabled' => true,
                ])
                ->assertSessionHasErrors('base_url');
        }
    }

    public function test_ai_page_exposes_the_latest_digest(): void
    {
        $organization = $this->organization();

        AiDigest::create([
            'organization_id' => $organization->id,
            'summary' => 'Weekly summary',
            'generated_at' => now(),
        ]);

        $this->actingAs($this->user($organization))
            ->get(route('ai.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('digest.summary', 'Weekly summary')
                ->has('digest.generated_at'));
    }

    public function test_saving_ai_settings_writes_an_audit_log(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization);

        $this->actingAs($user)->put(route('ai.settings.update'), [
            'provider' => 'openai',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
            'api_key' => 'sk-abc',
            'is_enabled' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'action' => 'ai.settings.updated',
        ]);
    }

    public function test_successful_connection_test_writes_an_audit_log(): void
    {
        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => 'pong']]]], 200),
        ]);

        $organization = $this->organization();
        $user = $this->user($organization);

        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
        ]);

        $this->actingAs($user)->post(route('ai.test'))->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'action' => 'ai.connection.tested',
        ]);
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

    public function test_managed_disabled_persists_and_appears_in_props(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->user($organization))
            ->put(route('ai.settings.update'), ['managed_disabled' => true])
            ->assertRedirect();

        $this->assertDatabaseHas('ai_settings', ['managed_disabled' => true]);

        $this->get(route('profile.edit', ['tab' => 'admin']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('aiSettings.managed_disabled', true));
    }

    public function test_managed_available_prop_reflects_config(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token-secret',
        ]);

        $organization = $this->organization();

        $this->actingAs($this->user($organization))
            ->get(route('profile.edit', ['tab' => 'admin']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('aiSettings.managed_available', true)
                ->where('aiSettings.managed_disabled', false));
    }
}
