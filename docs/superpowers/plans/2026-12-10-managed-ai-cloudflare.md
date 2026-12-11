# Managed AI via Cloudflare Workers AI Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship zero-config AI: orgs without their own provider key use platform-managed Cloudflare Workers AI under a hard daily per-org cap, with an org-level opt-out switch and BYOK unchanged as the preferred source.

**Architecture:** `AiService` gains a managed mode driven entirely by `config('ai.managed')` (env-backed Cloudflare credentials, never user input). A new `AiProviderResolver` is the single resolution point (BYOK → opt-out → managed-under-cap → unconfigured) used by every AI consumer: HTTP controllers, the dashboard curator resolver seam, digest/curate commands, and `DashboardGenerator`. Cap counting reuses `ai_usage_logs` with a new `source` column; one cap unit = one `run()`/`runForJson()` invocation.

**Tech Stack:** Laravel 13 / PHP 8.5, PHPUnit 12 feature tests (`Http::fake`), Inertia v2 + Vue 3.

**Spec:** `docs/superpowers/specs/2026-12-10-managed-ai-cloudflare-design.md`

## Global Constraints

- Cloudflare credentials live ONLY in `config('ai.managed')` from env: `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_AI_API_TOKEN`. They must never appear in any Inertia prop, JSON payload, log line, exception message, or audit entry.
- Resolution order is fixed: BYOK (existing enabled `AiSetting` with key/base/model) → `managed_disabled` opt-out → managed under cap → not configured.
- Cap unit = one user action (one `run()`/`runForJson()` call = one `ai_usage_logs` row), NOT per provider round-trip. Default cap 25/day/org, env-tunable via `AI_MANAGED_DAILY_CAP`.
- Cap counts ALL of today's managed rows including errors. Cap check before dispatch; log row after (approximate under concurrency — acceptable).
- Cap window = `now()->startOfDay()` in app timezone.
- Cap exhaustion → HTTP 429 with message "Managed AI quota reached for today — add your own provider in Settings to keep going." Unconfigured stays 422. The frontend surfaces server-provided messages instead of hardcoding.
- BYOK is never capped and never falls back to managed when its calls fail.
- Existing per-minute rate limit (`ai.rate_limit_per_minute`) keeps applying.
- Follow existing conventions: `#[Fillable]` attribute, factories for test models, `AiUsageLog::recordFor`, Pint formatting.

## Review Focus

1. **Token leakage** — the Cloudflare API token must never reach the client or logs. Test: `ai.index` payload and admin props contain no token/account id (Task 4).
2. **Opt-out org data exfiltration** — an org with `managed_disabled = true` must never produce an outbound provider request. Test: `Http::fake` + `Http::assertNothingSent` (Task 3).
3. **Cap exhaustion mid-session** — after page load, hitting the cap must return 429 with the quota message, not a generic failure or wrong 422 text. Test: chat + analyze at cap (Task 4).
4. **BYOK isolation** — an org over nobody's cap with BYOK configured keeps working. Test: BYOK chat succeeds with cap already consumed (Task 3).
5. **Daily reset** — yesterday's managed usage must not count today. Test: usage log created yesterday doesn't reduce `remaining_today` (Task 3).

---

### Task 1: Config, migration, and model updates

**Files:**
- Modify: `config/ai.php`
- Create: `database/migrations/2026_12_10_000100_add_managed_ai_columns.php`
- Modify: `app/Models/AiSetting.php`
- Modify: `app/Models/AiUsageLog.php`
- Modify: `app/Http/Requests/UpdateAiSettingsRequest.php`
- Test: `tests/Feature/AiSettingTest.php` (extend)

**Interfaces:**
- Produces: `ai_settings.managed_disabled` (bool, default false), `ai_usage_logs.source` (nullable string), config keys `ai.managed.{enabled,account_id,api_token,base_url,model,daily_request_cap}`, `AiUsageLog::recordFor(..., ?string $source = null)` as the 7th parameter, `AiUsageLog::record(..., ?string $source = null)` as the 6th.

- [ ] **Step 1: Write the failing test**

Append to `tests/Feature/AiSettingTest.php`:

```php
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
```

Add `use App\Models\AiUsageLog;` to the imports.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=test_managed_disabled_casts_to_boolean_and_source_is_nullable --compact`
Expected: FAIL (unknown column / missing parameter)

- [ ] **Step 3: Implement**

`config/ai.php` — append the managed block after the existing keys, values exactly:

```php
    'managed' => [
        'enabled' => (bool) env('AI_MANAGED_ENABLED', true),
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        'api_token' => env('CLOUDFLARE_AI_API_TOKEN'),
        'base_url' => env('CLOUDFLARE_AI_BASE_URL', 'https://api.cloudflare.com/client/v4'),
        'model' => env('CLOUDFLARE_AI_MODEL', '@cf/meta/llama-3.3-70b-instruct-fp8-fast'),
        'daily_request_cap' => (int) env('AI_MANAGED_DAILY_CAP', 25),
    ],
```

Migration (use `php artisan make:migration add_managed_ai_columns` then fill): `ai_settings` gains `$table->boolean('managed_disabled')->default(false);` after `is_enabled`; `ai_usage_logs` gains `$table->string('source')->nullable();` after `model`, plus index `['organization_id', 'source', 'created_at']`. `down()` drops both columns and the index.

`AiSetting`: add `managed_disabled` to `#[Fillable([...])]` and `'managed_disabled' => 'boolean'` to casts.

`AiUsageLog`: add `source` to `#[Fillable([...])]`; add optional `?string $source = null` as the last parameter of both `record()` and `recordFor()` and include `'source' => $source` in the `create()` payloads.

`UpdateAiSettingsRequest::rules()`: add `'managed_disabled' => ['boolean']`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AiSettingTest --compact`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add config/ai.php database/migrations app/Models/AiSetting.php app/Models/AiUsageLog.php app/Http/Requests/UpdateAiSettingsRequest.php tests/Feature/AiSettingTest.php
git commit -m "feat(ai): managed AI config, source column, managed_disabled opt-out flag"
```

---

### Task 2: `AiService` managed mode

**Files:**
- Modify: `app/Services/Ai/AiService.php`
- Test: `tests/Feature/AiServiceTest.php` (extend)

**Interfaces:**
- Consumes: `config('ai.managed')` keys from Task 1.
- Produces: `AiService::managed(): ?self` — null when managed is not available (disabled, or blank `account_id`/`api_token`/`model`); an instance when available. `AiService::source(): ?string` — `'managed'` | `'byok'` | null. For managed instances: `isConfigured(): true`, `model(): config model`, `endpoint(): rtrim(config base_url).'/accounts/{account_id}/ai/v1/chat/completions'`, `send()` authenticates with the config token. Existing constructor/`forOrganization`/`current` behavior unchanged; BYOK instances report `'byok'` when configured, null otherwise.

- [ ] **Step 1: Write the failing test**

Append to `tests/Feature/AiServiceTest.php` (reuse the file's existing `config([...])` / `AiSetting::factory()` helpers; adapt names to what's already there):

```php
    public function test_managed_service_built_from_config_and_tagged(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token',
            'ai.managed.model' => '@cf/meta/llama-3.3-70b-instruct-fp8-fast',
        ]);

        $service = AiService::managed();

        $this->assertNotNull($service);
        $this->assertTrue($service->isConfigured());
        $this->assertSame('managed', $service->source());
        $this->assertSame('@cf/meta/llama-3.3-70b-instruct-fp8-fast', $service->model());
        $this->assertSame(
            'https://api.cloudflare.com/client/v4/accounts/acct123/ai/v1/chat/completions',
            $service->endpoint(),
        );
    }

    public function test_managed_returns_null_when_credentials_missing(): void
    {
        config(['ai.managed.enabled' => true, 'ai.managed.account_id' => null, 'ai.managed.api_token' => null]);

        $this->assertNull(AiService::managed());
    }

    public function test_byok_service_reports_byok_source(): void
    {
        $setting = AiSetting::factory()->create([
            'api_key' => 'sk-secret',
            'is_enabled' => true,
        ]);

        $service = AiService::forOrganization($setting->organization_id);

        $this->assertSame('byok', $service->source());
    }

    public function test_managed_send_uses_config_token_and_cf_endpoint(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token',
            'ai.managed.base_url' => 'https://api.cloudflare.com/client/v4',
        ]);

        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'pong']]]], 200)]);

        AiService::managed()?->runForJson([['role' => 'user', 'content' => 'ping']]);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/accounts/acct123/ai/v1/chat/completions')
            && $request->hasHeader('Authorization', 'Bearer cf-token'));
    }
```

Add `use Illuminate\Support\Facades\Http;` if not already imported.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AiServiceTest --compact`
Expected: FAIL (`managed()` / `source()` not defined)

- [ ] **Step 3: Implement in `AiService.php`**

- Add `private ?array $managed` property; change the constructor to `public function __construct(?AiSetting $settings = null, ?array $managed = null)` (existing call sites unaffected).
- `public static function managed(): ?self` — reads `config('ai.managed')`; returns null when `enabled` is false or `account_id`, `api_token`, `model` are blank; otherwise `new self(null, $managed)`.
- `public function source(): ?string` — `'managed'` when `$this->managed !== null`; `'byok'` when the BYOK settings satisfy the existing `isConfigured()` field checks; else null.
- `isConfigured()`: return true immediately when `$this->managed !== null` (validated at construction), else existing logic.
- `endpoint()`: managed → `rtrim((string) config base_url, '/').'/accounts/'.account_id.'/ai/v1/chat/completions'`; else existing.
- `model()`: managed → config model; else existing.
- `send()`: token is `$this->managed['api_token'] ?? $this->settings?->api_key`; keep the `SafeAiBaseUrl` check against whichever base URL is in play.
- `testConnection()` builds its payload from `$this->model()` (already does via `settings->model` — switch to `$this->model()`).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AiServiceTest --compact`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/Ai/AiService.php tests/Feature/AiServiceTest.php
git commit -m "feat(ai): managed AiService mode from Cloudflare config with source tagging"
```

---

### Task 3: `AiProviderResolver` — resolution order, cap, opt-out

**Files:**
- Create: `app/Services/Ai/ResolvedAiProvider.php`
- Create: `app/Services/Ai/AiProviderResolver.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/AiProviderResolverTest.php` (create)

**Interfaces:**
- Consumes: `AiService::managed()`, `AiService::source()` (Task 2); `ai_settings.managed_disabled`, `ai_usage_logs.source` (Task 1).
- Produces:
  - `ResolvedAiProvider` — `final class` with promoted readonly props `public function __construct(public readonly ?AiService $service, public readonly ?string $reason)`; reason is one of `null`, `'not_configured'`, `'cap_reached'`, `'managed_disabled'`.
  - `AiProviderResolver` — `public function resolve(?int $organizationId = null): ?AiService` (null-safe alias for `resolveWithReason()->service`; `$organizationId ?? Organization::currentId()`); `public function resolveWithReason(?int $organizationId = null): ResolvedAiProvider`; `public function managedAvailable(): bool` (AiService::managed() !== null && no AiSetting row blocks it — no, availability is account-level: `AiService::managed() !== null`); `public function managedUsedToday(int $organizationId): int`; `public function remainingToday(int $organizationId): int` (cap − used, min 0); `public function managedDisabled(?int $organizationId = null): bool` (org's AiSetting row exists with managed_disabled).
  - Implements `AiDashboardCuratorAiResolver` (`resolve(int $organizationId): ?AiService` — signature-compatible).

Resolution logic (single source of truth, in `resolveWithReason`):
1. `AiService::forOrganization($orgId)` configured → `ResolvedAiProvider(service, null)` — BYOK wins, no cap, no fallback.
2. Org's `AiSetting` row exists with `managed_disabled` → `(null, 'managed_disabled')`.
3. `AiService::managed()` !== null and `remainingToday($orgId) > 0` → `(managed service, null)`.
4. `AiService::managed()` !== null but remaining = 0 → `(null, 'cap_reached')`.
5. Else → `(null, 'not_configured')`.

Cap query: `AiUsageLog::withoutGlobalScopes()->where('organization_id', $orgId)->where('source', 'managed')->where('created_at', '>=', now()->startOfDay())->count()`.

`AppServiceProvider::register()`: replace the anonymous `AiDashboardCuratorAiResolver` binding with `$this->app->bind(AiDashboardCuratorAiResolver::class, AiProviderResolver::class);`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/AiProviderResolverTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\AiSetting;
use App\Models\AiUsageLog;
use App\Models\Organization;
use App\Services\Ai\AiProviderResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiProviderResolverTest extends TestCase
{
    use RefreshDatabase;

    private function enableManaged(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token',
            'ai.managed.daily_request_cap' => 25,
        ]);
    }

    public function test_byok_wins_over_managed_and_is_not_capped(): void
    {
        $this->enableManaged();
        $setting = AiSetting::factory()->create(['api_key' => 'sk-secret', 'is_enabled' => true]);

        AiUsageLog::factory()->count(99)->create([
            'organization_id' => $setting->organization_id,
            'source' => 'managed',
        ]);

        $resolved = (new AiProviderResolver)->resolveWithReason($setting->organization_id);

        $this->assertSame('byok', $resolved->service?->source());
        $this->assertNull($resolved->reason);
    }

    public function test_managed_fallback_when_no_byok(): void
    {
        $this->enableManaged();
        $organization = Organization::factory()->create();

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertSame('managed', $resolved->service?->source());
        $this->assertNull($resolved->reason);
    }

    public function test_cap_reached_returns_cap_reached_reason(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 2]);
        $organization = Organization::factory()->create();

        AiUsageLog::factory()->count(2)->create([
            'organization_id' => $organization->id,
            'source' => 'managed',
        ]);

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertNull($resolved->service);
        $this->assertSame('cap_reached', $resolved->reason);
    }

    public function test_error_rows_count_toward_cap(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 1]);
        $organization = Organization::factory()->create();

        AiUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'source' => 'managed',
            'status' => 'error',
        ]);

        $this->assertSame('cap_reached', (new AiProviderResolver)->resolveWithReason($organization->id)->reason);
    }

    public function test_yesterday_usage_does_not_count(): void
    {
        $this->enableManaged();
        config(['ai.managed.daily_request_cap' => 1]);
        $organization = Organization::factory()->create();

        AiUsageLog::factory()->create([
            'organization_id' => $organization->id,
            'source' => 'managed',
            'created_at' => now()->subDay(),
        ]);

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertNotNull($resolved->service);
        $this->assertSame(1, (new AiProviderResolver)->remainingToday($organization->id));
    }

    public function test_managed_disabled_opts_out_even_with_managed_available(): void
    {
        $this->enableManaged();
        $organization = Organization::factory()->create();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'managed_disabled' => true]);

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertNull($resolved->service);
        $this->assertSame('managed_disabled', $resolved->reason);
    }

    public function test_not_configured_when_no_managed_and_no_byok(): void
    {
        config(['ai.managed.enabled' => false]);
        $organization = Organization::factory()->create();

        $resolved = (new AiProviderResolver)->resolveWithReason($organization->id);

        $this->assertNull($resolved->service);
        $this->assertSame('not_configured', $resolved->reason);
    }
}
```

Check whether `AiUsageLog` has a factory — if not, create `database/factories/AiUsageLogFactory.php` (definition: `organization_id => Organization::currentId() ?? Organization::factory()`, `kind => 'chat'`, `status => 'ok'`, `duration_ms => 10`) and add the `HasFactory` + `newFactory` wiring the same way `AiSetting` does it.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AiProviderResolverTest --compact`
Expected: FAIL (class not found)

- [ ] **Step 3: Implement `ResolvedAiProvider` and `AiProviderResolver` per the Interfaces block**

`resolveWithReason` follows the 5-step order exactly; `resolve()` returns `->service`; `AiService::forOrganization()` is only called once per resolution.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --filter=AiProviderResolverTest --compact`
Expected: PASS

- [ ] **Step 5: Swap the AppServiceProvider binding and run the curator-adjacent tests**

Replace the anonymous class binding in `app/Providers/AppServiceProvider.php` with:

```php
        $this->app->bind(AiDashboardCuratorAiResolver::class, AiProviderResolver::class);
```

Run: `php artisan test --filter=AiDashboardCuratorTest --compact && php artisan test --filter=DashboardCuratorTriggerTest --compact`
Expected: PASS (these tests configure BYOK, so resolution still finds a service)

- [ ] **Step 6: Commit**

```bash
git add app/Services/Ai/ResolvedAiProvider.php app/Services/Ai/AiProviderResolver.php app/Providers/AppServiceProvider.php tests/Feature/AiProviderResolverTest.php database/factories/AiUsageLogFactory.php
git commit -m "feat(ai): AiProviderResolver with BYOK-first, opt-out, and daily cap resolution"
```

---

### Task 4: HTTP contract — controllers and frontend error surfacing

**Files:**
- Modify: `app/Http/Controllers/AiController.php`
- Modify: `app/Http/Controllers/AdminController.php`
- Modify: `resources/js/Pages/Ai/Index.vue`
- Test: `tests/Feature/ManagedAiTest.php` (create), extend `tests/Feature/AiChatTest.php`

**Interfaces:**
- Consumes: `AiProviderResolver::resolveWithReason()`, `remainingToday()`, `managedAvailable()`, `managedDisabled()` (Task 3); `AiService::source()` (Task 2).
- Produces:
  - `AiController::index` payload gains `'managed' => ['available' => bool, 'disabled' => bool, 'remaining_today' => int, 'cap' => int]` (cap from `config('ai.managed.daily_request_cap')`; `remaining_today` 0 and `available` false when managed unavailable).
  - chat: reason `cap_reached` → `abort(429, 'Managed AI quota reached for today — add your own provider in Settings to keep going.')`; `managed_disabled` → `abort(422, 'Managed AI is disabled for this workspace. Configure your own provider in Settings.');` `not_configured` → existing `abort(422, 'AI is not configured yet.')`.
  - analyze: same reasons but JSON: `cap_reached` → `['error' => <quota message>]` with status 429; others `['error' => <message>]` with 422.
  - `logUsage` tags rows with `$service->source()`.
  - `AdminController::aiSettingsProps()` gains `'managed_disabled' => (bool) ($aiSettings?->managed_disabled ?? false)` and `'managed_available' => (new AiProviderResolver)->managedAvailable()`.

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/ManagedAiTest.php`:

```php
<?php

namespace Tests\Feature;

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
        $this->assertSame(1, AiUsageLog::where('organization_id', $organization->id)->where('source', 'managed')->count());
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

    public function test_byok_usage_rows_are_tagged_byok(): void
    {
        Http::fake(['*' => Http::response("data: {\"choices\":[{\"delta\":{\"content\":\"Yo\"}}]}\n\n", 200)]);
        $organization = Organization::factory()->create();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'api_key' => 'sk-secret', 'is_enabled' => true]);

        $this->actingAs($this->user($organization))
            ->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'hi']]]);

        $this->assertSame('byok', AiUsageLog::where('organization_id', $organization->id)->latest('id')->first()->source);
    }
}
```

Append to `tests/Feature/AiChatTest.php` — mid-session cap exhaustion returns 429 even though page load said available (cap hit after load):

```php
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
```

(Reuse the file's own `$this->user($organization)` helper — it already has one.)

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=ManagedAiTest --compact`
Expected: FAIL (no `managed` payload key; chat still 422 with no BYOK)

- [ ] **Step 3: Implement controller changes**

In `AiController`:
- Add `use App\Services\Ai\AiProviderResolver;` and a private helper `private function resolved(): \App\Services\Ai\ResolvedAiProvider { return (new AiProviderResolver)->resolveWithReason(); }`.
- `chat()`: replace `abort_unless($service->isConfigured(), 422, ...)` with reason matching per the Interfaces block (`match ($resolved->reason) { 'cap_reached' => abort(429, ...), 'managed_disabled' => abort(422, ...), 'not_configured' => abort(422, 'AI is not configured yet.'), default => null }`), then proceed with `$resolved->service`. Keep `ensureWithinRateLimit()` before resolution (unchanged order: rate limit first is fine either way — pick rate-limit first, matching current code shape).
- `analyze()`: resolve first; on reason, return the JSON error per the Interfaces block; on success run `$service->analyze()` (existing try/catch stays for provider errors).
- `test()`: resolve; if reason, `back()->with('error', <reason message per the same texts>)`; else `$service->testConnection()` (message the user that managed was tested is optional — log tags source).
- `logUsage()`: add the source: `AiUsageLog::record($kind, $status, $ms, $error, $service->model(), $service->source())`.
- `index()`: add the `managed` payload key per the Interfaces block (use `(new AiProviderResolver)->remainingToday(Organization::currentId())` guarded when managed unavailable).
- `usage()`: add `'by_source' => ['managed' => managed count, 'byok' => byok count]` to the JSON.

In `AdminController::aiSettingsProps()`: add the two keys per the Interfaces block.

- [ ] **Step 4: Frontend — surface server messages in `Ai/Index.vue`**

In the `send()` function, replace:

```js
        if (!response.ok) {
            throw new Error(response.status === 422 ? 'AI is not configured yet.' : 'The copilot request failed.');
        }
```

with reading the body's message when present:

```js
        if (!response.ok) {
            let message = 'The copilot request failed.';
            try {
                const body = await response.json();
                message = body.message ?? body.error ?? message;
            } catch {
                // non-JSON error body: keep the generic message
            }
            throw new Error(message);
        }
```

Laravel `abort(429, 'msg')` renders an HTML error page, so also switch the aborts in `chat()` to JSON-friendly responses: `return response()->json(['message' => ...], 429);` instead of `abort(...)` (same for 422s in `chat()`), so the frontend always gets parseable JSON. `analyze()` already returns JSON.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test --filter=ManagedAiTest --compact && php artisan test --filter=AiChatTest --compact`
Expected: PASS (note: existing AiChatTest 422 test still passes because unconfigured returns JSON 422 with the same status)

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/AiController.php app/Http/Controllers/AdminController.php resources/js/Pages/Ai/Index.vue tests/Feature/ManagedAiTest.php tests/Feature/AiChatTest.php
git commit -m "feat(ai): managed AI HTTP contract with 429 quota responses and quota payload"
```

---

### Task 5: Background consumers route through the resolver

**Files:**
- Modify: `app/Console/Commands/GenerateAiDigest.php`
- Modify: `app/Console/Commands/DashboardCurateCommand.php`
- Modify: `app/Console/Commands/TestAiConnection.php`
- Modify: `app/Services/Dashboard/DashboardGenerator.php`
- Modify: `app/Console/Commands/AiUsageReport.php`
- Test: extend `tests/Feature/AiDigestCommandTest.php`

**Interfaces:**
- Consumes: `AiProviderResolver::resolve()`, `managedDisabled()`, `AiService::source()` (Tasks 2–3).
- Produces: digest generation for orgs with either BYOK or managed-under-cap; all usage rows tagged with the resolved source; `ai:usage` report lines include per-source counts, e.g. `"{name}: {total} requests, {errors} error(s), {rate}% success (managed {m}, byok {b}) (last {days} days)"`.

- [ ] **Step 1: Write the failing test**

Append to `tests/Feature/AiDigestCommandTest.php` (adapt to its existing helpers for users/orgs):

```php
    public function test_digest_generated_for_org_without_byok_when_managed_available(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token-secret',
        ]);

        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'Managed digest']]]], 200)]);

        $organization = Organization::factory()->create();

        $this->artisan('ai:digest', ['--organization' => $organization->id])
            ->assertSuccessful();

        $this->assertDatabaseHas('ai_usage_logs', [
            'organization_id' => $organization->id,
            'kind' => 'digest',
            'source' => 'managed',
        ]);
    }

    public function test_digest_skips_opted_out_org_without_byok(): void
    {
        config([
            'ai.managed.enabled' => true,
            'ai.managed.account_id' => 'acct123',
            'ai.managed.api_token' => 'cf-token-secret',
        ]);

        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'x']]]], 200)]);

        $organization = Organization::factory()->create();
        AiSetting::factory()->create(['organization_id' => $organization->id, 'managed_disabled' => true]);

        $this->artisan('ai:digest', ['--organization' => $organization->id])
            ->assertSuccessful();

        Http::assertNothingSent();
    }
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AiDigestCommandTest --compact`
Expected: FAIL (digest loop only visits orgs with enabled AiSetting rows)

- [ ] **Step 3: Implement**

`GenerateAiDigest`: replace the `AiSetting` query loop with `Organization::query()->when(...org option...)->get()`; for each org use `(new AiProviderResolver)->resolve($org->id)`; skip when null (silent, as today); log with `AiUsageLog::recordFor($org->id, 'digest', ..., $service->model(), $service->source())`.

`DashboardCurateCommand` + `DashboardGenerator::maybeCurate()`: swap `AiService::forOrganization($id)->isConfigured()` for `(new AiProviderResolver)->resolve($id) !== null` before dispatching the curator.

`TestAiConnection`: resolve via the resolver; when null, print the reason-appropriate message ('not_configured' → existing "No AI settings found" text, 'cap_reached' → quota text, 'managed_disabled' → disabled text); when resolved, run `testConnection()` and mention the source in the success line ("via managed AI" / "via custom provider").

`AiUsageReport`: add the per-source counts to each line via two extra scoped `clone` counts on `source`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --filter=AiDigestCommandTest --compact && php artisan test --filter=AiUsageCommandTest --compact && php artisan test --filter=AiTestCommandTest --compact && php artisan test --filter=DashboardCurateButtonTest --compact`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Console/Commands/GenerateAiDigest.php app/Console/Commands/DashboardCurateCommand.php app/Console/Commands/TestAiConnection.php app/Services/Dashboard/DashboardGenerator.php app/Console/Commands/AiUsageReport.php tests/Feature/AiDigestCommandTest.php
git commit -m "feat(ai): all background AI consumers resolve via AiProviderResolver"
```

---

### Task 6: UI — quota display and the managed opt-out switch

**Files:**
- Modify: `resources/js/Pages/Ai/Index.vue`
- Modify: `resources/js/Pages/Profile/Edit.vue` (admin tab AI card)
- Test: `tests/Feature/AiSettingsControllerTest.php` (extend)

**Interfaces:**
- Consumes: `managed` payload key (Task 4), `aiSettings.managed_disabled` / `aiSettings.managed_available` props (Task 4), existing `Switch` component (`@/Components/Ui/switch`), `useForm` pattern already in `Edit.vue`.
- Produces: quota line on the AI page ("Managed AI: N / cap left today") when `managed.available`; opt-out switch in the admin AI card bound to `aiForm.managed_disabled`, persisted through the existing `ai.settings.update` PUT route.

- [ ] **Step 1: Write the failing test**

Append to `tests/Feature/AiSettingsControllerTest.php` (follow its existing acting-as-admin pattern):

```php
    public function test_managed_disabled_persists_and_appears_in_props(): void
    {
        // acting as an admin user per this file's existing helper
        $this->actingAs($this->adminUser())
            ->put(route('ai.settings.update'), ['managed_disabled' => true])
            ->assertRedirect();

        $this->assertDatabaseHas('ai_settings', ['managed_disabled' => true]);
    }
```

(Reuse this file's admin-creation helper — read the file first and match how it builds its admin user.)

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --filter=AiSettingsControllerTest --compact`
Expected: FAIL (route works but flag not asserted — the flag does persist from Task 1's request rule; the failure is that the payload props/UI wiring is missing — if the assertion alone passes because Task 1 already made it persist, strengthen the test to also `assertInertia` on the profile page containing `aiSettings.managed_disabled` true, then the failure shows)

- [ ] **Step 3: Implement the switch in `Profile/Edit.vue`**

In the admin tab AI card: add `managed_disabled: false` to the `aiForm` initial shape (from `props.aiSettings?.managed_disabled ?? false`), a labeled `Switch` ("Use managed AI (no API key required)") below the existing fields, shown only when `props.aiSettings?.managed_available`, with a helper line "Turn off to keep all workspace data away from Cloudflare-managed AI." Existing submit handler persists it (the form already posts the whole `aiForm`).

In `Ai/Index.vue`: add `managed: { type: Object, default: null }` prop; when `props.managed?.available`, render a status line in the chat panel header area: `Managed AI: {{ managed.remaining_today }} / {{ managed.cap }} requests left today`; when `managed?.disabled`, render "Managed AI is disabled for this workspace"; keep the existing unconfigured empty state only for the `not_configured` case (`!configured && !managed?.available`).

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --filter=AiSettingsControllerTest --compact && npm run build`
Expected: tests PASS; build completes without errors

- [ ] **Step 5: Commit**

```bash
git add resources/js/Pages/Ai/Index.vue resources/js/Pages/Profile/Edit.vue tests/Feature/AiSettingsControllerTest.php
git commit -m "feat(ai): managed AI quota display and org opt-out switch"
```

---

### Task 7: Full verification

- [ ] **Step 1: Run the full backend suite**

Run: `php artisan test --compact`
Expected: PASS (all suites; fix any regressions from the resolver swap before proceeding — likely candidates: `AiServiceTest`, `DashboardGeneratorTest`, `AiUsageEndpointTest`)

- [ ] **Step 2: Run the frontend tests and build**

Run: `npm test && npm run build`
Expected: PASS; production build completes

- [ ] **Step 3: Format**

Run: `vendor/bin/pint --dirty --format agent`
Expected: no pending fixes

- [ ] **Step 4: Commit anything remaining**

```bash
git add -A
git commit -m "chore(ai): managed AI verification pass"
```
