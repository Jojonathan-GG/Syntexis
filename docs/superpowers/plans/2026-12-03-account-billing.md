# Account & Billing Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn Profile into a real account center (identity, appearance, security/sessions, notifications) and add an admin-only Billing surface backed by Stripe test mode via Cashier, with server-enforced hard plan limits.

**Architecture:** `PlanService` is the single authority for plan resolution, limits and quotas, reading `config/plans.php`; Stripe (Cashier on `Organization`) is the source of truth for paid plans with `organizations.plan` as its denormalised cache, repaired by a reconcile command. Enforcement lives in controllers and the `RunPipeline` job — never only in Vue. Profile gains sessions/notification/appearance management over existing tables.

**Tech Stack:** Laravel 13, Cashier 15 (`laravel/cashier`), Stripe test mode, Inertia v2 + Vue 3.5, Ledger tokens + registry primitives, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-03-account-billing-design.md` — executors read both documents.

## Global Constraints

- **Approved dependency add:** `laravel/cashier` only. Nothing else enters `composer.json` or `package.json`.
- **Stripe keys are test-mode only**, in `.env` (gitignored): `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_PRO`, `STRIPE_PRICE_SCALE`. Missing keys must degrade (billing UI shows "not configured"), never crash.
- **Plans** (`config/plans.php`): `free` (no Stripe price), `pro` → `$29/mo`, `scale` → `$99/mo`, `internal` (unlimited, no price). Limits (free/pro/scale): connections `2/25/null`, pipelines `1/10/null`, records `10000/500000/null`, runs per month `20/500/null`. `null` = unlimited.
- **Hard blocks server-side** at: `ConnectionController@store`, `PipelineController@store`, `PipelineController@run`, and the records cap inside `RunPipeline`. The UI mirrors but never gates.
- **Billing is admin-only**: `billing.index`, `billing.checkout`, `billing.swap`, `billing.portal` require `role === 'admin'` (middleware). Nav item renders only for admins. `admin.index` gains the same gate.
- **First registered user of an organization becomes `admin`**; registration writes `plan: 'free'`, `brand_color: '#D6462F'`, `role: 'admin'` for the founder.
- **Legacy plans** (`starter`/`growth`/`enterprise`) backfill to `free`; unknown plan keys resolve as `free`, never throw.
- **Plan change paths:** no active subscription → Stripe Checkout (subscription mode); active subscription → Cashier `swap()` on the existing subscription, never a second Checkout. Portal owns payment method + cancellation.
- **Theme** stays Light/Dark on the `syntexis-theme` localStorage key; no "System" option.
- **Avatar swatches** (Ledger-adjacent, exactly): `#D6462F` (default), `#1F8A5B`, `#C98A18`, `#783CA0`, `#14161A`, `#2563EB`. Org `brand_color` default/backfill: `#D6462F`.
- **Notifications** ship only live switches: `run_failures`, `weekly_digest`, stored at `users.settings->notifications`; no alerts switch.
- **Deletion with subscription:** deleting the sole member of an org with an active subscription cancels the subscription first.
- **GATE-A:** `npm.cmd run build` — expect `✓ built in`, no unresolved imports.
- **GATE-B:** `php artisan test --compact` — expect all test files green (54 baseline + new).
- **GATE-C:** `php vendor/bin/pint --dirty --format agent` — only when PHP files changed.
- **Commit convention:** every commit message ends with `Co-authored-by: CommandCodeBot <noreply@commandcode.ai>` via HEREDOC. Each task's final step is its own commit.
- PHP is not on PATH by default: prepend `C:\Users\Dino\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe` to PATH. Use `npm.cmd` on this machine. Do not run GATE-A and GATE-B in parallel (Vite manifest race).

## Review Focus

1. **A viewer poking at billing URLs directly** (`/billing`, POST `billing.checkout`) — must get 403, not the page. Pinned by Task 5 Step 1.
2. **An org with a legacy `plan` value (`starter`) or an unknown key** — must resolve as Free limits, never throw. Pinned by Task 3 Step 1.
3. **Pro org clicking "Switch to Scale" twice fast** — swap must not create a second subscription. Pinned by Task 6 Step 3 (subscription-count assertion).
4. **Sole-member deletion with an active subscription** — subscription must be cancelled, reconcile must not resurrect the org. Pinned by Task 8 Step 4.
5. **Run quota exhaustion mid-month** — the 21st run on Free must fail the quota check before dispatch, not mid-job. Pinned by Task 4 Step 3.

---

### Task 1: Cashier install and Stripe columns on organizations

**Files:**
- Modify: `composer.json` (`laravel/cashier`), `composer.lock`
- Create: Cashier migrations (published, retargeted to `organizations`)
- Modify: `.env.example` (Stripe keys documented), `config/services.php` is not used (Cashier reads `.env` directly)

**Interfaces:**
- Produces: `Organization` gains `use Cashier\Billable` trait with `stripe_id`, `pm_type`, `pm_last_four`, `trial_ends_at` columns. `StripeFeature` helpers available to later tasks. No behavior change yet.

- [ ] **Step 1: Baseline.** Run GATE-B. If red, stop.
- [ ] **Step 2: Install Cashier.** `php /c/tmp/composer.phar require laravel/cashier --no-interaction`. Confirm `stripe/stripe-php` arrived transitively and `composer.json` gained exactly one package.
- [ ] **Step 3: Publish and retarget migrations.** `php artisan vendor:publish --tag=cashier-migrations`; edit the published migration's table operations from `users` to `organizations` (columns land on `organizations`, dropping checks likewise). Verify with `php artisan migrate` on the dev SQLite DB, then GATE-B.
- [ ] **Step 4: Make Organization billable.** Add the `Billable` trait to `App\Models\Organization`.
- [ ] **Step 5: Document env keys.** Append to `.env.example` with empty values and a comment: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_PRO`, `STRIPE_PRICE_SCALE`.
- [ ] **Step 6: Verify.** GATE-B green. Commit `Add Cashier and Stripe columns to organizations`.

### Task 2: plans config and PlanService

**Files:**
- Create: `config/plans.php`, `app/Services/PlanService.php`, `app/Exceptions/PlanLimitReachedException.php`
- Test: `tests/Unit/PlanServiceTest.php`

**Interfaces:**
- Produces: `PlanService::current(): string` (plan key of `Organization::current()`; active Cashier subscription's price → plan mapping; `internal` respected; anything unknown/legacy → `free`); `PlanService::limits(string $plan): array` (from config, shape: `['connections' => ?int, 'pipelines' => ?int, 'records' => ?int, 'runs_per_month' => ?int]`); `PlanService::usage(): array` (`['connections' => int, 'pipelines' => int, 'records' => int, 'runs_this_month' => int]`); `PlanService::assertCanAdd(string $resource): void` (throws `PlanLimitReachedException` with message naming the plan and limit); `PlanService::assertCanRun(): void` (same for `runs_per_month`); `PlanService::billingConfigured(): bool` (all four Stripe env vars non-empty).
- Consumes: Task 1's Billable `Organization`.

- [ ] **Step 1: Write failing tests** in `tests/Unit/PlanServiceTest.php` (RefreshDatabase): (a) org with plan `starter` and no subscription → `current()` is `free` and limits are the free row; (b) org plan `nonsense` → `free`, no throw; (c) org with `internal` → limits all `null` and `assertCanAdd('connections')` does not throw; (d) free org with 2 connections → `assertCanAdd('connections')` throws `PlanLimitReachedException`; (e) `billingConfigured()` false when env vars empty. Use factories; for (d) create connections via `ConnectionFactory` on the current org and set the session organization id the way `Organization::currentId()` reads it.
- [ ] **Step 2: Run.** `php artisan test --filter=PlanServiceTest`. Expected: FAIL (class missing).
- [ ] **Step 3: Implement** `config/plans.php` with the exact values in Global Constraints and `PlanService` per Interfaces. Subscription→plan mapping: read the org's active subscription's `stripe_price`, match against `STRIPE_PRICE_PRO`/`STRIPE_PRICE_SCALE`; no subscription → `organizations.plan` column (legacy values mapped to `free`).
- [ ] **Step 4: Run.** Expected: PASS. GATE-C.
- [ ] **Step 5: Commit** `Add plans config and PlanService`.

### Task 3: Legacy plan backfill and registration defaults

**Files:**
- Create: `database/migrations/xxxx_backfill_legacy_plan_values.php`
- Modify: `app/Http/Controllers/Auth/RegisteredUserController.php`, `database/factories/OrganizationFactory.php`, `database/factories/UserFactory.php`
- Test: extend `tests/Feature/SyntexisMvpTest.php` registration test + new `tests/Feature/RegistrationRolesTest.php`

**Interfaces:**
- Consumes: nothing new.
- Produces: registration → first user of a new org gets `role: 'admin'`, org gets `plan: 'free'`, `brand_color: '#D6462F'`; user `avatar_color` default `#D6462F` (migration also backfills users/orgs still on `#6366f1`); factories no longer emit legacy plan values (org factory `plan: 'free'` + a `state` for `internal`).

- [ ] **Step 1: Write failing tests.** `RegistrationRolesTest`: (a) registering creates org with `plan: 'free'`, `brand_color: '#D6462F'` and the user with `role: 'admin'`; (b) existing rows with `starter`/`growth`/`enterprise` and `#6366f1` are backfilled (insert legacy rows directly, run `php artisan migrate` semantics via the migration in-memory using `RefreshDatabase` — assert post-migration state in a separate test that runs the migration manually against a seeded legacy row).
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** migration (backfill `plan in (starter,growth,enterprise) → free`; defaults on both tables; backfill `avatar_color`/`brand_color` `#6366f1` → `#D6462F`) and registration/factory changes per Interfaces.
- [ ] **Step 4: Run.** Expected: PASS. GATE-B (registration test in SyntexisMvpTest must still pass — update its `plan` expectation from starter-era assertions if any), GATE-C.
- [ ] **Step 5: Commit** `Backfill legacy plans and make founders admins`.

### Task 4: Server-side enforcement (hard blocks)

**Files:**
- Modify: `app/Http/Controllers/ConnectionController.php` (`store`), `app/Http/Controllers/PipelineController.php` (`store`, `run`), `app/Jobs/RunPipeline.php` (records cap)
- Test: `tests/Feature/PlanLimitTest.php`

**Interfaces:**
- Consumes: Task 2's `assertCanAdd`/`assertCanRun`/`PlanLimitReachedException`.
- Produces: at-cap requests redirect back with `error` flash naming the upgrade; `RunPipeline` marks the run failed with a quota alert when the records cap would be exceeded (rows already written stay).

- [ ] **Step 1: Write failing tests** in `tests/Feature/PlanLimitTest.php`: (a) free org at 2 connections → POST `/connections` redirects with `error` containing "Upgrade"; (b) same for pipelines at 1; (c) free org with `runs_per_month` exhausted (create 20 `PipelineRun` rows this month) → POST `pipelines.run` redirects with quota error **and no job dispatched** (`Queue::fake()` + `assertNothingPushed`); (d) internal org → same three requests succeed.
- [ ] **Step 2: Run.** Expected: FAIL (no enforcement yet).
- [ ] **Step 3: Implement.** Controllers catch `PlanLimitReachedException` → `back()->with('error', $e->getMessage())`; `PipelineController@run` checks quota before `RunPipeline::dispatch`. In `RunPipeline::handle`, before writing records: if `usage()['records'] + batch > limit`, mark the run `failed` with description "Plan record limit reached", create an Alert (`AlertFactory` shape), and return — never write past the cap.
- [ ] **Step 4: Run.** Expected: PASS. GATE-B, GATE-C.
- [ ] **Step 5: Commit** `Enforce plan limits server-side with hard blocks`.

### Task 5: Admin gate and billing routes

**Files:**
- Create: `app/Http/Middleware/EnsureAdmin.php`
- Modify: `bootstrap/app.php` (alias `admin`), `routes/web.php` (billing routes + `admin.index` gate), `app/Http/Middleware/HandleInertiaRequests.php` (nav item conditional)
- Test: `tests/Feature/BillingAuthorizationTest.php`

**Interfaces:**
- Consumes: `users.role` (Task 3 makes founders admins).
- Produces: routes `billing.index` (GET), `billing.checkout` (POST, `plan` in `pro|scale`), `billing.swap` (POST, `plan` in `pro|scale`), `billing.portal` (GET) — all behind `auth` + `admin`; `admin.index` behind `auth` + `admin`; `navigation()` includes `['label' => 'Billing', 'route' => 'billing.index', 'icon' => 'card']` only when the user's role is `admin`.

- [ ] **Step 1: Write failing tests.** (a) viewer GET `/billing` → 403; (b) viewer POST `billing.checkout` → 403; (c) admin GET `/billing` → 200 Inertia `Billing/Index`; (d) viewer GET `/admin` → 403; (e) `navigation()` (via Inertia props on any page) contains Billing for an admin and does not for a viewer.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** `EnsureAdmin` middleware (403 abort when `! $request->user()?->isAdmin()`), alias + route wiring, nav condition. `BillingController@index` can render a stub page (`resources/js/Pages/Billing/Index.vue` — PageHeader + "Coming together" EmptyState) so the 200 assertion holds before Task 6 fills it.
- [ ] **Step 4: Run.** Expected: PASS. GATE-A (stub page builds), GATE-B, GATE-C.
- [ ] **Step 5: Commit** `Gate billing and admin routes to admins`.

### Task 6: Stripe checkout, swap, portal, webhook

**Files:**
- Modify: `app/Http/Controllers/BillingController.php` (checkout/swap/portal), `routes/web.php` (webhook, CSRF-exempt), `app/Providers/AppServiceProvider.php` or a new `app/Http/Controllers/StripeWebhookController.php`
- Create: `app/Console/Commands/BillingReconcile.php`, `app/Support/PlanMapper.php` (price id ↔ plan key helper used by controller + webhook + reconcile)
- Test: `tests/Feature/BillingCheckoutTest.php`

**Interfaces:**
- Consumes: Task 2 `PlanService::billingConfigured()`, `PlanMapper`; Task 1 Billable org.
- Produces: `checkout(plan)`: no active subscription → Cashier `newSubscription($priceId)` Checkout session redirect; with active subscription → 403 (swap route handles changes). `swap(plan)`: active subscription required, `subscription()->swap($priceId)`. `portal()`: `redirectToBillingPortal`. Webhook (`POST /stripe/webhook`, Cashier `WebhookController`): on subscription created/updated/deleted → update `organizations.plan` via `PlanMapper`, `AuditService::record('billing.plan_changed', ...)`. `billing:reconcile`: for each org with `stripe_id`, recompute plan from the Stripe subscription state and repair `organizations.plan` when drifted.

- [ ] **Step 1: Write failing tests** (`BillingCheckoutTest`, Stripe-less via Cashier conventions + `Http::fake` where needed): (a) admin on free org POST `billing.checkout` with `plan=pro` → redirect to a Stripe Checkout URL (assert Cashier call mocked/`Http::fake`d); (b) admin with an active subscription POST `billing.checkout` → 403; POST `billing.swap` with `plan=scale` → subscription price changed, **exactly one subscription** remains on the org; (c) admin GET `billing.portal` → portal redirect; (d) webhook payload with a test secret updates `organizations.plan` to `scale` and writes an audit row; (e) reconcile command repairs a drifted org (plan column `free`, Stripe state says `pro` → column becomes `pro`) — use Cashier test fixtures or `stripe` service fakes per Cashier's testing docs; (f) `billingConfigured()` false → checkout/swap/portal redirect back with "Billing is not configured" error instead of throwing.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** controller methods, `PlanMapper`, webhook controller (extend Cashier's, wire route outside `web` CSRF with the webhook secret), and the reconcile command per Interfaces. Follow Cashier's docs via search-docs for the exact 13-compatible API before writing code.
- [ ] **Step 4: Run.** Expected: PASS. GATE-B, GATE-C.
- [ ] **Step 5: Commit** `Wire Stripe checkout, swap, portal and webhook`.

### Task 7: Billing page UI

**Files:**
- Modify: `resources/js/Pages/Billing/Index.vue` (replace stub), `resources/js/Components/Ui/Icon.vue` (add `card` → `CreditCard` if absent)
- Test: GATE-B (existing), build gate

**Interfaces:**
- Consumes: Tasks 2/5/6 — server passes `plan` (key), `planLabel`, `limits`, `usage`, `billingConfigured`, `invoices` (date, amount, status, pdf_url | []), `paymentMethod` (brand, last_four | null), `hasSubscription` (bool).
- Produces: complete Billing page; comparison-card buttons route per spec §7.4 button states (Upgrade → `billing.checkout`; Switch → `billing.swap`; subscribed + free → portal link; current → badge).

- [ ] **Step 1: Add `card` icon alias** if `Icon.vue` lacks it; confirm no collision.
- [ ] **Step 2: Build the page.** Sections per spec §7.4: current plan card with four usage meters (token-coloured bars: `--accent` <80%, `--warning` 80–99%, `--destructive` at cap; `null` limit renders "Unlimited" with no bar); plan comparison cards (Free/Pro/Scale) with feature lists from the server-passed config and the §7.4 button states; invoices table (EmptyState when none); payment method row with portal link. All surfaces token-based, no raw colour utilities; when `billingConfigured` is false, paid-plan buttons render a "Billing not configured" note instead.
- [ ] **Step 3: Verify.** GATE-A, GATE-B. Manual: `/billing` as admin, both themes, 375px — no horizontal scroll.
- [ ] **Step 4: Commit** `Build the Billing page on Ledger`.

### Task 8: Profile — appearance, avatar, notifications, sessions

**Files:**
- Modify: `resources/js/Pages/Profile/Edit.vue`, `resources/js/Pages/Profile/Partials/UpdateProfileInformationForm.vue` (avatar swatches), `app/Http/Controllers/ProfileController.php`, `app/Models/User.php` (`settings` cast + `wantsNotification(string $key): bool`)
- Create: `resources/js/Pages/Profile/Partials/AppearanceForm.vue`, `.../NotificationsForm.vue`, `.../SessionsSection.vue`, `app/Http/Requests/UpdateAppearanceRequest.php`, `app/Http/Requests/UpdateNotificationsRequest.php`
- Modify: `routes/web.php` (`profile.appearance` PATCH, `profile.avatar` PATCH, `profile.notifications` PATCH, `profile.sessions.destroy-others` DELETE)
- Test: `tests/Feature/ProfileAccountTest.php`

**Interfaces:**
- Consumes: registry `Switch`, `Card`, `Button`, `Dialog`; Ledger swatch list from Global Constraints; `users.settings` JSON column (add via migration in this task).
- Produces: PATCH `profile.appearance` `{ theme: 'light'|'dark' }` → persists to localStorage contract client-side (server stores nothing; route exists for future sync — assert 200 + no-op); PATCH `profile.avatar` `{ avatar_color: <hex from swatch list> }` → persists, validates against the swatch list; PATCH `profile.notifications` `{ run_failures: bool, weekly_digest: bool }` → `users.settings->notifications`; DELETE `profile.sessions.destroy-others` with `password` → invalidates all sessions for the user except the current one, 422 on wrong password. User model gains `wantsNotification(string $key): bool` (default false).

- [ ] **Step 1: Write failing tests** in `tests/Feature/ProfileAccountTest.php`: (a) PATCH avatar with a swatch hex persists; with an off-list hex → 422; (b) PATCH notifications persists JSON and `wantsNotification('run_failures')` flips; (c) DELETE sessions with correct password → other sessions gone, current kept; wrong password → 422 and sessions intact; (d) appearance PATCH returns 200 (contract only).
- [ ] **Step 2: Run.** Expected: FAIL (routes/columns missing).
- [ ] **Step 3: Implement** migration (`users.settings` nullable JSON), model cast + helper, requests, controller methods, routes, and the three Vue partials: AppearanceForm (Light/Dark cards writing `syntexis-theme` + toggling the `dark` class — same code path as AppShell's `toggleTheme`), avatar swatch row under the profile form (six swatches, check ring on selected, instant PATCH), NotificationsForm (two `Switch` rows with micro-labels), SessionsSection (table from server-passed `sessions` prop: agent-derived device label via a small regex helper in the controller — browser + platform, no new dependency; "This device" badge; sign-out-others Dialog with password field). Session rows: query `sessions` table by `user_id`, map `last_activity`, pass `current_session_id` to highlight.
- [ ] **Step 4: Run.** Expected: PASS. GATE-A, GATE-B, GATE-C.
- [ ] **Step 5: Manual check.** `/profile` both themes: swatch pick updates sidebar avatar instantly; theme card applies instantly; session table renders; 375px no overflow. Record results.
- [ ] **Step 6: Commit** `Deepen profile with appearance, notifications and sessions`.

### Task 9: Notifications — run-failure email and weekly digest

**Files:**
- Create: `app/Notifications/RunFailed.php`, `app/Notifications/WeeklyDigest.php`, `resources/views/mail/run-failed.blade.php`, `resources/views/mail/weekly-digest.blade.php`
- Modify: `app/Jobs/RunPipeline.php` (`failed()` hook), `routes/console.php` (schedule), `app/Models/Organization.php` (recipients helper)
- Test: `tests/Feature/NotificationEmailsTest.php`

**Interfaces:**
- Consumes: Task 8 `wantsNotification(string $key): bool`; `Mail::fake()` in tests.
- Produces: run failure → `Notification::send` to org users wanting `run_failures`; Sundays 18:00 → digest per org with activity (runs count, records added, alerts opened last 7 days); both quiet-Ledger blade emails.

- [ ] **Step 1: Write failing tests.** (a) failing a run (force the job to throw) sends exactly one `RunFailed` to the user who opted in and none to the user who opted out; (b) digest command with seeded activity sends one digest per active org, none to inactive orgs.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** notifications, blades, the `failed()` hook (query subscribers, send), and the schedule entry (`->sundays()->at('18:00')`) plus an Artisan-callable digest command path the schedule invokes.
- [ ] **Step 4: Run.** Expected: PASS. GATE-B, GATE-C.
- [ ] **Step 5: Commit** `Add run-failure and weekly digest emails`.

### Task 10: Sole-member deletion cancels subscription; final verification

**Files:**
- Modify: `app/Http/Controllers/ProfileController.php` (`destroy`)
- Test: `tests/Feature/DeletionSubscriptionTest.php`

**Interfaces:**
- Consumes: Task 6 subscription plumbing; Cashier `subscription()->cancel()`.
- Produces: deleting the sole member of an org with an active subscription cancels the subscription (org-scoped), then proceeds with existing deletion flow. Multi-member orgs leave the subscription untouched.

- [ ] **Step 1: Write failing test.** Sole admin with active subscription (Cashier fixture) deletes account → subscription cancelled at Stripe (asserted via Cashier state) **and** deletion proceeds; two-member org → subscription untouched.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** the pre-deletion cancel in `ProfileController@destroy`.
- [ ] **Step 4: Run.** Expected: PASS.
- [ ] **Step 5: Full verification.** GATE-A, GATE-B, GATE-C. Manual pass: viewer blocked from `/billing` (Review Focus 1), legacy-plan org resolves Free (Review Focus 2), swap keeps one subscription (Review Focus 3), sole-member deletion cancels (Review Focus 4), 21st run blocked pre-dispatch (Review Focus 5). `/billing` and `/profile` in both themes at 375px. Record every result.
- [ ] **Step 6: Commit** `Cancel subscription on sole-member deletion`.

---

## Self-review notes

- **Spec coverage:** §5a/b → Tasks 1/4; §5b2–b4 → Tasks 5/6; §5e → Task 6 reconcile; §5f → Tasks 2/4 (internal); §5g/h → Task 2 config; §5i/i2/i3/i4 → Tasks 2/3; §5i5 → Task 10; §5j → Task 8; §5k/l/m → Task 6/7; §5n → Task 9; §7.1 → Tasks 1/8; §7.2–7.3 → Tasks 2/4; §7.4 → Task 7; §7.5 → Task 6; §7.6 → Task 3; §7.7 → Task 8; §7.8 → Task 9; §7.9 → Task 3; §7.10 → Task 5; §7.11 → distributed.
- **Stripe-less testing:** every Stripe-touching test runs without network via Cashier fixtures/`Http::fake`; webhook test uses a locally computed test signature.
- **Manual browser checks** are pinned where behavior is visual (Tasks 7–8, 10); no headless browser exists in this environment, so they are recorded as owed in the ledger.
