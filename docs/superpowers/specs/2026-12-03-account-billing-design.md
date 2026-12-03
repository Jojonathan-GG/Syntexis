# Syntexis Account & Billing — Design

Date: 2026-12-03
Branch: `v0.1`
Scope: Profile deepening + new Billing area + Stripe (test mode) via Laravel Cashier + server-enforced plan limits. No redesign of the Ledger system — all new UI builds on the existing token layer and registry primitives.

## 1. Intent

Syntexis currently behaves like an app with a `plan` column, not like a SaaS product. The Profile page is three stacked cards; billing does not exist; nothing enforces plan limits. This change makes the account area a real SaaS account center and adds a billing surface backed by real Stripe (test mode), with plan limits that actually gate the app.

Success looks like: a user on Free hits a hard cap creating a 3rd connection, gets an upgrade prompt, pays through a real Stripe Checkout session (test card), lands back in-app on Pro, and the cap lifts. Invoices and payment method are managed through Stripe and surfaced in-app. Profile carries identity, appearance, security (sessions), and notification preferences.

## 2. Goals, non-goals, anti-goals

### Goals
- Profile = identity + appearance + security + notifications + danger zone, all functional.
- Billing page = current plan, live usage meters, plan comparison with real Stripe Checkout, invoices from Stripe, payment method via Stripe Customer Portal.
- Plan limits enforced **server-side** (hard blocks), not just in the UI.
- One service (`PlanService`) owns limit definitions and checks so the values never drift between UI and controllers.
- Swapping or supplementing Stripe later (e.g. Paddle) touches only the billing service layer.

### Non-goals
- No live-mode Stripe, no real payment processing.
- No team invitations / member management (Admin already lists members; invitations are a later feature).
- No usage-based (metered) billing — flat monthly tiers only.
- No email verification changes; the existing `verified` middleware flow stays.
- No redesign of pages outside Profile/Billing/nav.

### Anti-goals — failure if
- Limits are enforced only in Vue (a curl past the UI succeeds).
- Billing state lives in two places that can disagree (e.g. `organizations.plan` and Stripe subscription both authoritative without a sync rule).
- Webhook failures silently desync plan state with no reconciliation path.
- Stripe keys required to boot the app locally (missing keys degrade to Free plan, not crash).

## 3. Constraints found in the existing code

1. `organizations` has `plan` (string, e.g. `starter`), `brand_color`, `settings` (array cast) — no Stripe columns yet.
2. `users` has `role` (default `viewer`), `avatar_color` (default `#6366f1` — pre-Ledger indigo leftover).
3. `sessions` table exists (database driver) — usable for the sessions UI as-is.
4. `audit_logs` exists with an `AuditService::record()` — billing events should flow through it.
5. The app is multi-tenant by `organization_id`; `Organization::current()` resolves via session/user. **Authorization seam:** every registered user is `viewer` (`RegisteredUserController` hardcodes it), the Admin route has no role gate, and `organizations.plan` defaults to `'starter'` with registration writing `starter` and `brand_color => '#6366f1'` — all addressed in §5 (b2, b3, i2, i4).
6. Ledger tokens and registry primitives are established; `PageHeader`, `StatCard`, `EmptyState`, `Badge`, `Card`, `Table`, `Dialog` are the building blocks. No raw Tailwind colour utilities on themeable chrome.
7. Nav lives in `HandleInertiaRequests::navigation()`; Ziggy routes are shared as a prop (fixed in commit `2b4336c`).
8. `RunPipeline` is a queued job — run quota enforcement must live there and in `PipelineController@run`.
9. PHPUnit suite is at 54 tests / green; Cashier brings its own testing fixtures for Stripe-less subscription tests.

## 4. Approaches considered

### A. Stripe via Laravel Cashier (chosen)
Official Stripe abstraction: subscriptions, webhook handling, invoice retrieval, Customer Portal. Products/prices live in the Stripe dashboard; the app syncs through webhooks. Test mode keeps it demoable.
**Trades:** requires a Stripe account + test keys + webhook secret; local webhooks need the Stripe CLI. In exchange: real checkout, real invoices, minimal hand-rolled billing code.

### B. Simulated billing, real mechanics
Own tables for plans/invoices/payment methods; fake checkout writes local invoices.
**Trades:** fully offline, but none of the SaaS mechanics (checkout, portal, webhooks) are real, and the eventual Stripe swap rewrites the billing layer. **Ruled out** — the user chose real Stripe.

### C. Raw Stripe PHP SDK, no Cashier
**Trades:** full control, but hand-rolls subscription state, webhook signature verification, invoice syncing — ongoing tax with no benefit for a practice project. **Ruled out.**

## 5. Decisions

| # | Decision | Reason |
|---|---|---|
| a | Billing rails: **Stripe test mode via Cashier** | User's choice (a) |
| b | Free-plan limits: **hard blocks** server-side | User's choice; makes billing real, not decorative |
| b2 | Billing visibility & actions: **admin-only** — nav item, page and all billing actions require `role = admin`; usage is org-wide data anyway but the surface is restricted; Admin page also gains a role gate | User's choice ("billing only seen by admins"); any viewer pointing the org's money at a plan is unacceptable |
| b3 | First registered user of an organization becomes `admin` (not `viewer`) | Without it, admin-only billing locks every org out — registration currently makes everyone a viewer |
| b4 | Plan-to-plan changes (Pro↔Scale): **in-app subscription swap** via Cashier when an active subscription exists; Stripe Checkout only for the Free→paid path; Portal remains for payment method and cancellation | User's choice ("A should be the standard"); avoids duplicate-subscription creation |
| c | Billing is **org-level**; Profile is **user-level** | `plan` and usage belong to the workspace; identity/theme/security belong to the person |
| d | Billable model is `Organization` | Cashier customer = workspace; one subscription per org |
| e | `organizations.plan` is the **denormalised cache** of Stripe state; Stripe webhook is the **source of truth**; a reconcile command repairs drift | One obvious answer to "which state wins" |
| f | Internal bypass: an org whose plan is `internal` has unlimited limits | Demo/admin override; the owner's org is seeded `internal` |
| g | Plans: **Free** (default, no Stripe subscription), **Pro** $29/mo, **Scale** $99/mo (test prices, created in Stripe dashboard) | Simple flat tiers; Free needs no Stripe object |
| h | Limits (Free / Pro / Scale): connections 2 / 25 / unlimited; pipelines 1 / 10 / unlimited; records 10k / 500k / unlimited; runs per month 20 / 500 / unlimited | Numbers in `config/plans.php`, single source for UI + enforcement |
| i | Theme preference: **Light/Dark only** (existing `syntexis-theme` localStorage key), presented as cards in Appearance; "System" is out of scope | Pre-paint script stays simple; matches current toggle semantics |
| i2 | Legacy plan values: backfill `starter`/`growth`/`enterprise` → `free`; `organizations.plan` default → `free`; registration writes `free`; unknown plan keys resolve as `free` (never throw) | Verified existing values in migration/registration/factory; leaving them unresolved would strand every org |
| i3 | Notification switches ship **only live preferences** (run failures, weekly digest); the alerts switch arrives with alert emails | No inert stubs in the UI |
| i4 | `organizations.brand_color` indigo default `#6366f1` → `#D6462F`, with backfill; registration updated | Same pre-Ledger leftover as avatar_color; keeps new orgs Ledger-consistent |
| i5 | Deleting the sole member of an org with an active subscription **cancels the subscription before deletion** (app logic + reconcile verified) | Prevents the reconcile command from chasing dead orgs forever |
| i2 | Legacy plan values: backfill `starter`/`growth`/`enterprise` → `free`; `organizations.plan` default → `free`; registration writes `free`; unknown plan keys resolve as `free` (never throw) | Verified existing values in migration/registration/factory; leaving them unresolved would strand every org |
| i3 | Notification switches ship **only live preferences** (run failures, weekly digest); the alerts switch arrives with alert emails | No inert stubs in the UI |
| i4 | `organizations.brand_color` indigo default `#6366f1` → `#D6462F`, with backfill; registration updated | Same pre-Ledger leftover as avatar_color; keeps new orgs Ledger-consistent |
| i5 | Deleting the sole member of an org with an active subscription **cancels the subscription before deletion** (via app logic and verified in reconcile) | Prevents the reconcile command from chasing dead orgs forever |
| j | Avatar color: **swatch row** of Ledger-consistent hues (accent rust, success, warning, violet, ink, plus a few); default changes `#6366f1` → `#D6462F` | Kills the indigo leftover; still per-user |
| k | Payment method + full invoice management: **Stripe Customer Portal**; the Billing page also lists recent invoices read from Cashier | Portal is the real product pattern; avoids building card forms |
| l | Upgrade = **Stripe Checkout session** (subscription mode) → success redirect back to `/billing` → webhook confirms | Real checkout flow; webhook updates plan |
| m | Downgrade = immediate plan change to Free via Portal or in-app cancel at period end (user picks in Portal config); in-app shows "manage in portal" | Keeps scope small |
| n | Notifications: stored on `users.settings` JSON (new column); **run-failure email** wired to `RunPipeline::failed()` respecting the preference; weekly digest = scheduled command summarizing the week | Real behavior, bounded scope; alert emails deferred |
| o | Billing nav item sits between Datasets and Insights (`card` icon) | Org-level concern, discoverable |

## 6. Dependencies (requires approval — flagging per project rules)

- **Add:** `laravel/cashier` (pulls `stripe/stripe-php`). Nothing else.
- **Stripe dashboard setup (manual, one-time):** create products `Pro` ($29/mo) and `Scale` ($99/mo) in test mode; put price IDs in `.env` (`STRIPE_PRICE_PRO`, `STRIPE_PRICE_SCALE`); copy `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`. Local webhook: `stripe listen --forward-to localhost:8000/stripe/webhook`.

## 7. Design

### 7.1 Data model

- Migration A (organizations): Cashier's subscription columns (`stripe_id`, `pm_type`, `pm_last_four`, `trial_ends_at`) — via `php artisan cashier:install` (migrations customized for `organizations`).
- Migration B (users): add nullable `settings` JSON column.
- Migration C (users): change `avatar_color` default to `#D6462F` and backfill existing rows still on `#6366f1`.
- `config/plans.php`: plan key → label, price id, monthly price, limits, feature list for the comparison table. `internal` plan defined here with `null` limits (unlimited).

### 7.2 PlanService (the single authority)

- `PlanService::current(): Plan` — resolves org plan: active Cashier subscription's price → plan mapping; else `free` (or `internal`).
- `PlanService::limits(): array` — from `config/plans.php`.
- `PlanService::usage(): array` — connections/pipelines/records counts, runs this month, computed via cached queries on the Billing page request.
- `PlanService::assertCanAdd(string $resource): void` — throws a named exception when at cap; controllers catch it (or a FormRequest rule does) and redirect back with the upgrade message. Also `assertCanRun()` for monthly quota.

### 7.3 Enforcement points (hard blocks)

- `ConnectionController@store` → `assertCanAdd('connections')`.
- `PipelineController@store` → `assertCanAdd('pipelines')`.
- `PipelineController@run` → `assertCanRun()` (monthly run quota).
- `RunPipeline` job → before writing records, check the records cap; if exceeded, fail the run with a clear message + create an alert, don't write past the cap.
- Front-end mirrors the same limits (disabled button + "Upgrade to Pro" prompt) but is never the gate.

### 7.4 Billing page (`/billing`, `BillingController`)

Server passes: resolved plan, limits, usage, Stripe config flag (is billing wired?), invoices (from Cashier, limited to 12), portal URL generator flag.

Sections:
1. **Current plan** — plan name, monthly price, renewal date (or "Free forever"), usage meters: horizontal token-coloured progress bars (connections, pipelines, records, runs/month) with counts like `3 / 25`. Bars use `--accent` under 80%, `--warning` 80–99%, `--destructive` at cap.
2. **Plan comparison** — three Ledger cards (Free / Pro / Scale), features from `config/plans.php`, current plan badged; Upgrade buttons (Pro/Scale) start Checkout; if billing is not configured (missing keys), buttons show a "Billing not configured" empty state instead of failing.
3. **Invoices** — table (date, amount, status badge, PDF link) from Cashier; empty state when none.
4. **Payment method** — last four + brand if on file; "Manage payment method" opens the Stripe Customer Portal (new tab).

Comparison-table button states per plan: current plan → "Current plan" badge, no button; other paid plan, no subscription → "Upgrade" (Checkout); other paid plan, active subscription → "Switch to Pro/Scale" (swap, §5b4); Free while subscribed → "Manage in portal" (cancellation lives in the Portal, §5m).

### 7.5 Checkout + webhooks

- `BillingController@checkout(plan)` → creates a Checkout session (subscription mode, success back to `/billing?checkout=success`, cancel to `/billing`). After redirect, plan state still waits on webhook (or is fetched on next load).
- `POST /stripe/webhook` (CSRF-exempt, `stripe.webhook_secret` verified by Cashier) → Cashier's `WebhookController` handles `customer.subscription.created/updated/deleted`; on change, update `organizations.plan` (map price → plan key), `AuditService::record` the change.
- `php artisan billing:reconcile` — scheduled daily; for each org with a Stripe id, compare subscription state vs `plan` column and repair drift (webhook is source of truth per §5e).

### 7.6 Registration changes

- First user of a new organization → `role: 'admin'` (§5b3); later joiners stay `viewer` (no join flow yet, so the founder is the admin).
- New orgs write `plan: 'free'`, `brand_color: '#D6462F'` (§5i2, i4).

### 7.7 Profile page (deepened)

Tabs or stacked cards (stacked, matching current layout — tabs would fight the 375px breakpoint):

1. **Profile** (existing UpdateProfileInformationForm, kept) + **avatar color swatches** beneath (persisted to `users.avatar_color` immediately on pick; sidebar avatar reflects it live).
2. **Appearance** — two cards, Light / Dark; selection writes `syntexis-theme` and applies the class (same code path as the existing toggle, so pre-paint and cookie behavior stay consistent).
3. **Security** — existing UpdatePasswordForm, plus **Active sessions**: table of sessions (device/browser parsed from user-agent, last activity, current session badged "This device"), and "Sign out other sessions" — a Dialog that requires the current password before invalidating other sessions (route: `profile.sessions.destroy-others`).
4. **Notifications** — three switches (run failures / new alerts / weekly digest) persisted to `users.settings.notifications` JSON on toggle; helper on the User model (`wantsNotification(string $key): bool`).
5. **Danger zone** — existing DeleteUserForm (kept).

### 7.8 Emails

- `RunFailed` notification → to org users whose `settings.notifications.run_failures` is true; sent from `RunPipeline::failed()`.
- `WeeklyDigest` notification → scheduled Sundays 18:00 (`php artisan schedule:work` for local demo); summarizes runs, records, alerts; skipped when no org activity.
- Mailable design stays quiet Ledger (plain, token-consistent); no Uiverse.

### 7.9 Seeders / demo path

- `OrganizationSeeder` option: owner org as `internal` (unlimited) so the owner is never blocked.
- A `--demo` flag (or separate seeder) creating one connection, one dataset, one pipeline and a handful of runs/metrics so the Billing meters have something to show. Demo data remains opt-in, never automatic (the removal of demo seeding was deliberate — commit `edd26c7`).

### 7.10 Nav & routing changes

- `navigation()` gains `['label' => 'Billing', 'route' => 'billing.index', 'icon' => 'card']` between Datasets and Insights, **rendered only when `auth.user.role === 'admin'`**.
- New routes: `billing.index` (GET, admin), `billing.checkout` (POST, plan param, admin), `billing.swap` (POST, admin — subscription change per §5b4), `billing.portal` (GET, admin), `stripe/webhook` (POST, CSRF-exempt), `profile.appearance` (PATCH), `profile.avatar` (PATCH), `profile.notifications` (PATCH), `profile.sessions` (DELETE others).
- The same admin middleware/policy also gates `admin.index` — currently open to every viewer (§3.5).
- `Icon.vue` name map gains `card` (→ Lucide `CreditCard`) — verify no alias collision.

### 7.11 Testing

- Plan-limit enforcement: feature tests on all three enforcement points as Free (factories cap out), asserting redirect + message, and on `internal` org asserting no block.
- **Authorization:** viewer denied `billing.index`/checkout/swap/portal and the Admin page; admin (first registered user, §5b3) passes. Registration-promotion behavior pinned by its own test.
- **Plan change paths:** Free→Pro goes through Checkout (no prior subscription); Pro→Scale calls swap — tests assert no second subscription is created (§5b4).
- **Legacy plans:** `starter`/`growth`/`enterprise` resolve as `free` after backfill; unknown keys never throw (§5i2).
- PlanService resolution: subscription-active → Pro mapping (Cashier test fixtures, no network), no subscription → free.
- Webhook: Cashier's testing helpers for subscription events updating `organizations.plan`.
- Sessions UI: "sign out others" requires password; other sessions invalidated, current kept.
- Notifications: toggles persist to JSON; `RunFailed` email respects the preference.
- Profile: avatar color persistence; theme write to localStorage is client-side (assert the route + payload contract server-side).
- Cashier subscription tests run Stripe-less via its fixtures; webhook tests verify signature handling with test secrets.

## 8. Risks

- **Webhook dependency:** without `stripe listen` running locally, checkout succeeds in Stripe but the app never learns of it. Mitigation: reconcile command (§7.5) + the Billing page re-reads subscription state on load; document the CLI step in the task.
- **Cashier on `Organization`:** Cashier assumes `Billable` on any model — fine — but its migrations default to `users`. Mitigation: publish and edit migrations to target `organizations` before running them.
- **Records cap mid-ingestion:** failing a run after partial writes must be explicit (mark run failed, record alert, keep written rows). Pinned as a test.
- **Secrets in `.env`:** test keys only; never commit. Missing keys must degrade (§ anti-goal) — `PlanService::billingConfigured()` gates Checkout/Portal UI.

## 9. Left to the builder

- Exact copy for upgrade prompts, plan feature lists, and email bodies.
- Session device-label parsing (ua-parser or a simple regex; simple regex preferred — no new dependency).
- Whether Security section uses one Card or two (builder's eye).
- Invoice table columns beyond date/amount/status/PDF (e.g. plan period) — keep minimal.
- The digest email's exact schedule config value and queue placement.
- Swatch hue list finalisation (must stay Ledger-adjacent; no saturated tailwind hues).
