# Syntexis Landing Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ship a public marketing landing page at the apex domain ("Insights, not dashboards."), move the authenticated app to the `app.` subdomain, reconcile billing plans to Pro $19 / Pro Plus $29 / Apex $50, and add a contact/lead pipeline — in one Laravel app.

**Architecture:** A config-driven domain split (`Route::domain()` groups for marketing vs app) keeps one codebase and one deploy. The landing page is an Inertia page in the expressive register of the existing Ledger design system, reusing `resources/css/app.css` tokens and shadcn-vue primitives under `resources/js/Components/Ui/`. The pricing section renders from `config/plans.php` so page and checkout cannot diverge again. Leads are stored via a new `leads` table with a best-effort mail notification.

**Tech Stack:** Laravel 13, Inertia v2 (`@inertiajs/vue3`), Vue 3.5, Tailwind CSS v4 (`@tailwindcss/vite`), shadcn-vue/reka-ui primitives, Cashier 16, PHPUnit, Pint. No new npm or composer dependencies — hero animation uses `requestAnimationFrame`, carousel uses CSS keyframes.

**Spec:** `docs/superpowers/specs/2026-12-08-landing-page-design.md` — executors read both documents.

## Global Constraints

- **Ledger tokens are the only colors.** All landing styling goes through the existing CSS custom properties in `resources/css/app.css` (`--background`, `--foreground`, `--accent #D6462F`, etc.). No raw Tailwind color utilities for themeable chrome, no new hex values except where the spec's palette already defines them. Dark mode must work (class-based `@custom-variant dark`).
- **Type:** Inter + JetBrains Mono (already imported); tabular numerals (`font-variant-numeric: tabular-nums` or the token classes used elsewhere) on all prices and metrics.
- **One orchestrated motion moment:** the hero number-field animation. Nothing else on the page animates on load or hover except standard interactive-element transitions. All motion guarded by `prefers-reduced-motion`.
- **Pricing values are pinned:** Pro $19, Pro Plus $29, Apex $50 monthly; Free tier exists ("Free forever, no card."); Enterprise is a contact line, not a card. The pricing section reads labels/prices/features from `config/plans.php` — never hard-coded in the Vue page.
- **Plan keys after reconciliation:** `free`, `pro`, `pro_plus`, `apex`, `internal`. The `scale` key is deleted. `BillingController` validation becomes `in:pro,pro_plus,apex`.
- **Domain config:** `config/app.php` gains `'domains' => ['app' => env('APP_DOMAIN'), 'marketing' => env('MARKETING_DOMAIN')]`. `null`/empty means "no domain constraint" so local dev works on `localhost:8000`. `.env.example` gains `APP_DOMAIN=`, `MARKETING_DOMAIN=`, `SESSION_DOMAIN=` (commented guidance: `SESSION_DOMAIN=.example.com` in production so the cookie spans subdomains).
- **Do not touch** the authenticated pages, their routes' behaviour, controllers other than `BillingController` (validation lists only), or `resources/css/uiverse.css`.
- **No verification scripts/tinker** where tests cover it. GATES at every task boundary: **GATE-A** `npm run build` (expect `✓ built in`); **GATE-B** `php artisan test --compact` (expect 0 failures); **GATE-C** `vendor/bin/pint --dirty --format agent` (only when PHP touched).
- **Commit convention:** one focused commit per task, message via HEREDOC (`git commit -F - <<'EOF' … EOF`).
- **Local dev note for the operator (not a build step):** with `APP_DOMAIN`/`MARKETING_DOMAIN` empty, everything serves on `localhost:8000`; production DNS/SSL for `app.` subdomain, Stripe product creation (prices are immutable — new products/prices needed for 19/29/50), and legal-copy review are launch checklist items, tracked in Task 7.

## Review Focus

1. **A logged-in user hitting the apex `/`.** Expect: redirect to the app domain, not the marketing page. Pinned by Task 1 (`test_authenticated_user_is_redirected_from_landing_to_app`).
2. **Local dev with empty domain env vars.** Expect: every route still reachable on a single host; nothing 404s because a domain pattern was required. Pinned by Task 1 (`test_routes_resolve_without_domain_config`).
3. **Contact form abuse.** Expect: validation on every field, unauthenticated submissions accepted (it's a public lead form), no mass-assignment. Pinned by Task 6.
4. **Pricing section vs billing config drift.** Expect: the page renders from `config('plans')`, so renaming a plan in config changes the page, not just checkout. Pinned by Task 3 (`test_landing_page_renders_plan_labels_and_prices_from_config`).
5. **Reduced-motion users.** Expect: hero shows the static end-state, carousel does not auto-scroll. Pinned by code inspection step + component-level guard in Tasks 4–5.

---

### Task 1: Domain split — config, routes, authed bounce

**Files:**
- Modify: `config/app.php`
- Modify: `.env.example`
- Modify: `routes/web.php`
- Test: `tests/Feature/LandingRoutingTest.php` (create)

**Interfaces:**
- Produces: route names `landing.index`, `contact.show`, `contact.store`, `legal.terms`, `legal.privacy` (Tasks 3, 6, 7 build their pages onto these names; this task registers them serving throwaway closures or placeholder views so routing is provable).
- Produces: helper convention `config('app.domains.app')` / `config('app.domains.marketing')`.

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/LandingRoutingTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_returns_ok_for_guest(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_authenticated_user_is_redirected_from_landing_to_app(): void
    {
        config(['app.domains.app' => 'app.test.local']);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')
            ->assertRedirect('https://app.test.local/dashboard');
    }

    public function test_routes_resolve_without_domain_config(): void
    {
        config(['app.domains.app' => null, 'app.domains.marketing' => null]);

        $this->get('/')->assertOk();
        $this->get('/contact')->assertOk();
        $this->get('/terms')->assertOk();
        $this->get('/privacy')->assertOk();
    }

    public function test_redirect_target_uses_configured_app_domain(): void
    {
        config(['app.domains.app' => 'app.syntexis.test']);

        $user = User::factory()->create();

        $this->actingAs($user)->get('/')
            ->assertRedirect('https://app.syntexis.test/dashboard');
    }
}
```

Notes for the implementer: the redirect test pins two decisions — the redirect goes to the **app domain root dashboard** (`/dashboard` path; the current dashboard route name is `dashboard` and will be re-homed at the app domain), and the URL scheme/host is derived from `config('app.domains.app')` with `https` in production. Use `rtrim(config('app.domains.app'), '/')` and a scheme helper of your choice; the exact helper is free, the produced URL is not.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/LandingRoutingTest.php --compact`
Expected: FAIL (no landing route — `/` currently requires auth; `/contact` etc. 404).

- [ ] **Step 3: Implement the domain split**

In `config/app.php` add inside the return array:

```php
'domains' => [
    'app' => env('APP_DOMAIN'),
    'marketing' => env('MARKETING_DOMAIN'),
],
```

In `.env.example` add (with the comment from Global Constraints about `SESSION_DOMAIN`):

```
APP_DOMAIN=
MARKETING_DOMAIN=
```

Restructure `routes/web.php`:

- Move every currently-registered route (the `auth`+`verified` group, `auth.php` require stays where it is, the Stripe webhook stays outside all domain groups) into a group constrained to the app domain, and re-home the dashboard group so `Route::get('/', ...)` becomes `Route::get('/dashboard', ...)` **with the name still `dashboard`** inside that group.
- Create a marketing group constrained to `config('app.domains.marketing')` with:
  - `Route::get('/', ...)` — but in this task, a closure that returns a minimal placeholder view, replaced in Task 3. Careful: the existing dashboard route is `Route::get('/', ...)`; this task moves it to `/dashboard` (name unchanged) so the two don't collide.
  - Closures named `contact.show`, `legal.terms`, `legal.privacy` returning placeholder views (Task 6/7 replace them).
- Domain constraint application: when `config('app.domains.X')` is null, the group must be registered **without** a domain constraint (e.g. `Route::domain(config('app.domains.marketing'))->group(...)` is fine — `Route::domain(null)` matches all hosts).
- The authenticated-bounce on the landing route: middleware or controller logic that redirects `auth()->check()` visitors to the app domain dashboard using `config('app.domains.app')` (scheme `https` when the configured domain is non-empty and the environment is production; in tests, assert the pinned strings above).

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test tests/Feature/LandingRoutingTest.php --compact`
Expected: PASS (4 tests)

- [ ] **Step 5: Run the full gates**

Run: `npm run build && php artisan test --compact`
Expected: build green; full suite green (existing auth tests may reference `/` for the dashboard — update any that assert the dashboard is at `/` to `/dashboard`, preserving their intent).

- [ ] **Step 6: Commit**

```bash
git add -A && vendor/bin/pint --dirty --format agent
git add -A && git commit -F - <<'EOF'
Split routes by domain: marketing landing on apex, app on app subdomain

Adds config-driven APP_DOMAIN / MARKETING_DOMAIN routing with a
logged-in bounce from the landing page to the app dashboard. Empty
env vars register unconstrained routes so local dev keeps working.
EOF
```

---

### Task 2: Plan reconciliation — Pro $19 / Pro Plus $29 / Apex $50

**Files:**
- Modify: `config/plans.php`
- Modify: `app/Http/Controllers/BillingController.php:15,38` (validation lists)
- Modify: `.env.example` (`STRIPE_PRICE_PRO_PLUS`, `STRIPE_PRICE_APEX`, remove `STRIPE_PRICE_SCALE`)
- Modify: `tests/Unit/PlanServiceTest.php`, `tests/Feature/BillingCheckoutTest.php` (references to `scale`)
- Test: `tests/Feature/PlanCatalogTest.php` (create)

**Interfaces:**
- Produces: plan keys `free`, `pro`, `pro_plus`, `apex`, `internal` — consumed by Task 3's pricing section and by `BillingController`.
- Produces: `monthly` values `19`, `29`, `50` for `pro`, `pro_plus`, `apex`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/PlanCatalogTest.php`:

```php
<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_plans_match_the_published_pricing(): void
    {
        $plans = config('plans.plans');

        $this->assertSame(19, $plans['pro']['monthly']);
        $this->assertSame(29, $plans['pro_plus']['monthly']);
        $this->assertSame(50, $plans['apex']['monthly']);
        $this->assertSame(0, $plans['free']['monthly']);
    }

    public function test_scale_plan_is_gone(): void
    {
        $this->assertArrayNotHasKey('scale', config('plans.plans'));
        $this->assertArrayHasKey('apex', config('plans.plans'));
        $this->assertArrayHasKey('internal', config('plans.plans'));
    }

    public function test_checkout_accepts_the_new_plan_keys(): void
    {
        $response = $this->post('/billing/checkout', ['plan' => 'apex']);

        $response->assertSessionHasErrors(); // validation passes auth/org gates, then Stripe price absence errors or redirects — assert NOT a 404/validation-of-plan failure
    }
}
```

The third test needs the implementer's judgement: the goal is to pin that `apex` is an accepted checkout plan key (rejecting `scale`). Model it on `BillingCheckoutTest`'s existing setup (admin user + organization with Cashier fields); asserting the request is **not** rejected for an invalid plan key is the point — forbidden/Stripe-error outcomes are acceptable, a validation error on `plan` is not.

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test tests/Feature/PlanCatalogTest.php --compact`
Expected: FAIL (`pro_plus` missing, `scale` present).

- [ ] **Step 3: Implement**

`config/plans.php`: rename `pro_plus` (new key, label `Pro Plus`, `monthly` 29, env var `STRIPE_PRICE_PRO_PLUS`), reprice `pro` to 19, add `apex` (label `Apex`, `monthly` 50, env `STRIPE_PRICE_APEX`). Limits/features per tier: keep the existing Free limits; distribute sensible escalating limits for Pro < Pro Plus < Apex (implementer's judgement, documented in the plan doc's commit message — the spec leaves exact caps open); Apex gets priority support. Remove `scale`. Keep `internal` untouched.

`BillingController.php`: both validation lists become `in:pro,pro_plus,apex`.

`.env.example`: replace `STRIPE_PRICE_SCALE=` with `STRIPE_PRICE_PRO_PLUS=` and `STRIPE_PRICE_APEX=`.

Update `tests/Unit/PlanServiceTest.php` and `tests/Feature/BillingCheckoutTest.php`: replace `scale` → `apex` (or `pro_plus` where variety helps) and `STRIPE_PRICE_SCALE`/`price_scale_test` accordingly, preserving each test's intent.

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test tests/Feature/PlanCatalogTest.php tests/Unit/PlanServiceTest.php tests/Feature/BillingCheckoutTest.php --compact`
Expected: PASS

- [ ] **Step 5: Full gates + commit**

Run: `npm run build && php artisan test --compact` (build untouched but confirms no Vue file referenced `scale`); fix any remaining `scale` references the suite exposes.

```bash
vendor/bin/pint --dirty --format agent && git add -A && git commit -F - <<'EOF'
Reconcile billing plans to published pricing: Pro 19 / Pro Plus 29 / Apex 50

Removes the scale plan; STRIPE_PRICE_SCALE env replaced by
STRIPE_PRICE_PRO_PLUS and STRIPE_PRICE_APEX. Existing Stripe products
must be recreated in the Stripe dashboard (launch checklist).
EOF
```

---

### Task 3: Landing page — shell, sections, pricing from config

**Files:**
- Create: `resources/js/Pages/Landing/Index.vue`
- Create: `resources/js/Layouts/LandingLayout.vue`
- Create: `resources/js/Components/Landing/LandingNav.vue`, `LandingFooter.vue`, `HowItWorks.vue`, `WhatYouGet.vue`, `PricingTiers.vue`, `FinalCta.vue`
- Create: `app/Http/Controllers/LandingController.php`
- Modify: `routes/web.php` (closures → controller; pass plans to the page)
- Test: `tests/Feature/LandingPageTest.php` (create)

**Interfaces:**
- Consumes: route names from Task 1; plan config from Task 2.
- Produces: `LandingController::index()` passes `plans` (label, monthly, features from `config('plans.plans')`, paid keys only, ordered `pro, pro_plus, apex`) and `authUser` boolean as Inertia props. Placeholder props `hero`/`logos` slots are wired in Tasks 4–5.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/LandingPageTest.php`:

```php
<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_inertia_payload_carries_plans_from_config(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Landing/Index')
            ->has('plans', 3)
            ->where('plans.0.label', 'Pro')
            ->where('plans.0.monthly', 19)
        );
    }
}
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test tests/Feature/LandingPageTest.php --compact`
Expected: FAIL (no controller / component).

- [ ] **Step 3: Implement controller + Vue page**

`LandingController::index()` returns `Inertia::render('Landing/Index', [...])` with the `plans` prop built from `config('plans.plans')` (paid keys only, pinned order) and an `authUser` boolean.

The Vue page (per spec §5, Ledger expressive register):

- `LandingLayout.vue`: nav (wordmark, Product→#how, Pricing→#pricing, Sign in→route('login'), solid Start free→route('register')), footer (wordmark, Product, Pricing, Sign in, Terms, Privacy — legal links route to Task 1's names; they 404-into-placeholders until Task 7, acceptable).
- Hero: headline **"Insights, not dashboards."**, sub-line *"Syntexis connects your data sources, runs your pipelines, and surfaces what matters — automatically."*, CTAs [Start free] [Talk to us → route('contact.show')]. Reserve a hero-visual slot (Task 4 fills it).
- `HowItWorks.vue`: three steps Connect · Pipeline · Insight — genuinely sequential, shown with small UI fragments using existing Ui primitives (a connection row, a pipeline run status, an insight card). Real fragments, not icon+paragraph.
- `WhatYouGet.vue`: AI copilot, adaptive dashboard, alerts — each as a real UI fragment.
- `PricingTiers.vue`: renders from the `plans` prop — three cards (Pro, Pro Plus, Apex) with tabular-numeral prices, feature lists, [Start free] buttons (→ route('register')); "Free forever, no card." ribbon above; Enterprise line below with [Contact us → route('contact.show')]. **No hard-coded prices in Vue.**
- `FinalCta.vue`: one line + [Start free].
- Anchor ids `#how`, `#pricing` for nav links.

- [ ] **Step 4: Run to verify pass + visual pass**

Run: `php artisan test tests/Feature/LandingPageTest.php --compact` → PASS.
Run `npm run dev` + `php artisan serve`, view `http://localhost:8000/` — check dark mode, mobile width, and that no section competes with the (placeholder) hero. This is a human-verified step; note what you see.

- [ ] **Step 5: Gates + commit**

```bash
npm run build && php artisan test --compact && vendor/bin/pint --dirty --format agent
git add -A && git commit -F - <<'EOF'
Add landing page shell: hero copy, how-it-works, features, pricing from plan config
EOF
```

---

### Task 4: Hero number-field animation

**Files:**
- Create: `resources/js/Components/Landing/HeroNumberField.vue`
- Modify: `resources/js/Pages/Landing/Index.vue` (mount into the hero slot)

**Interfaces:**
- Consumes: hero slot from Task 3.
- Produces: self-contained component; no props beyond optional `class`; no new dependencies.

- [ ] **Step 1: Implement** `HeroNumberField.vue`: a field of randomized digits (DOM grid of `<span>` or canvas — implementer's choice) that flickers/scrambles on load, then progressively coalesces into a structured form — digits settling into a rising chart silhouette with a few cells resolving into one rust-accented highlighted row (the "found insight"). Requirements pinned by the spec:

  - Single orchestrated moment: runs once on mount, ~2–4s, no loop.
  - `prefers-reduced-motion: reduce` → skip straight to the static end-state (no flicker, no rAF loop started).
  - `document.visibilityState === 'hidden'` or unmount → cancel the rAF loop (no leaked timers).
  - Numbers styled in JetBrains Mono, tokens only.

- [ ] **Step 2: Verify** Run `npm run dev`, load `/`: confirm the coalescing sequence plays once, plays correctly in dark mode, and with devtools "Emulate prefers-reduced-motion: reduce" shows the static end-state immediately with no animation. Confirm zero new entries in the browser console.

- [ ] **Step 3: Gates + commit**

```bash
npm run build && php artisan test --compact
git add -A && git commit -F - <<'EOF'
Add hero number-field animation: noise coalescing into insight
EOF
```

---

### Task 5: Real-brand logo carousel

**Files:**
- Create: `resources/js/Components/Landing/LogoCarousel.vue`
- Create: `resources/js/Components/Landing/brandmarks/` (one `.svg`-or-`.vue` per brand)
- Modify: `resources/js/Pages/Landing/Index.vue` (mount between How-it-works and What-you-get)

- [ ] **Step 1: Fetch real brand assets.** Download official/simple wordmark SVGs for 8–12 recognizable companies (data-adjacent brands read best: e.g. Stripe, Shopify, Notion, Figma, Slack, HubSpot, Spotify, Airbnb — final choice implementer's). Sources: official press/brand pages or the Simple Icons set. Store locally under `brandmarks/`; no runtime fetching, no hot-linking. Monochrome them via CSS (`currentColor`/filter) so they sit in the Ledger palette.

- [ ] **Step 2: Implement** `LogoCarousel.vue`: continuous slow CSS-marquee (duplicated track, `translateX` keyframes), edge fade masks, pause on `prefers-reduced-motion: reduce` (static single row). No testimonials, no metrics — the strip stands alone (spec §5).

- [ ] **Step 3: Verify** `npm run dev`: strip scrolls smoothly, is seamless (no jump at loop point), monochrome, reduced-motion static. `npm run build` green.

- [ ] **Step 4: Commit**

```bash
npm run build && git add -A && git commit -F - <<'EOF'
Add real-brand logo carousel strip to landing page
EOF
```

---

### Task 6: Contact page + lead pipeline

**Files:**
- Create: `app/Models/Lead.php`, `database/migrations/xxxx_create_leads_table.php`, `database/factories/LeadFactory.php`
- Create: `app/Http/Requests/StoreLeadRequest.php`, `app/Http/Controllers/ContactController.php`, `app/Mail/LeadSubmitted.php`, `resources/views/mail/lead-submitted.blade.php`
- Create: `resources/js/Pages/Landing/Contact.vue`
- Modify: `routes/web.php` (`contact.show`, `contact.store` closures → controller)
- Modify: `app/Http/Middleware/HandleInertiaRequests.php` (flash props already shared — verify only)
- Test: `tests/Feature/ContactLeadTest.php` (create)

**Interfaces:**
- Consumes: Task 1 route names; shared `flash.success`/`flash.error` props.
- Produces: `Lead` model with fillable `name`, `email`, `company`, `message`, `need` (nullable string); `ContactController::store()` validated via `StoreLeadRequest`.

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/ContactLeadTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactLeadTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_submit_a_lead(): void
    {
        Mail::fake();

        $response = $this->post('/contact', [
            'name' => 'Jane Doe',
            'email' => 'jane@acme.test',
            'company' => 'Acme',
            'message' => 'We need pipelines for our warehouse.',
        ]);

        $response->assertRedirect(route('contact.show'));
        $this->assertDatabaseHas('leads', ['email' => 'jane@acme.test']);
        Mail::assertQueued(LeadSubmitted::class);
    }

    public function test_submission_validates_required_fields(): void
    {
        $this->from(route('contact.show'))
            ->post('/contact', [])
            ->assertSessionHasErrors(['name', 'email', 'message']);
    }

    public function test_lead_persists_without_mail_configuration(): void
    {
        config(['mail.default' => 'log']);

        $this->post('/contact', [
            'name' => 'J', 'email' => 'j@x.test', 'message' => 'hi',
        ])->assertRedirect();

        $this->assertDatabaseHas('leads', ['email' => 'j@x.test']);
    }
}
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test tests/Feature/ContactLeadTest.php --compact`
Expected: FAIL (no table/route/model).

- [ ] **Step 3: Implement**

Migration: `leads` table — `id`, `name`, `email`, `company` (nullable), `message` (text), `need` (nullable string), timestamps. `LeadFactory` for tests. FormRequest validates: `name` required max 120, `email` required email max 255, `company` nullable max 120, `message` required string max 5000, `need` nullable in a fixed set of need-categories (implementer defines: e.g. `quote`, `enterprise`, `demo`, `other`). Controller: create the lead, `Mail::to(config('mail.from.address'))->queue(new LeadSubmitted($lead))` inside the request lifecycle — queueing failure must not fail the request (wrap in try/catch, log, still redirect with `flash.success`). `LeadSubmitted` mailable passes the lead to the blade view. Route: `contact.show` GET + `contact.store` POST (throttle `throttle:10,1`, matching the existing uploads throttle pattern).

`Contact.vue`: Ledger-expressive form page — fields Name, Work email, Company, What do you need (select), Message; submit via `useForm`; on success show shared flash. Unauthenticated page (no auth middleware).

- [ ] **Step 4: Run to verify pass**

Run: `php artisan test tests/Feature/ContactLeadTest.php --compact` → PASS.

- [ ] **Step 5: Gates + commit**

```bash
npm run build && php artisan test --compact && vendor/bin/pint --dirty --format agent
git add -A && git commit -F - <<'EOF'
Add contact page with lead capture and queued team notification
EOF
```

---

### Task 7: Legal pages + launch checklist + final gates

**Files:**
- Create: `resources/js/Pages/Landing/Legal/Terms.vue`, `resources/js/Pages/Landing/Legal/Privacy.vue`
- Modify: `routes/web.php` (legal closures → Inertia renders)
- Test: `tests/Feature/LegalPagesTest.php` (create)

- [ ] **Step 1: Write the failing test**

```php
public function test_legal_pages_render(): void
{
    $this->get('/terms')->assertOk()->assertInertia(fn ($page) => $page->component('Landing/Legal/Terms'));
    $this->get('/privacy')->assertOk()->assertInertia(fn ($page) => $page->component('Landing/Legal/Privacy'));
}
```

(Place in `tests/Feature/LegalPagesTest.php` with the standard header/traits used by sibling tests.)

- [ ] **Step 2: Run to verify failure** — `php artisan test tests/Feature/LegalPagesTest.php --compact` → FAIL.

- [ ] **Step 3: Implement.** Generate Terms and Privacy drafts from a reputable generator (e.g. a template from an open-source legal-generator set or a standard SaaS ToS/Privacy template), adapted to: product name Syntexis, data-ingestion via user connections (third-party data!), Stripe billing, session cookies across subdomains. Pages render the copy in quiet Ledger typography inside `LandingLayout`, marked with a visible `Draft — pending operator review` banner. Add a `LAUNCH-CHECKLIST.md` at repo root listing: register domain + DNS/SSL for `app.` subdomain; set `APP_DOMAIN`/`MARKETING_DOMAIN`/`SESSION_DOMAIN` in production env; recreate Stripe products at 19/29/50 and set `STRIPE_PRICE_*` vars; operator review of Terms/Privacy; team inbox deliverability (SPF/DKIM) for lead notifications.

- [ ] **Step 4: Run to verify pass + full gates**

Run: `php artisan test tests/Feature/LegalPagesTest.php --compact` → PASS, then `npm run build && php artisan test --compact && vendor/bin/pint --dirty --format agent` → all green.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -F - <<'EOF'
Add draft legal pages and launch checklist
EOF
```
