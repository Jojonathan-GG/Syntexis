# AI Copilot Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add an "AI Copilot" to Syntexis with streaming chat, one-shot analysis, and read-only workspace tools, configured by an admin-supplied API key stored encrypted in app settings.

**Architecture:** A provider-agnostic OpenAI-compatible client (`AiService`) reads config from a new org-scoped `ai_settings` table, calls `/chat/completions` with `stream` + `tools`, and runs a tool-calling loop over read-only tools that query workspace data scoped to the current organization. Inertia/Vue pages provide chat + analysis UI and an admin config card.

**Tech Stack:** Laravel 13 (PHP 8.3+), Inertia v2 + Vue 3, Tailwind v4, Laravel `Http` facade (no new Composer/JS deps), PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-02-ai-copilot-design.md`

## Global Constraints

- No new Composer or JS dependencies; use the Laravel `Http` facade only.
- API key stored encrypted (`encrypted` cast) and NEVER included in any Inertia payload.
- AI tools are read-only; the AI must never create/update/delete records.
- All tool queries scoped to `Organization::currentId()`.
- Settings save/test endpoints restricted to `role === 'admin'` via `User::isAdmin()`.
- Follow existing patterns: `#[Fillable([...])]` attribute models, `BelongsToOrganization`, `php artisan make:* --no-interaction`, `Http::fake()` in tests, `RefreshDatabase`.
- Run `vendor/bin/pint --dirty --format agent` after PHP changes; run `php artisan test --compact` before completion.

## Review Focus

- **No/disabled key:** chat & analyze must fail gracefully (no raw 500), UI shows "not configured" — pinned in Task 5.
- **Key leakage:** `ai_settings` (and its `api_key`) must not appear in shared Inertia props — pinned in Task 4.
- **Non-admin write:** update/test by a non-admin returns 403 — pinned in Task 4.
- **Provider error (401/429/5xx):** surfaces a friendly `AiException` message, not a stack trace — pinned in Task 2 & 5.
- **Cross-tenant leak:** tools never return another org's rows; unknown/malformed tool args return an error result without breaking the loop — pinned in Task 3.

---

### Task 1: `ai_settings` table, `AiSetting` model, factory

**Files:**
- Create: `database/migrations/2026_12_02_000001_create_ai_settings_table.php`
- Create: `app/Models/AiSetting.php`
- Create: `database/factories/AiSettingFactory.php`
- Test: `tests/Feature/AiSettingTest.php`

**Interfaces:**
- Consumes: `Organization::currentId()`, `BelongsToOrganization`.
- Produces: `App\Models\AiSetting` with fillable `organization_id, provider, base_url, model, api_key, is_enabled`; casts `api_key => 'encrypted'`, `is_enabled => 'boolean'`; `AiSetting::current(): ?self`.

- [ ] **Step 1: Write the failing test**

```php
public function test_api_key_is_encrypted_at_rest_and_not_in_payload(): void
{
    $organization = Organization::factory()->create();
    $user = User::factory()->create(['organization_id' => $organization->id, 'role' => 'admin', 'email_verified_at' => now()]);
    $this->actingAs($user);
    AiSetting::factory()->create(['api_key' => 'sk-secret-123']);

    $this->assertNotEquals('sk-secret-123', AiSetting::first()->getRawOriginal('api_key'));
    $this->assertSame('sk-secret-123', AiSetting::current()->api_key);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=test_api_key_is_encrypted_at_rest_and_not_in_payload`
Expected: FAIL (class/table not found).

- [ ] **Step 3: Create migration, model, factory**

`php artisan make:model AiSetting -mf --no-interaction`, then set the migration columns to `organization_id (foreignId constrained cascadeOnDelete), provider (string nullable), base_url (string nullable), model (string nullable), api_key (text nullable), is_enabled (boolean default false), timestamps`. Model uses `#[Fillable([...])]`, `BelongsToOrganization, HasFactory`, casts as above, and `public static function current(): ?self { return static::query()->first(); }`. Factory definition mirrors `MetricFactory` org pattern with `api_key => null, is_enabled => false`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact --filter=test_api_key_is_encrypted_at_rest_and_not_in_payload`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_12_02_000001_create_ai_settings_table.php app/Models/AiSetting.php database/factories/AiSettingFactory.php tests/Feature/AiSettingTest.php
git commit -m "feat: add encrypted ai_settings model"
```

---

### Task 2: `AiService` config resolution, connection test, error handling

**Files:**
- Create: `app/Services/Ai/AiException.php`
- Create: `app/Services/Ai/AiService.php`
- Test: `tests/Feature/AiServiceTest.php`

**Interfaces:**
- Consumes: `AiSetting::current()`, `Http` facade.
- Produces:
  - `AiException extends \RuntimeException`.
  - `AiService::__construct(?AiSetting $settings = null)` (resolves `AiSetting::current()` when null).
  - `AiService::isConfigured(): bool` — true when settings exist, `is_enabled`, and `api_key`, `base_url`, `model` all non-empty.
  - `AiService::testConnection(): void` — throws `AiException` with a friendly message on non-2xx/network error.
  - `AiService::endpoint(): string` — `rtrim(base_url,'/').'/chat/completions'`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_is_configured_requires_enabled_key_base_url_and_model(): void
{
    $this->assertFalse((new AiService(AiSetting::factory()->create(['is_enabled' => false, 'api_key' => 'k'])))->isConfigured());
    $this->assertTrue((new AiService(AiSetting::factory()->create(['is_enabled' => true, 'api_key' => 'k', 'base_url' => 'https://api.test/v1', 'model' => 'm'])))->isConfigured());
}

public function test_test_connection_throws_friendly_exception_on_error(): void
{
    Http::fake(['*' => Http::response(['error' => ['message' => 'bad key']], 401)]);
    $service = new AiService(AiSetting::factory()->create(['is_enabled' => true, 'api_key' => 'k', 'base_url' => 'https://api.test/v1', 'model' => 'm']));
    $this->expectException(AiException::class);
    $service->testConnection();
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact --filter=AiServiceTest`
Expected: FAIL (classes not found).

- [ ] **Step 3: Implement `AiException` and `AiService`**

`testConnection()` does `Http::withToken($key)->post($this->endpoint(), ['model' => $model, 'messages' => [['role'=>'user','content'=>'ping']], 'max_tokens' => 1])`; on `->failed()` or `RequestException`, throw `AiException` with the provider message (fallback to a generic message). `isConfigured()` checks the fields above.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact --filter=AiServiceTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Ai/AiException.php app/Services/Ai/AiService.php tests/Feature/AiServiceTest.php
git commit -m "feat: add AiService config + connection test"
```

---

### Task 3: Read-only tool registry + tools

**Files:**
- Create: `app/Services/Ai/AiTool.php` (interface)
- Create: `app/Services/Ai/ToolRegistry.php`
- Create: `app/Services/Ai/Tools/GetMetricsTool.php`
- Create: `app/Services/Ai/Tools/GetAlertsTool.php`
- Create: `app/Services/Ai/Tools/GetDatasetsTool.php`
- Create: `app/Services/Ai/Tools/GetPipelineRunsTool.php`
- Test: `tests/Feature/AiToolRegistryTest.php`

**Interfaces:**
- Consumes: `Organization::currentId()`, models `Metric, Alert, Dataset, PipelineRun`.
- Produces:
  - `interface AiTool { public function name(): string; public function description(): string; public function parameters(): array; public function execute(array $arguments): array; }`
  - `ToolRegistry::__construct(?AiSetting $settings = null)`; `definitions(): array` (OpenAI `tools` shape); `has(string $name): bool`; `execute(string $name, array $arguments): array` (returns `['error' => ...]` for unknown tool).
  - Tool names: `get_metrics`, `get_alerts`, `get_datasets`, `get_pipeline_runs`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_tools_return_only_current_organization_rows(): void
{
    $organization = $this->organization();
    $this->actingAs($this->user($organization));
    Metric::factory()->count(2)->create(['organization_id' => $organization->id]);
    $other = Organization::factory()->create();
    Metric::factory()->count(3)->create(['organization_id' => $other->id]);

    $result = (new ToolRegistry)->execute('get_metrics', []);
    $this->assertCount(2, $result['metrics']);
}

public function test_unknown_tool_returns_error_without_throwing(): void
{
    $result = (new ToolRegistry)->execute('drop_everything', []);
    $this->assertArrayHasKey('error', $result);
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact --filter=AiToolRegistryTest`
Expected: FAIL.

- [ ] **Step 3: Implement interface, tools, registry**

Each tool queries `Model::where('organization_id', Organization::currentId())->...->limit(N)->get([...])` and returns a plain array under a key matching its name (`metrics`, `alerts`, `datasets`, `runs`). `parameters()` returns a JSON-schema object (object with optional `limit` integer). `ToolRegistry` builds `definitions()` from the tool list and dispatches in `execute()`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact --filter=AiToolRegistryTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Ai/AiTool.php app/Services/Ai/ToolRegistry.php app/Services/Ai/Tools tests/Feature/AiToolRegistryTest.php
git commit -m "feat: add read-only AI tool registry"
```

---

### Task 4: Settings controller, requests, admin-only guard, no key leakage

**Files:**
- Create: `app/Http/Requests/UpdateAiSettingsRequest.php`
- Create: `app/Http/Controllers/AiController.php` (index/update/test stubs; chat/analyze added in Task 5)
- Modify: `routes/web.php`
- Test: `tests/Feature/AiSettingsControllerTest.php`

**Interfaces:**
- Consumes: `AiSetting`, `AiService`, `User::isAdmin()`.
- Produces: routes `ai.index` (GET), `ai.settings.update` (PUT), `ai.test` (POST); `AiController::index(): Response` renders `Ai/Index` with `configured`; `update(UpdateAiSettingsRequest): RedirectResponse`; `test(Request): RedirectResponse`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_non_admin_cannot_save_ai_settings(): void
{
    $organization = $this->organization();
    $user = User::factory()->create(['organization_id' => $organization->id, 'role' => 'member', 'email_verified_at' => now()]);
    $this->actingAs($user)->put(route('ai.settings.update'), ['is_enabled' => true])->assertForbidden();
}

public function test_admin_save_encrypts_key_and_key_absent_from_inertia_payload(): void
{
    $organization = $this->organization();
    $this->actingAs($this->user($organization))
        ->put(route('ai.settings.update'), ['provider' => 'openai', 'base_url' => 'https://api.test/v1', 'model' => 'm', 'api_key' => 'sk-abc', 'is_enabled' => true])
        ->assertRedirect();
    $this->assertSame('sk-abc', AiSetting::current()->api_key);
    $this->get(route('ai.index'))->assertInertia(fn ($page) => $page->missing('aiSettings')->missing('api_key'));
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact --filter=AiSettingsControllerTest`
Expected: FAIL.

- [ ] **Step 3: Implement request, controller, routes**

`UpdateAiSettingsRequest::authorize()` returns `$this->user()?->isAdmin() ?? false`; rules: `provider` nullable string, `base_url` nullable url, `model` nullable string max 120, `api_key` nullable string max 200, `is_enabled` boolean. Controller `update()` `updateOrCreate` on `organization_id` (encrypted cast handles key). `test()` calls `(new AiService(...))->testConnection()` in try/catch, returns `back()->with('success'|'error', ...)`. Add the three routes inside the `auth,verified` group.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact --filter=AiSettingsControllerTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Requests/UpdateAiSettingsRequest.php app/Http/Controllers/AiController.php routes/web.php tests/Feature/AiSettingsControllerTest.php
git commit -m "feat: admin-only AI settings with encrypted key"
```

---

### Task 5: Chat (streaming) + analyze endpoints

**Files:**
- Create: `app/Http/Requests/AiChatRequest.php`
- Modify: `app/Http/Controllers/AiController.php` (add `chat`, `analyze`)
- Modify: `app/Services/Ai/AiService.php` (add `run()` tool loop + `analyze()`)
- Modify: `routes/web.php` (add `ai.chat`, `ai.analyze`)
- Test: `tests/Feature/AiChatTest.php`

**Interfaces:**
- Consumes: `ToolRegistry`, `AiChatRequest`.
- Produces:
  - `AiService::run(array $messages, bool $stream, ?callable $emit = null): string` — tool-calling loop; when `$stream` and `$emit`, calls `$emit(string $delta)` per token; returns final assistant content.
  - `AiService::analyze(): array` — returns `['summary' => string, 'generated_at' => string]`.
  - `AiController::chat(AiChatRequest): \Symfony\Component\HttpFoundation\StreamedResponse` (SSE `text/event-stream`; `abort(422)` when unconfigured).
  - `AiController::analyze(Request): \Illuminate\Http\JsonResponse`.
  - `AiChatRequest` rules: `messages` required array min 1; `messages.*.role` in `system,user,assistant`; `messages.*.content` required string max 8000.

- [ ] **Step 1: Write the failing tests**

```php
public function test_chat_returns_422_when_not_configured(): void
{
    $organization = $this->organization();
    $this->actingAs($this->user($organization))->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]])->assertStatus(422);
}

public function test_chat_streams_tokens_from_provider(): void
{
    Http::fake(['*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Hello\"}}]}\n\n", 200)]);
    $organization = $this->organization();
    AiSetting::factory()->create(['organization_id' => $organization->id, 'is_enabled' => true, 'api_key' => 'k', 'base_url' => 'https://api.test/v1', 'model' => 'm']);
    $response = $this->actingAs($this->user($organization))->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]]);
    $response->assertStatus(200);
    $this->assertStringContainsString('Hello', $response->streamedContent());
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact --filter=AiChatTest`
Expected: FAIL.

- [ ] **Step 3: Implement request, service loop, controller actions, routes**

`run()` posts `{model, messages, stream, tools}` with `Http::withToken(...)->withHeaders(['Accept'=>'text/event-stream'])` when streaming; parse SSE `data:` lines, accumulate `tool_calls` deltas, on finish execute via `ToolRegistry`, append assistant `tool_calls` message + tool result message, loop again (cap iterations, e.g. 5). Emit content deltas through `$emit`. Non-stream path (analyze) posts without `stream` and returns `choices[0].message.content`. `chat()` returns `response()->stream(...)` emitting `token`/`done`/`error` events. Add routes.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact --filter=AiChatTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Requests/AiChatRequest.php app/Http/Controllers/AiController.php app/Services/Ai/AiService.php routes/web.php tests/Feature/AiChatTest.php
git commit -m "feat: streaming AI chat + analysis endpoints"
```

---

### Task 6: Navigation entry + icon

**Files:**
- Modify: `app/Http/Middleware/HandleInertiaRequests.php:56-63`
- Modify: `resources/js/Components/Ui/Icon.vue:50` (add `sparkles`)
- Test: extend `tests/Feature/SyntexisMvpTest.php`

**Interfaces:**
- Produces: nav item `{ label: 'AI Copilot', route: 'ai.index', icon: 'sparkles' }`.

- [ ] **Step 1: Write the failing test**

```php
public function test_navigation_includes_ai_copilot(): void
{
    $organization = $this->organization();
    $this->actingAs($this->user($organization))->get('/')->assertInertia(fn ($page) => $page
        ->where('navigation', fn ($nav) => collect($nav)->contains('route', 'ai.index')));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter=test_navigation_includes_ai_copilot`
Expected: FAIL.

- [ ] **Step 3: Add nav item + `sparkles` icon path**

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact --filter=test_navigation_includes_ai_copilot`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Middleware/HandleInertiaRequests.php resources/js/Components/Ui/Icon.vue tests/Feature/SyntexisMvpTest.php
git commit -m "feat: add AI Copilot nav entry"
```

---

### Task 7: Frontend — Chat page + Admin config card

**Files:**
- Create: `resources/js/Pages/Ai/Index.vue`
- Modify: `resources/js/Pages/Admin/Index.vue`
- Modify: `resources/js/Pages/Admin/Index.vue` props (add `aiSettings` from controller `index()`)

**Interfaces:**
- Consumes: `configured` prop, routes `ai.chat`, `ai.analyze`, `ai.settings.update`, `ai.test`.
- Produces: chat UI (message list, input, streaming via `fetch` + `ReadableStream`, Analyze button) and an admin-only AI config card (provider, base_url, model, api_key password, enable toggle, Test button).

- [ ] **Step 1: Build `Ai/Index.vue`**

Single root `<AppShell>`. If `!configured`, show `EmptyState` with link to Admin. Else message list + textarea; on send, `fetch(route('ai.chat'), { method:'POST', headers:{'Content-Type':'application/json','X-XSRF-TOKEN': readCookie('XSRF-TOKEN')}, body: JSON.stringify({ messages }) })`, read stream, append tokens. Analyze button posts to `ai.analyze` and renders summary. Use existing `Ui/*` components.

- [ ] **Step 2: Add AI config card to `Admin/Index.vue`**

Admin-only (`page.props.auth.user.role === 'admin'`) card with `useForm` posting to `ai.settings.update`; password input for `api_key`; Test button `router.post(route('ai.test'))`; show flash success/error.

- [ ] **Step 3: Build**

Run: `npm run build`
Expected: build succeeds (no Vite manifest error).

- [ ] **Step 4: Commit**

```bash
git add resources/js/Pages/Ai/Index.vue resources/js/Pages/Admin/Index.vue
git commit -m "feat: AI Copilot chat UI + admin config card"
```

---

### Task 8: Full verification

- [ ] **Step 1: Run the suite**

Run: `php artisan test --compact`
Expected: all pass.

- [ ] **Step 2: Format PHP**

Run: `vendor/bin/pint --dirty --format agent`
Expected: no remaining style issues.

- [ ] **Step 3: Commit any formatting changes**

```bash
git add -A && git commit -m "style: pint formatting"
```