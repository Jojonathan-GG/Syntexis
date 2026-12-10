<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ManagedAiTest extends TestCase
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

    private function user(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'email_verified_at' => now(),
        ]);
    }

    public function test_chat_works_with_managed_ai_and_no_byok(): void
    {
        $this->enableManaged();
        Http::fake(['*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hi\"}}]}\n\n", 200)]);
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Hi', $response->streamedContent());
        $this->assertSame(1, AiUsageLog::withoutGlobalScopes()->where('organization_id', $organization->id)->where('source', 'managed')->count());
    }

    public function test_chat_at_cap_returns_429_with_quota_message(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 0]);
        $organization = Organization::factory()->create();

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->assertStatus(429)
            ->assertSee('Managed AI quota reached for today');
    }

    public function test_analyze_at_cap_returns_429_json(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 0]);
        $organization = Organization::factory()->create();

        $this->actingAs($this->user($organization))
            ->post(route('ai.analyze'))
            ->assertStatus(429)
            ->assertJson(['error' => 'Managed AI quota reached for today — add your own provider in Settings to keep going.']);
    }

    public function test_opted_out_org_never_sends_data_to_cloudflare(): void
    {
        $this->enableManaged();
        $organization = Organization::factory()->create();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'managed_disabled' => true]);

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_index_payload_exposes_quota_and_never_the_token(): void
    {
        $this->enableManaged();
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->user($organization))->get(route('ai.index'));

        $response->assertInertia(fn ($page) => $page
            ->where('managed.available', true)
            ->where('managed.disabled', false)
            ->where('managed.remaining_today', 25)
            ->where('managed.cap', 25));
        $this->assertStringNotContainsString('cf-token-secret', $response->getContent());
        $this->assertStringNotContainsString('acct123', $response->getContent());
    }

    public function test_byok_org_reports_configured_when_managed_is_unavailable(): void
    {
        config(['ai.managed.enabled' => false]);
        $organization = Organization::factory()->create();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'api_key' => 'sk-secret', 'is_enabled' => true]);

        $response = $this->actingAs($this->user($organization))->get(route('ai.index'));

        $response->assertInertia(fn ($page) => $page->where('configured', true));
    }

    public function test_managed_org_reports_dashboard_ai_configured(): void
    {
        $this->enableManaged();
        $organization = Organization::factory()->create();

        $response = $this->actingAs($this->user($organization))
            ->get(route('dashboard'));

        $response->assertInertia(fn ($page) => $page->where('aiConfigured', true));
    }

    public function test_byok_usage_rows_are_tagged_byok(): void
    {
        Http::fake(['*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Yo\"}}]}\n\n", 200)]);
        $organization = Organization::factory()->create();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'api_key' => 'sk-secret', 'is_enabled' => true]);

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->streamedContent();

        $this->assertSame('byok', AiUsageLog::withoutGlobalScopes()->where('organization_id', $organization->id)->latest('id')->first()->source);
    }
}
