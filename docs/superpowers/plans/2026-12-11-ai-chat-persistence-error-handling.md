# AI Chat Persistence and Error Handling Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Persist copilot chat history per user/org and surface clear errors instead of empty bubbles.

**Architecture:** A new org/user-scoped `ai_chat_messages` table is loaded into the Inertia AI page and appended to after each completed chat stream. Error handling is centralized in `AiService::providerMessage()` and the controller's SSE stream, with the Vue page treating an empty assistant reply as an error.

**Tech Stack:** Laravel 13, PHPUnit, Inertia v2 + Vue 3, Tailwind 4.

**Spec:** `docs/superpowers/specs/2026-12-11-ai-chat-persistence-error-handling-design.md`

## Global Constraints

- LF-only SSE framing; do not reintroduce `PHP_EOL`.
- Never expose the configured Cloudflare token in any error message or prop.
- Cap stored history to 100 messages per user/org.
- Keep `AiChatRequest` validation contract (40 messages / 32k chars).

## Review Focus

- Empty provider reply → SSE `error` event, not a blank bubble (Task 4).
- CF `errors[0].message` envelope → correct AiException message (Task 3).
- OpenRouter `error.message` envelope → correct AiException message (Task 3).
- Cross-tenant/cross-user history isolation → only current user's rows load/clear (Task 1, Task 5).
- Silent save failure on stream error → only successful turns are persisted (Task 4).

---

### Task 1: Chat message migration, model and factory

**Files:**
- Create: `database/migrations/2026_12_11_000100_create_ai_chat_messages_table.php`
- Create: `app/Models/AiChatMessage.php`
- Create: `database/factories/AiChatMessageFactory.php`
- Test: `tests/Feature/AiChatMessageTest.php`

**Interfaces:**
- Consumes: `BelongsToOrganization` trait.
- Produces: `AiChatMessage::historyFor(int $organizationId, int $userId): \Illuminate\Database\Eloquent\Collection` (latest 100, ascending); `AiChatMessage::pruneFor(int $organizationId, int $userId): void`.

- [ ] **Step 1: Write failing tests**

```php
public function test_history_for_is_scoped_to_organization_and_user_and_capped(): void
{
    $orgA = Organization::factory()->create();
    $orgB = Organization::factory()->create();
    $userA = User::factory()->create(['organization_id' => $orgA->id]);
    $userB = User::factory()->create(['organization_id' => $orgA->id]);

    AiChatMessage::factory()->count(3)->create(['organization_id' => $orgA->id, 'user_id' => $userA->id]);
    AiChatMessage::factory()->create(['organization_id' => $orgA->id, 'user_id' => $userB->id]);
    AiChatMessage::factory()->create(['organization_id' => $orgB->id, 'user_id' => $userA->id]);

    $history = AiChatMessage::historyFor($orgA->id, $userA->id);

    $this->assertCount(3, $history);
    $this->assertTrue($history->every(fn ($m) => $m->user_id === $userA->id && $m->organization_id === $orgA->id));
}

public function test_prune_for_keeps_only_the_newest_hundred_messages(): void
{
    $org = Organization::factory()->create();
    $user = User::factory()->create(['organization_id' => $org->id]);
    AiChatMessage::factory()->count(105)->create(['organization_id' => $org->id, 'user_id' => $user->id]);

    AiChatMessage::pruneFor($org->id, $user->id);

    $this->assertSame(100, AiChatMessage::withoutGlobalScopes()->where('organization_id', $org->id)->where('user_id', $user->id)->count());
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/AiChatMessageTest.php`
Expected: FAIL (class/table missing)

- [ ] **Step 3: Implement migration, model, factory**

Migration: `id`, `foreignId('organization_id')->constrained()->cascadeOnDelete()`, `foreignId('user_id')->constrained()->cascadeOnDelete()`, `string('role')`, `text('content')`, `timestamps()`, index `(organization_id, user_id, id)`.

Model: `#[Fillable(['organization_id', 'user_id', 'role', 'content'])]`, `use BelongsToOrganization, HasFactory`; `historyFor()` returns `static::query()->where(...)->latest('id')->limit(100)->get()->sortBy('id')->values()`; `pruneFor()` deletes ids not in the newest 100.

Factory: `organization_id => Organization::factory()`, `user_id => User::factory()`, `role => 'user'`, `content => fake()->sentence()`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/AiChatMessageTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_12_11_000100_create_ai_chat_messages_table.php app/Models/AiChatMessage.php database/factories/AiChatMessageFactory.php tests/Feature/AiChatMessageTest.php
git commit -m "feat(ai): add chat message storage scoped to user and org"
```

---

### Task 2: Load history into the AI page

**Files:**
- Modify: `app/Http/Controllers/AiController.php:26-47`
- Modify: `resources/js/Pages/Ai/Index.vue:13-24`
- Modify: `tests/Feature/AiChatTest.php`

**Interfaces:**
- Consumes: `AiChatMessage::historyFor(int, int)`.
- Produces: Inertia prop `chat_messages` = array of `{role: string, content: string}`.

- [ ] **Step 1: Write failing test**

```php
public function test_index_loads_only_the_current_users_chat_history(): void
{
    $organization = $this->organization();
    $user = $this->user($organization);
    $other = $this->user($organization);
    AiChatMessage::factory()->create(['organization_id' => $organization->id, 'user_id' => $user->id, 'content' => 'mine']);
    AiChatMessage::factory()->create(['organization_id' => $organization->id, 'user_id' => $other->id, 'content' => 'theirs']);

    $response = $this->actingAs($user)->get(route('ai.index'));

    $response->assertInertia(fn ($page) => $page
        ->where('chat_messages', fn ($messages) => count($messages) === 1 && $messages[0]['content'] === 'mine'));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=test_index_loads_only_the_current_users_chat_history`
Expected: FAIL (prop missing)

- [ ] **Step 3: Implement**

In `AiController::index`, when `auth()->id()` and `Organization::currentId()` are non-null, load `AiChatMessage::historyFor(...)` and map to `['role' => $m->role, 'content' => $m->content]`. In `Index.vue`, add prop `chatMessages: { type: Array, default: () => [] }` and seed `const messages = ref([...props.chatMessages])`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact --filter=test_index_loads_only_the_current_users_chat_history`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/AiController.php resources/js/Pages/Ai/Index.vue tests/Feature/AiChatTest.php
git commit -m "feat(ai): restore chat history on the copilot page"
```

---

### Task 3: Provider error envelope handling

**Files:**
- Modify: `app/Services/Ai/AiService.php:379-392`
- Test: `tests/Feature/AiServiceTest.php`

**Interfaces:**
- Produces: `AiException::getMessage()` contains provider text from `error.message`, `errors.0.message`, or `message`.

- [ ] **Step 1: Write failing tests**

```php
public function test_provider_message_reads_cloudflare_errors_envelope(): void
{
    Http::fake(['*' => Http::response(['errors' => [['message' => 'daily neuron limit reached']]], 429)]);
    $service = new AiService(AiSetting::factory()->create(['is_enabled' => true, 'api_key' => 'k', 'base_url' => 'https://api.test/v1', 'model' => 'm']));

    try { $service->runForJson([['role' => 'user', 'content' => 'hi']]); $this->fail('Expected exception'); }
    catch (\App\Services\Ai\AiException $e) { $this->assertSame('daily neuron limit reached', $e->getMessage()); }
}

public function test_provider_message_reads_openrouter_error_envelope(): void
{
    Http::fake(['*' => Http::response(['error' => ['message' => 'invalid api key']], 401)]);
    $service = new AiService(AiSetting::factory()->create(['is_enabled' => true, 'api_key' => 'k', 'base_url' => 'https://api.test/v1', 'model' => 'm']));

    try { $service->runForJson([['role' => 'user', 'content' => 'hi']]); $this->fail('Expected exception'); }
    catch (\App\Services\Ai\AiException $e) { $this->assertSame('invalid api key', $e->getMessage()); }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter='provider_message_reads'`
Expected: FAIL (generic message)

- [ ] **Step 3: Implement**

In `providerMessage(Response $response): string`, read `error.message`, then `errors.0.message`, then `message`; return first non-empty string, else status fallbacks.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact --filter='provider_message_reads'`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/Ai/AiService.php tests/Feature/AiServiceTest.php
git commit -m "fix(ai): read provider errors from all common envelopes"
```

---

### Task 4: Empty-reply SSE error and persistence after successful stream

**Files:**
- Modify: `app/Http/Controllers/AiController.php:95-150`
- Test: `tests/Feature/AiChatTest.php`

**Interfaces:**
- Consumes: `AiChatMessage::create([...])`, `AiChatMessage::pruneFor(int, int)`.
- Produces: successful `ai.chat` persists user + assistant turns; empty reply emits SSE `error`.

- [ ] **Step 1: Write failing tests**

```php
public function test_chat_persists_user_and_assistant_turns(): void
{
    Http::fake(['*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n", 200)]);
    $organization = $this->organization();
    $user = $this->user($organization);
    $this->configure($organization);

    $this->actingAs($user)->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])->streamedContent();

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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter='chat_(persists|emits_error)'`
Expected: FAIL

- [ ] **Step 3: Implement**

Inside the stream closure, capture `$result = $service->run(...)`. If `$result === ''`, emit an `event: error` frame with "The AI provider returned an empty response. Check the model name and try again." and skip persistence. Otherwise persist the last user message and the assistant result (explicit `organization_id`/`user_id`, bypassing scopes), then call `AiChatMessage::pruneFor(...)`, then emit `event: done`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact --filter='chat_(persists|emits_error)'`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/AiController.php tests/Feature/AiChatTest.php
git commit -m "feat(ai): persist chat turns and report empty replies"
```

---

### Task 5: New chat UI and empty-reply guard

**Files:**
- Modify: `resources/js/Pages/Ai/Index.vue`
- Add route: `routes/web.php` (`POST ai/chat/clear`, `ai.chat.clear`)
- Add controller method: `AiController::clearChat()`
- Test: `tests/Feature/AiChatTest.php`

**Interfaces:**
- Consumes: existing `error` ref and `messages` ref; `AiChatMessage::query()` for clear.
- Produces: `POST /ai/chat/clear` deletes only current user/org rows.

- [ ] **Step 1: Write failing test**

```php
public function test_clear_chat_only_deletes_current_users_history(): void
{
    $organization = $this->organization();
    $user = $this->user($organization);
    $other = $this->user($organization);
    AiChatMessage::factory()->create(['organization_id' => $organization->id, 'user_id' => $user->id]);
    AiChatMessage::factory()->create(['organization_id' => $organization->id, 'user_id' => $other->id]);

    $this->actingAs($user)->post(route('ai.chat.clear'))->assertRedirect();

    $this->assertSame(0, AiChatMessage::withoutGlobalScopes()->where('user_id', $user->id)->count());
    $this->assertSame(1, AiChatMessage::withoutGlobalScopes()->where('user_id', $other->id)->count());
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=test_clear_chat_only_deletes_current_users_history`
Expected: FAIL (route missing)

- [ ] **Step 3: Implement**

Add route inside auth middleware: `Route::post('ai/chat/clear', [AiController::class, 'clearChat'])->name('ai.chat.clear');`. Controller method deletes `AiChatMessage::withoutGlobalScopes()->where('organization_id', Organization::currentId())->where('user_id', auth()->id())->delete()` and returns `back()`. In `Index.vue`: add a "New chat" button next to Analyze in the header; on click, `router.post(route('ai.chat.clear'), {}, { preserveScroll: true, onSuccess: () => { messages.value = []; surfaces.value = []; error.value = ''; } })`. In `send()` after `consumeStream`, if the last assistant content is empty and no error was set, set `error.value = 'The AI provider returned an empty response...'` and pop the empty bubble.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact --filter=test_clear_chat_only_deletes_current_users_history`
Expected: PASS

- [ ] **Step 5: Run full verification**

Run: `php artisan test --compact && npm test && npm run build && vendor/bin/pint --dirty --format agent`
Expected: all pass

- [ ] **Step 6: Commit**

```bash
git add routes/web.php app/Http/Controllers/AiController.php resources/js/Pages/Ai/Index.vue tests/Feature/AiChatTest.php
git commit -m "feat(ai): add new-chat action and empty reply guard"
```
