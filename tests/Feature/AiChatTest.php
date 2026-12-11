<?php

namespace Tests\Feature;

use App\Models\AiChatMessage;
use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\Metric;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AiChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_returns_422_when_not_configured(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->assertStatus(422);
    }

    public function test_index_loads_only_the_current_users_chat_history(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization);
        $other = $this->user($organization);
        AiChatMessage::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'content' => 'mine',
        ]);
        AiChatMessage::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $other->id,
            'content' => 'theirs',
        ]);

        $response = $this->actingAs($user)->get(route('ai.index'));

        $response->assertInertia(fn ($page) => $page
            ->where('chat_messages', fn ($messages): bool => count($messages) === 1 && $messages[0]['content'] === 'mine'));
    }

    public function test_chat_history_is_scoped_to_the_authenticated_users_organization(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization);
        $otherOrganization = Organization::factory()->create();

        AiChatMessage::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'content' => 'mine',
        ]);
        AiChatMessage::factory()->create([
            'organization_id' => $otherOrganization->id,
            'user_id' => $user->id,
            'content' => 'other-org',
        ]);

        session(['current_organization_id' => $otherOrganization->id]);

        $response = $this->actingAs($user)->get(route('ai.index'));

        $response->assertInertia(fn ($page) => $page
            ->where('chat_messages', fn ($messages): bool => count($messages) === 1 && $messages[0]['content'] === 'mine'));
    }

    public function test_chat_does_not_persist_a_trailing_system_message_as_the_user_turn(): void
    {
        Http::fake([
            '*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n", 200),
        ]);

        $organization = $this->organization();
        $user = $this->user($organization);
        $this->configure($organization);

        $this->actingAs($user)->post(route('ai.chat'), [
            'messages' => [
                ['role' => 'system', 'content' => 'extra'],
                ['role' => 'user', 'content' => 'real question'],
                ['role' => 'assistant', 'content' => 'trailing'],
            ],
        ])->streamedContent();

        $this->assertDatabaseHas('ai_chat_messages', ['user_id' => $user->id, 'role' => 'user', 'content' => 'real question']);
        $this->assertDatabaseMissing('ai_chat_messages', ['user_id' => $user->id, 'role' => 'user', 'content' => 'trailing']);
    }

    public function test_clear_chat_only_deletes_current_users_history(): void
    {
        $organization = $this->organization();
        $user = $this->user($organization);
        $other = $this->user($organization);
        AiChatMessage::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);
        AiChatMessage::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $other->id,
        ]);

        $this->actingAs($user)->post(route('ai.chat.clear'))->assertRedirect();

        $this->assertSame(0, AiChatMessage::withoutGlobalScopes()->where('user_id', $user->id)->count());
        $this->assertSame(1, AiChatMessage::withoutGlobalScopes()->where('user_id', $other->id)->count());
    }

    public function test_chat_streams_tokens_from_provider(): void
    {
        Http::fake([
            '*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n", 200),
        ]);

        $organization = $this->organization();
        $this->configure($organization);

        $response = $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Hello', $response->streamedContent());
    }

    public function test_chat_stream_uses_lf_line_endings_on_every_platform(): void
    {
        Http::fake([
            '*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n", 200),
        ]);

        $organization = $this->organization();
        $this->configure($organization);

        $response = $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]]);

        $response->assertOk();
        $this->assertStringNotContainsString("\r\n", $response->streamedContent());
        $this->assertStringContainsString("event: token\ndata: {\"delta\":\"Hello\"}\n\n", $response->streamedContent());
    }

    public function test_chat_persists_user_and_assistant_turns(): void
    {
        Http::fake([
            '*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n", 200),
        ]);

        $organization = $this->organization();
        $user = $this->user($organization);
        $this->configure($organization);

        $this->actingAs($user)
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->streamedContent();

        $this->assertSame(2, AiChatMessage::withoutGlobalScopes()->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('ai_chat_messages', ['user_id' => $user->id, 'role' => 'user', 'content' => 'hi']);
        $this->assertDatabaseHas('ai_chat_messages', ['user_id' => $user->id, 'role' => 'assistant', 'content' => 'Hello']);
    }

    public function test_chat_emits_error_event_for_empty_provider_reply(): void
    {
        Http::fake(['*' => Http::response("data: [DONE]\n\n", 200)]);

        $organization = $this->organization();
        $this->configure($organization);

        $content = $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->streamedContent();

        $this->assertStringContainsString('event: error', $content);
        $this->assertStringContainsString('empty response', $content);
        $this->assertSame(0, AiChatMessage::withoutGlobalScopes()->count());
    }

    public function test_chat_runs_tool_calls_before_final_answer(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push("data: {\"choices\":[{\"delta\":{\"tool_calls\":[{\"index\":0,\"id\":\"call_1\",\"type\":\"function\",\"function\":{\"name\":\"get_metrics\",\"arguments\":\"{}\"}}]}}]}\n\ndata: [DONE]\n\n", 200)
                ->push("data: {\"choices\":[{\"delta\":{\"content\":\"Done\"}}]}\n\ndata: [DONE]\n\n", 200),
        ]);

        $organization = $this->organization();
        $this->configure($organization);

        $response = $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'metrics?']]]);

        $response->assertStatus(200);
        $this->assertStringContainsString('Done', $response->streamedContent());

        Http::assertSent(function ($request): bool {
            $messages = $request->data()['messages'] ?? [];

            return collect($messages)->contains(fn ($message): bool => ($message['role'] ?? null) === 'tool');
        });
    }

    public function test_analyze_returns_summary_json(): void
    {
        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => 'All good']]]], 200),
        ]);

        $organization = $this->organization();
        $this->configure($organization);

        $this->actingAs($this->user($organization))
            ->post(route('ai.analyze'))
            ->assertOk()
            ->assertJsonPath('summary', 'All good')
            ->assertJsonStructure(['summary', 'generated_at']);
    }

    public function test_chat_rejects_more_than_forty_messages(): void
    {
        $organization = $this->organization();

        $messages = array_fill(0, 41, ['role' => 'user', 'content' => 'hi']);

        $this->actingAs($this->user($organization))
            ->postJson(route('ai.chat'), ['messages' => $messages])
            ->assertStatus(422)
            ->assertJsonValidationErrors('messages');
    }

    public function test_chat_rejects_oversized_conversation(): void
    {
        $organization = $this->organization();

        $messages = array_fill(0, 5, ['role' => 'user', 'content' => str_repeat('a', 8000)]);

        $this->actingAs($this->user($organization))
            ->postJson(route('ai.chat'), ['messages' => $messages])
            ->assertStatus(422)
            ->assertJsonValidationErrors('messages');
    }

    public function test_analyze_returns_422_when_not_configured(): void
    {
        $organization = $this->organization();

        $this->actingAs($this->user($organization))
            ->post(route('ai.analyze'))
            ->assertStatus(422);
    }

    public function test_chat_records_usage_log(): void
    {
        Http::fake([
            '*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n", 200),
        ]);

        $organization = $this->organization();
        $user = $this->user($organization);
        $this->configure($organization);

        $response = $this->actingAs($user)
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]]);

        $response->streamedContent();

        $this->assertDatabaseHas('ai_usage_logs', [
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'kind' => 'chat',
            'status' => 'ok',
            'model' => 'm',
        ]);
    }

    public function test_failed_chat_records_error_usage_log(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Rejected']], 500),
        ]);

        $organization = $this->organization();
        $this->configure($organization);

        $response = $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]]);

        $response->streamedContent();

        $this->assertDatabaseHas('ai_usage_logs', [
            'organization_id' => $organization->id,
            'kind' => 'chat',
            'status' => 'error',
        ]);
    }

    public function test_analyze_records_usage_log(): void
    {
        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => 'All good']]]], 200),
        ]);

        $organization = $this->organization();
        $this->configure($organization);

        $this->actingAs($this->user($organization))
            ->post(route('ai.analyze'))
            ->assertOk();

        $this->assertDatabaseHas('ai_usage_logs', [
            'organization_id' => $organization->id,
            'kind' => 'analyze',
            'status' => 'ok',
        ]);
    }

    public function test_chat_is_rate_limited_per_organization(): void
    {
        config(['ai.rate_limit_per_minute' => 2]);

        $organization = $this->organization();
        RateLimiter::clear('ai:'.$organization->id);

        Http::fake([
            '*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hi\"}}]}\n\n", 200),
        ]);

        $user = $this->user($organization);
        $this->configure($organization);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->actingAs($user)
                ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
                ->assertStatus(200)
                ->streamedContent();
        }

        $this->actingAs($user)
            ->postJson(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->assertStatus(429);
    }

    public function test_rate_limit_is_shared_with_analyze(): void
    {
        config(['ai.rate_limit_per_minute' => 1]);

        $organization = $this->organization();
        RateLimiter::clear('ai:'.$organization->id);

        Http::fake([
            '*' => Http::response(['choices' => [['message' => ['content' => 'All good']]]], 200),
        ]);

        $user = $this->user($organization);
        $this->configure($organization);

        $this->actingAs($user)->post(route('ai.analyze'))->assertOk();

        $this->actingAs($user)->postJson(route('ai.analyze'))->assertStatus(429);
    }

    public function test_chat_prepends_a_server_side_system_prompt(): void
    {
        Http::fake([
            '*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hi\"}}]}\n\n", 200),
        ]);

        $organization = $this->organization();
        $this->configure($organization);

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->streamedContent();

        Http::assertSent(function ($request): bool {
            $messages = $request->data()['messages'] ?? [];

            return ($messages[0]['role'] ?? null) === 'system'
                && str_contains(strtolower($messages[0]['content'] ?? ''), 'untrusted');
        });
    }

    public function test_chat_wraps_tool_results_and_truncates_them(): void
    {
        $organization = $this->organization();
        $this->configure($organization);

        Metric::factory()->count(50)->create([
            'organization_id' => $organization->id,
            'name' => str_repeat('Long metric name ', 6),
        ]);

        Http::fake([
            '*' => Http::sequence()
                ->push("data: {\"choices\":[{\"delta\":{\"tool_calls\":[{\"index\":0,\"id\":\"call_1\",\"type\":\"function\",\"function\":{\"name\":\"get_metrics\",\"arguments\":\"{}\"}}]}}]}\n\ndata: [DONE]\n\n", 200)
                ->push("data: {\"choices\":[{\"delta\":{\"content\":\"Done\"}}]}\n\ndata: [DONE]\n\n", 200),
        ]);

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'metrics?']]])
            ->streamedContent();

        Http::assertSent(function ($request): bool {
            $messages = $request->data()['messages'] ?? [];
            $tool = collect($messages)->firstWhere('role', 'tool');

            return is_array($tool)
                && str_starts_with($tool['content'], '<tool_output>')
                && str_contains($tool['content'], 'untrusted')
                && str_contains($tool['content'], 'truncated');
        });
    }

    public function test_chat_sends_the_configured_output_token_limit(): void
    {
        config(['ai.max_output_tokens' => 321]);

        Http::fake([
            '*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hi\"}}]}\n\n", 200),
        ]);

        $organization = $this->organization();
        $this->configure($organization);

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->streamedContent();

        Http::assertSent(fn ($request): bool => ($request->data()['max_tokens'] ?? null) === 321);
    }

    private function configure(Organization $organization): void
    {
        AiSetting::factory()->create([
            'organization_id' => $organization->id,
            'is_enabled' => true,
            'api_key' => 'k',
            'base_url' => 'https://api.test/v1',
            'model' => 'm',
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

    public function test_chat_returns_429_when_managed_cap_consumed_mid_session(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token-secret',
            'ai.managed.daily_request_cap' => 1,
        ]);

        $organization = $this->organization();

        AiUsageLog::create([
            'organization_id' => $organization->id,
            'kind' => 'chat',
            'status' => 'ok',
            'duration_ms' => 10,
            'source' => 'managed',
        ]);

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])
            ->assertStatus(429)
            ->assertSee('Managed AI quota reached for today');
    }
}
