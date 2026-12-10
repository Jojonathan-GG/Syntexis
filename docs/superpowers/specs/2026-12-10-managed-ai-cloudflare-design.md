# Managed AI via Cloudflare Workers AI — Design

**Date:** 2026-12-10
**Status:** Approved (approach picked in conversation; this doc records it)

## Intent & why

Syntexis's AI features (copilot chat, one-shot analysis, dashboard curation)
today require every organization to supply its own OpenAI-compatible API key
(BYOK), stored encrypted in `ai_settings`. This creates a setup wall: AI is
dead on arrival until an admin finds a provider, creates a key, and pastes it
in.

This feature adds **Managed AI**: the platform ships with working AI out of
the box, powered by Cloudflare Workers AI (the free tier, metered in
"Neurons", roughly 10k Neurons/day per account). The Cloudflare credentials
live in server-side env vars, controlled by the operator — end users and org
admins never see or enter a key. BYOK remains, unchanged, as the escape hatch
for orgs that need more than the managed allowance or want their own provider.

## Goals

- Zero-config AI: a fresh org gets working copilot, analysis and curation
  with no settings entered anywhere.
- Hard daily cap per organization on managed-AI requests, so one busy org
  cannot starve the shared free-tier pool.
- BYOK always wins when present and enabled; managed AI is the fallback.
- Provider-agnostic at the service layer: managed mode is just another
  OpenAI-compatible endpoint (Workers AI's `/ai/v1/chat/completions`), so the
  existing `AiService` client keeps working nearly unchanged.
- Streaming chat, tool-calling loop, and JSON calls all keep working.

## Non-goals

- No per-request Neuron metering (Workers AI doesn't return Neuron counts in
  a simple way; the cap is per *request*, which is a good enough proxy and
  matches the existing rate-limit philosophy).
- No billing/upgrade path for managed quota (a plan-gated tier was
  considered and deferred; the cap + BYOK escape hatch covers the need).
- No multi-region or model-choice UI for managed mode; the operator picks the
  model via env var.
- Removing the existing BYOK admin/profile UI.

## Anti-goals (what would make this a failure)

- Silently falling back to managed AI *after* an org explicitly configured
  BYOK and that key breaks — errors must surface, not mask.
- Leaking the platform's Cloudflare token into any Inertia payload, log, or
  error message.
- Making an org's AI stop working entirely at cap with no message explaining
  why or what to do instead.

## Constraints

- Cloudflare Workers AI free tier: ~10k Neurons/day per account, shared
  across all orgs on the instance. Tool-calling chat can take several LLM
  round-trips per user action, so per-request caps must be conservative.
- Workers AI OpenAI-compatible endpoint requires `Authorization: Bearer <API
  token>` with an account-scoped token and `CF_ACCOUNT_ID`-scoped URL:
  `https://api.cloudflare.com/client/v4/accounts/{account_id}/ai/v1`.
- Existing per-minute rate limit (`config/ai.php`) keeps applying to both
  modes.
- The app is multi-tenant; everything is org-scoped via `BelongsToOrganization`.

## Approaches considered

1. **Managed as automatic fallback (chosen)** — resolve AI per org: use the
   org's own enabled `AiSetting` if present; otherwise fall back to managed
   AI, gated by the daily cap. No setup UI needed; quota surfaces in the AI
   page. Zero-config by default, BYOK wins when present.
2. **Managed as explicit admin toggle** — Admin console gains a
   "provider mode: Managed / Custom" choice. Rejected: forces every org
   through a setup decision, defeating the no-key goal, and adds UI surface.
3. **Managed replaces BYOK** — remove the key UI entirely. Rejected: kills
   the escape hatch for when the shared pool runs dry; orgs with compliance
   needs (their own provider) lose the option.

## Design

### Configuration (env-driven, operator-controlled)

`config/ai.php` gains a `managed` block:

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

Managed mode is available iff `enabled` && all of account_id, api_token, model
are filled. Credentials never enter Inertia props, logs, or exceptions.

### Resolution order (the one place this logic lives)

New class `App\Services\Ai\ManagedAiProvider` (a small resolver) implements
the existing `AiDashboardCuratorAiResolver` seam and is also used by
controllers, commands and jobs — **all** AI consumers route through it, not
just the curator, so copilot, analysis, digest and curation are all
zero-config. Resolution order:

1. Org's own `AiSetting` exists, `is_enabled`, and has key/base/model → use
   it (BYOK). No cap, no fallback: if its calls fail, errors surface as today.
2. Org's `AiSetting` exists with `managed_disabled = true` → not configured;
   the UI says managed AI is disabled for this workspace.
3. Managed mode is available **and** today's managed usage for this org is
   under cap → use managed AI.
4. Else → not configured. UI shows the existing "AI is not configured" state,
   extended with a quota-reached message when cap exhaustion is the reason.

`DashboardGenerator`, `GenerateAiDigest`, `DashboardCurateCommand` and
`TestAiConnection` switch from resolving `AiService` directly to the shared
resolver. `TestAiConnection` tests whichever source resolves (managed or
BYOK) and reports which one it tested.

Cap accounting: one cap unit = one `run()`/`runForJson()` invocation (one
`ai_usage_logs` row — a user message, analysis, or curation run), not one per
provider round-trip inside the tool-calling loop; the 25/day default already
prices in the 2–5× loop multiplier. Add a nullable `source` string column
(`'byok'` / `'managed'`) to the table; count today's rows where
`source = 'managed'` and `organization_id = <org>`, **including** error rows,
since failed calls can still burn Neurons. Cap check happens *before*
dispatching the request; the log row is written after, so the cap is
approximate under concurrency (acceptable slack for a free-tier pool). The
cap window is one calendar day in the app timezone.

### Org opt-out

Organizations can refuse managed AI so their data never goes to Cloudflare:
`ai_settings` gains a `managed_disabled` boolean (default `false`). Settings
→ AI gains a "Managed AI" switch (visible only when managed mode is
available server-side). Resolution treats an existing `AiSetting` with
`managed_disabled = true` as an explicit opt-out: no managed fallback; the
AI page shows "Managed AI is disabled for this workspace" and AI works only
if the org configures BYOK. An org with *no* `AiSetting` row gets managed AI
by default (opt-in implicit, opt-out explicit).

Background consumers (dashboard curator job, digest command) respect the
switch like everything else and simply no-op for opted-out orgs without
BYOK. They consume managed quota like any other consumer — no priority
tiers between interactive and background usage.

### AiService changes

`AiService` grows a named constructor / second settings source for managed
mode: when serving managed mode it uses the Cloudflare base URL, token and
model from config, and marks itself as the managed source so usage logging
tags `source = 'managed'`. `isConfigured()` semantics stay as-is for BYOK;
managed availability is checked by the resolver. The existing
`SafeAiBaseUrl` check stays (the CF endpoint is public HTTPS, so it passes).

### Usage logging & quota surface

- `AiUsageLog::recordFor` gains an optional `?string $source = null`
  parameter; `AiService::run()`/`runForJson()` callers already log via
  controllers — the service exposes which source it used
  (`->source(): ?string`) so controllers tag rows correctly without each
  caller guessing.
- Request-time cap failure returns **429** (distinct from 422 unconfigured)
  with the message "Managed AI quota reached for today — add your own
  provider in Settings to keep going." The frontend surfaces server-provided
  error messages instead of hardcoding them, so mid-session cap exhaustion
  (after page load) still explains itself. 429 remains the per-minute rate
  limiter's status too; the message body distinguishes them.
- `AiController::index` payload gains `managed`: `{ available: bool,
  disabled: bool, remaining_today: int, cap: int }` so the copilot panel can
  show "Managed AI: 18 / 25 requests left today" and, at cap, the quota
  message above.
- Admin usage report (`ai:usage-report`) gains a per-source breakdown column.

### UI changes (minimal)

- AI page (`resources/js/Pages/Ai/Index.vue`): replace the blanket
  "admin needs to add a provider" empty state with managed-mode awareness —
  if managed is available, show quota remaining; only show the BYOK prompt
  when managed is unavailable AND unconfigured. At cap, show the quota message
  with a link to Settings → AI. Add the "Managed AI" on/off switch (Settings
  → AI) for the org opt-out; profile-level AI settings card gets the same
  switch if it renders for org admins.
- Migration: add `managed_disabled` boolean to `ai_settings`, `source` string
  to `ai_usage_logs`.
- Admin page: note in the AI card that managed AI is active when no key is
  set (read-only status line, no new form fields).

### What's left to the builder

- Exact Workers AI model id validation (confirm the default model is
  available on the account's plan; make it env-overridable).
- Streamed calls through the CF endpoint (SSE shape matches OpenAI; verify
  tool-call deltas parse — the existing parser should handle them).
- Where to surface `remaining_today` in the copilot chat panel specifically
  (the AI Index payload reaches it; exact placement is a UI call).
- Factory/state updates for tests covering both sources in `ai_usage_logs`.

### Testing

- Feature tests: fallback order (BYOK wins; managed used when no BYOK;
  cap blocks managed; BYOK unaffected by cap; `managed_disabled` opts out
  even with managed available), quota payload shape, 429 contract, source
  tagging on usage logs, background consumers respecting the opt-out.
- No new external HTTP in tests: mock/queue HTTP responses for the CF
  endpoint like existing AI tests do.

## Notes for review

- Neuron math: 25 requests/day/org default is chosen conservatively for a
  small number of orgs per instance; operator can raise via env. Tool-calling
  loops mean one user message can be 2–5 requests, so the cap counts
  *provider requests*, not user messages.
