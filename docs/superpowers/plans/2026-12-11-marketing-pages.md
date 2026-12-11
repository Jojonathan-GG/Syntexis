# Marketing Pages Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add five public marketing pages (Features, Integrations, Security, About, Changelog) to the Syntexis marketing domain, rebuild the header/footer to hold them, and add a sitemap plus per-host robots.

**Architecture:** Five new routes in the existing `Route::domain(config('app.domains.marketing'))` group in `routes/web.php`, each rendering an Inertia page under `resources/js/Pages/Landing/`. Two pages are data-backed — Integrations reads `App\Services\ConnectorCatalog::all()`, Changelog reads a new `config/changelog.php` — so marketing copy cannot drift from the product. Copy for the other three lives in the Vue components, following the existing "no CMS" rule. `resources/js/Layouts/LandingLayout.vue` gains a real nav (with a mobile menu, which does not exist today) and a three-column footer.

**Tech Stack:** PHP 8.5 / Laravel / Inertia v2 / Vue 3.5 / Tailwind v4 (tokens, no new deps) / PHPUnit / vitest + @vue/test-utils.

**Spec:** `docs/superpowers/specs/2026-12-11-marketing-pages-design.md`

## Global Constraints

- **No new dependencies.** No CMS, no markdown loader, no popover library.
- **No invented facts.** No testimonials, customer counts, uptime numbers, funding, headcount, named people, cities, or founding years. No SOC 2 / ISO 28001 / any compliance badge. Syntexis is "a small group of students" — that is the only identity fact available.
- **No credential-encryption claim anywhere.** `Connection::config` is a plain `array` cast; the only `encrypted` cast in the app is `AiSetting::$api_key`. The Privacy page currently claims otherwise in two places and both are corrected in Task 3. Making the claim true (`encrypted:array` + migration) is explicitly **out of scope** for this plan.
- **No changes to the authenticated app** — no app-domain routes, controllers, or Vue pages beyond `LandingLayout.vue` and `Pages/Landing/**`.
- **Marketing-host only.** New routes live inside the existing marketing domain group; they must 404 on the app host. `RedirectAuthenticatedFromLanding` stays on `landing.index` only.
- **Cross-page anchors are absolute:** `route('landing.index') + '#how'`, never bare `#how`.
- **Design vocabulary:** sections use `border-b border-border` with `mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-28`; headings `text-[28px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[34px]`; body `text-[14.5px] leading-relaxed text-muted-foreground`; numerals in `font-mono … tabular-nums`. Icons come from the map in `resources/js/Components/Ui/Icon.vue` (`shield`, `layers`, `activity`, `menu`, `x`, `check`, `api`, `database`, `file`, `folder`, `bolt`, `cloud`, `card`, `chevron-right`, `sparkles`, `workflow`, `grid`, `plug` all exist).
- **Tone:** plain and specific. No "supercharge", no ALL-CAPS eyebrows.
- Run `vendor/bin/pint --dirty --format agent` before each commit that touches PHP.
- Run tests with `php artisan test --compact <path>`.

## Review Focus

- **`ConnectorCatalog` gains or loses an entry** → the Integrations page must show exactly the catalog's connectors, in catalog order, with no hand-maintained second list. Pinned by Task 2's payload test (compares against `ConnectorCatalog::all()` rather than a hardcoded count) and by Task 2's render test.
- **A changelog entry is future-dated or out of order in `config/changelog.php`** → the page must still render newest-first, and an empty list must render an empty state rather than a heading over nothing. Pinned in Task 5.
- **Marketing routes leaking onto the app host** → any new page requested on `app.*` must 404, or search engines index a broken duplicate. Pinned in Task 7 (`LandingRoutingTest` extension).
- **Mobile visitors cannot reach the new pages** → the header is `hidden md:flex` today with no fallback, so every new page is unreachable on a phone unless the menu is added and works. Pinned in Task 6 (vitest: opens, closes on link click, closes on Escape).
- **A subpage links to `#how` or `#pricing`** → dead anchor, since those sections only exist on `/`. Pinned in Task 6 (vitest: every layout link that is not a page route starts with the landing URL).

---

### Task 1: Features page

**Files:**
- Create: `app/Http/Controllers/FeaturesController.php`
- Create: `resources/js/Pages/Landing/Features.vue`
- Modify: `routes/web.php` (marketing domain group, after the `pricing` route)
- Test: `tests/Feature/MarketingPagesTest.php`

**Interfaces:**
- Produces: route `features.index` at `/features`; Inertia component `Landing/Features` with prop `fromPrice: int|0`.

- [ ] **Step 1: Write the failing test**

```php
// tests/Feature/MarketingPagesTest.php
namespace Tests\Feature;

use App\Support\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketingPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_features_page_renders_for_a_guest(): void
    {
        $this->get('/features')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Landing/Features'));
    }

    public function test_features_page_carries_the_lowest_paid_price_from_config(): void
    {
        $this->get('/features')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('fromPrice', PlanCatalog::fromPrice()));
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php`
Expected: FAIL — 404, route not defined.

- [ ] **Step 3: Add the route and controller**

In `routes/web.php`, inside the marketing group after the `pricing` route:

```php
Route::get('features', [FeaturesController::class, 'index'])->name('features.index');
```

Add the import in the same alphabetical position as the other controllers.

`app/Http/Controllers/FeaturesController.php`:

```php
public function index(): Response
```

Returns `Inertia::render('Landing/Features', ['fromPrice' => PlanCatalog::fromPrice()])`. No `Request` parameter — nothing on this page depends on the visitor.

- [ ] **Step 4: Write the page**

`resources/js/Pages/Landing/Features.vue`, single root `<section>` inside `<LandingLayout>`.

`<Head title="Features">` with a `<meta name="description">` child reading "Everything between a source and an answer: connections, pipelines, datasets, insights, a copilot and an adaptive dashboard."

Page hero: eyebrow-free `<h1>` "Everything between a source and an answer." plus a short lede. Then six capability blocks from the spec's §6.1 table, each with the small fragment surface used in `HowItWorks.vue` (`rounded-[5px] border border-border bg-card px-3 py-2.5`):

| Block | Fragment content |
|---|---|
| Connections | `warehouse_prod` · PostgreSQL · 14 tables · live |
| Pipelines | `nightly_sync` · 03:00 · 42,109 rows · passed |
| Datasets | column list with inferred types, e.g. `orders.customer_id` · text |
| Insights | "Churn rose 8% in the West" · Found 14 minutes ago |
| Copilot | a Q and an A line, with "read from: orders, subscriptions" |
| Adaptive dashboard | "3 widgets proposed" · Accept / Dismiss |

Copy for each block states what the product does, not what it could do: 8 source types with schema inferred on the way in; schedule-driven runs with history, manual run, pause; canonical records with per-column profiling; anomaly alerts with acknowledgement and a weekly digest; streaming chat and one-shot analysis over read-only tools; AI-proposed widgets that are accepted, dismissed, or rearranged.

End the page with `<FinalCta :from-price="fromPrice" />`.

- [ ] **Step 5: Run the test to verify it passes**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php`
Expected: PASS (2 tests).

- [ ] **Step 6: Build and commit**

Run: `npm run build`, then `vendor/bin/pint --dirty --format agent`.

```bash
git add app/Http/Controllers/FeaturesController.php resources/js/Pages/Landing/Features.vue routes/web.php tests/Feature/MarketingPagesTest.php
git commit -m "feat(marketing): add the features page"
```

---

### Task 2: Integrations page (catalog-driven)

**Files:**
- Create: `app/Http/Controllers/IntegrationsController.php`
- Create: `resources/js/Pages/Landing/Integrations.vue`
- Modify: `routes/web.php`
- Test: `tests/Feature/MarketingPagesTest.php`

**Interfaces:**
- Consumes: `ConnectorCatalog::all()` — each entry has `type`, `label`, `category`, `icon`, `description`, `fields`.
- Produces: route `integrations.index` at `/integrations`; component `Landing/Integrations` with props `connectors: array<int, array{type: string, label: string, category: string, icon: string, description: string}>` and `fromPrice: int`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_integrations_page_renders_for_a_guest(): void
{
    $this->get('/integrations')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Landing/Integrations'));
}

public function test_integrations_page_lists_exactly_the_catalog_connectors_in_catalog_order(): void
{
    $this->get('/integrations')->assertInertia(fn ($page) => $page
        ->where('connectors', fn ($connectors) => $connectors->pluck('type')->all() === ConnectorCatalog::types())
        ->where('connectors', fn ($connectors) => $connectors->pluck('label')->all() === array_column(ConnectorCatalog::all(), 'label'))
    );
}

public function test_integrations_page_omits_connection_setup_fields(): void
{
    // `fields` are setup detail for the app, not marketing copy.
    $this->get('/integrations')->assertInertia(fn ($page) => $page
        ->where('connectors', fn ($connectors) => $connectors->every(fn ($connector) => ! array_key_exists('fields', $connector)))
    );
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php --filter=integrations`
Expected: FAIL — 404.

- [ ] **Step 3: Add the route and controller**

Route (marketing group, after `features.index`):

```php
Route::get('integrations', [IntegrationsController::class, 'index'])->name('integrations.index');
```

`app/Http/Controllers/IntegrationsController.php` — `index(): Response` maps `ConnectorCatalog::all()` through `array_diff_key($connector, ['fields' => null])` and narrows each entry to `type`, `label`, `category`, `icon`, `description` with `array_intersect_key`, then renders `Landing/Integrations` with `['connectors' => $connectors]`. Order is catalog order; do not sort.

- [ ] **Step 4: Write the page**

`resources/js/Pages/Landing/Integrations.vue`.

`<Head title="Integrations">` with description: "Connect REST/JSON APIs, PostgreSQL, MySQL, CSV uploads, SFTP, webhooks, Salesforce and Stripe. Schema is inferred on the way in."

Hero `<h1>`: "Point it at what you already run." Lede: one sentence naming the guarantee — schema is inferred on the way in, so nobody writes a mapping by hand, and the count of connectors is printed from `connectors.length`, never from prose.

Grouping: a `computed` that walks `connectors` once and returns `[{ category, connectors }]` preserving first-seen order (API, Database, File, Event, SaaS come from the catalog's own order). Each group is an `<h2>` plus a `<ul class="divide-y divide-border border-y border-border">` of `{ icon, label, description }` rows, styled like the `HowItWorks.vue` `<ol>` rows — not a grid of cards.

Closing block: "Not on the list?" → `route('contact.show')` link, and one sentence saying a REST/JSON connection covers the rest.

End with `<FinalCta :from-price="fromPrice" />` — the component requires `fromPrice`, so the controller payload includes `'fromPrice' => PlanCatalog::fromPrice()` and Step 1's first test asserts it with `->where('fromPrice', PlanCatalog::fromPrice())`.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php --filter=integrations`
Expected: PASS (4 tests including the `fromPrice` assertion).

- [ ] **Step 6: Build and commit**

Run: `npm run build`, then `vendor/bin/pint --dirty --format agent`.

```bash
git add app/Http/Controllers/IntegrationsController.php resources/js/Pages/Landing/Integrations.vue routes/web.php tests/Feature/MarketingPagesTest.php
git commit -m "feat(marketing): add the integrations page from the connector catalog"
```

---

### Task 3: Security page and the Privacy correction

**Files:**
- Create: `resources/js/Pages/Landing/Security.vue`
- Modify: `routes/web.php` (closure route, matching `legal.terms`/`legal.privacy`)
- Modify: `resources/js/Pages/Landing/Legal/Privacy.vue:42-46` and `:87-92`
- Test: `tests/Feature/MarketingPagesTest.php`

**Interfaces:**
- Produces: route `security.index` at `/security`; component `Landing/Security` with prop `fromPrice: int` (for `FinalCta`), rendered by a closure route — no controller, because nothing but the price is computed and the legal pages already use closures.

- [ ] **Step 1: Write the failing tests**

```php
public function test_security_page_renders_for_a_guest(): void
{
    $this->get('/security')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Landing/Security')
            ->where('fromPrice', PlanCatalog::fromPrice())
        );
}

public function test_privacy_page_does_not_claim_connection_credentials_are_encrypted(): void
{
    // Connection::config is a plain array cast, so this claim was false. It is a
    // live legal page: the guard exists so the sentence cannot come back
    // without the encryption cast landing first.
    $privacy = file_get_contents(resource_path('js/Pages/Landing/Legal/Privacy.vue'));

    $this->assertStringNotContainsString('credentials are encrypted', $privacy);
    $this->assertStringNotContainsString('stored encrypted', $privacy);
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php --filter=security` and `--filter=privacy`
Expected: the security test FAILs with 404; the privacy test FAILs on both assertions.

- [ ] **Step 3: Correct the Privacy copy**

Paragraph 5 in `Privacy.vue` becomes:

> Connection credentials you supply are used only to reach the source you configured and for no other purpose. You can revoke a connection at any time, which stops further access. A read-only account on your side is enough — Syntexis does not need write access to your systems.

Paragraph 11 (`## 11. Security`) becomes:

> Access is authenticated and authorised per workspace, access to a connected source is limited to the connection that owns it, and actions on connections and pipelines are written to an audit log. No system is perfectly secure, but we take these measures seriously and will notify affected users of a breach where the law requires it.

- [ ] **Step 4: Add the route and page**

Route inside the marketing group, next to the legal pages (add `use App\Support\PlanCatalog;` — `routes/web.php` does not import it yet):

```php
Route::get('security', fn () => Inertia::render('Landing/Security', [
    'fromPrice' => PlanCatalog::fromPrice(),
]))->name('security.index');
```

`resources/js/Pages/Landing/Security.vue` — `<Head title="Security">`, description "How Syntexis handles your data: workspace isolation, connection credentials, AI processing and payments."

Hero: "How we handle your data." Six sections, headings and claims fixed:

1. **Isolation** — every connection, pipeline, dataset and insight belongs to one workspace; every user belongs to one workspace; nothing is shared between workspaces.
2. **Credentials** — copy paragraph 5's corrected wording from Step 3 verbatim. No encryption claim.
3. **AI processing** — answering a copilot question sends relevant excerpts of your data to the AI provider configured for your workspace; an admin chooses the provider per workspace; with none configured the copilot is unavailable rather than quietly failing.
4. **Payments** — card details go to Stripe; we store plan and subscription status, not card numbers.
5. **Audit** — admins can see an audit log of actions on connections and pipelines, plus AI usage reporting.
6. **Reporting a concern** — "We do not hold SOC 2 or ISO 27001 yet. When we do, this page will say so." plus a link to `route('contact.show')`.

Use `Icon name="shield"` and `Icon name="layers"` sparingly as section marks — no badge graphics, no compliance checklist.

End with `<FinalCta :from-price="fromPrice" />`.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php`
Expected: PASS (all tests so far).

- [ ] **Step 6: Commit**

```bash
git add resources/js/Pages/Landing/Security.vue resources/js/Pages/Landing/Legal/Privacy.vue routes/web.php tests/Feature/MarketingPagesTest.php
git commit -m "feat(marketing): add security page and drop the false encryption claim"
```

---

### Task 4: About page

**Files:**
- Create: `resources/js/Pages/Landing/About.vue`
- Modify: `routes/web.php`
- Test: `tests/Feature/MarketingPagesTest.php`

**Interfaces:**
- Produces: route `about.index` at `/about`; component `Landing/About`, closure route, no props.

- [ ] **Step 1: Write the failing test**

```php
public function test_about_page_renders_for_a_guest(): void
{
    $this->get('/about')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Landing/About'));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php --filter=about`
Expected: FAIL — 404.

- [ ] **Step 3: Add the route and the page**

```php
Route::get('about', fn () => Inertia::render('Landing/About'))->name('about.index');
```

`resources/js/Pages/Landing/About.vue` — `<Head title="About">`, description "Why Syntexis exists: a small group of students building a product that tells you what changed instead of handing you another dashboard."

Hero `<h1>`: "Built because a dashboard is not an answer."

Three moves, in this order:

1. **The problem** — a dashboard tells you where to look, not what happened. The work of noticing stays with you, and it is the only part that cannot be scheduled.
2. **The bet** — the product should surface the change and what it means before you think to ask, with the rows it used named so you can check it.
3. **What that forced** — schema inference so nobody writes a mapping by hand; a copilot with read-only tools over your own workspace; insights that arrive with an owner instead of a red dot.

Then **Who we are**: a small group of students building Syntexis. Nothing more specific — no names, no photos, no city, no founding year, no headcount, no funding. If the operator supplies those later they replace this paragraph.

Close with a contact block: "Tell us what your data should be telling you" → `route('contact.show')`. No `FinalCta` on this page (an About page that ends in a sales pitch undercuts itself).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php --filter=about`
Expected: PASS.

- [ ] **Step 5: Build and commit**

Run: `npm run build`, then `vendor/bin/pint --dirty --format agent`.

```bash
git add resources/js/Pages/Landing/About.vue routes/web.php tests/Feature/MarketingPagesTest.php
git commit -m "feat(marketing): add the about page"
```

---

### Task 5: Changelog page and config

**Files:**
- Create: `config/changelog.php`
- Create: `app/Http/Controllers/ChangelogController.php`
- Create: `resources/js/Pages/Landing/Changelog.vue`
- Modify: `routes/web.php`
- Test: `tests/Feature/MarketingPagesTest.php`

**Interfaces:**
- Produces: route `changelog.index` at `/changelog`; component `Landing/Changelog` with prop `entries: array<int, array{date: string, title: string, tag: string, summary: string, items: array<int, string>}>`, sorted newest-first.

- [ ] **Step 1: Write the failing tests**

```php
public function test_changelog_page_renders_for_a_guest(): void
{
    $this->get('/changelog')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Landing/Changelog'));
}

public function test_changelog_entries_are_sorted_newest_first(): void
{
    $this->get('/changelog')->assertInertia(function ($page) {
        $dates = collect($page->toArray()['props']['entries'])->pluck('date')->all();
        $sorted = $dates;
        rsort($sorted);

        $this->assertSame($sorted, $dates);
    });
}

public function test_every_changelog_entry_carries_date_title_tag_and_summary(): void
{
    foreach (config('changelog.entries') as $entry) {
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $entry['date']);
        $this->assertStringStartsWith(date('Y-'), $entry['date'], 'An entry is dated in the past or future: dates are ship dates.');
        $this->assertNotSame('', trim($entry['title']));
        $this->assertNotSame('', trim($entry['tag']));
        $this->assertNotSame('', trim($entry['summary']));
    }
}

public function test_changelog_renders_an_empty_state_when_no_entries_exist(): void
{
    config(['changelog.entries' => []]);

    $this->get('/changelog')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('entries', []));
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php --filter=changelog`
Expected: FAIL — 404, and `config('changelog.entries')` is null.

- [ ] **Step 3: Write `config/changelog.php`**

Return `['entries' => [...]]`, seeded with the work that actually shipped in this repository, all dated `2026-12-11` (the date the history lands) — the checkout's `git log` shows the whole product landed that day, so the seed reads as a launch list:

```php
[
    'date' => '2026-12-11',
    'title' => 'The copilot remembers the conversation',
    'tag' => 'AI',
    'summary' => 'Chat turns are stored per workspace, so a thread survives a reload instead of starting over.',
    'items' => [
        'Chat history is scoped to your workspace and restored when you return.',
        'Empty replies from the provider are reported instead of rendering as a blank message.',
    ],
],
[
    'date' => '2026-12-11',
    'title' => 'Directives: what changed, and what to do about it',
    'tag' => 'Insights',
    'summary' => 'Trend, stock, margin and concentration checks run after ingest and arrive as cards you can dismiss.',
    'items' => [
        'Directive cards show the evidence they were built from.',
        'The weekly digest includes the top directives.',
    ],
],
[
    'date' => '2026-12-11',
    'title' => 'A dashboard that proposes its own layout',
    'tag' => 'Dashboard',
    'summary' => 'Widgets and arrangement are proposed from the shape of your data, and you accept or dismiss them.',
    'items' => [],
],
```

Comment at the top of the file: "Ship dates only — an entry appears when the thing ships, dated the day it landed. Never backfill a timeline."

- [ ] **Step 4: Write the controller and route**

```php
public function index(): Response
```

Reads `config('changelog.entries', [])`, sorts by `date` descending with `usort` (stable for equal dates — preserve the config order for same-day entries by comparing `strcmp($b['date'], $a['date'])`), and renders `Landing/Changelog` with `['entries' => $entries, 'fromPrice' => PlanCatalog::fromPrice()]`.

Route: `Route::get('changelog', [ChangelogController::class, 'index'])->name('changelog.index');`

- [ ] **Step 5: Write the page**

`resources/js/Pages/Landing/Changelog.vue` — `<Head title="Changelog">`, description "What shipped in Syntexis, dated the day it landed."

Hero `<h1>`: "What shipped." Lede: one line saying entries are dated when the work landed.

List: `divide-y divide-border border-y border-border`, each entry a two-column row (`sm:grid-cols-[9rem_minmax(0,1fr)]`), mono date in the left column, then an inline tag (`text-[11.5px] font-semibold text-accent` — an inline label, not a tracked ALL-CAPS eyebrow), title (`text-[16px] font-bold tracking-[-0.015em]`), summary, and optional `items` as a bulleted list of `text-[13.5px] text-muted-foreground`.

Empty state: when `entries.length === 0`, render "Nothing has shipped since this page went up." in place of the list — no heading over an empty container.

End with `<FinalCta :from-price="fromPrice" />`.

- [ ] **Step 6: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/MarketingPagesTest.php --filter=changelog`
Expected: PASS (4 tests).

- [ ] **Step 7: Build and commit**

Run: `npm run build`, then `vendor/bin/pint --dirty --format agent`.

```bash
git add config/changelog.php app/Http/Controllers/ChangelogController.php resources/js/Pages/Landing/Changelog.vue routes/web.php tests/Feature/MarketingPagesTest.php
git commit -m "feat(marketing): add the changelog with ship-date entries"
```

---

### Task 6: Header, footer, and the mobile menu

**Files:**
- Modify: `resources/js/Layouts/LandingLayout.vue` (whole header/footer block)
- Modify: `resources/js/Components/Landing/HowItWorks.vue` (one link to `/features`)
- Modify: `resources/js/Components/Landing/WhatYouGet.vue` (one link to `/security`)
- Modify: `resources/js/Pages/Landing/Index.vue` (cross-links section is optional; only if it reads better with one)
- Test: `resources/js/Layouts/__tests__/LandingLayout.test.js`

**Interfaces:**
- Consumes: routes `features.index`, `integrations.index`, `security.index`, `pricing.index`, `about.index`, `changelog.index`, `landing.index`, `contact.show`, `legal.terms`, `legal.privacy` — all present after Tasks 1–5.
- Produces: nothing imported elsewhere; `LandingLayout.vue` keeps its default-slot contract (`<main class="flex-1"><slot /></main>`).

- [ ] **Step 1: Write the failing test**

```js
// resources/js/Layouts/__tests__/LandingLayout.test.js
import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import LandingLayout from '../LandingLayout.vue';

const routeTable = {
    'landing.index': '/',
    'features.index': '/features',
    'integrations.index': '/integrations',
    'security.index': '/security',
    'pricing.index': '/pricing',
    'about.index': '/about',
    'changelog.index': '/changelog',
    'contact.show': '/contact',
    'legal.terms': '/terms',
    'legal.privacy': '/privacy',
    login: '/login',
    register: '/register',
};

function mountLayout() {
    return mount(LandingLayout, {
        slots: { default: '<p>page</p>' },
        global: {
            mocks: { route: (name) => routeTable[name] ?? `/${name}` },
            stubs: { Link: { template: '<a><slot /></a>' }, BrandLogo: true },
        },
    });
}

describe('marketing layout navigation', () => {
    it('links to every new page from the header or footer', () => {
        const hrefs = mountLayout().findAll('a').map((link) => link.attributes('href'));

        for (const path of ['/features', '/integrations', '/security', '/about', '/changelog', '/pricing']) {
            expect(hrefs).toContain(path);
        }
    });

    it('sends in-page anchors to the landing page rather than a bare hash', () => {
        const hrefs = mountLayout().findAll('a').map((link) => link.attributes('href'));

        expect(hrefs).toContain('/#how');
        expect(hrefs).not.toContain('#how');
    });

    it('keeps the mobile menu closed until the toggle is pressed, and closes it again', async () => {
        const wrapper = mountLayout();
        const toggle = wrapper.get('[data-nav-toggle]');

        expect(wrapper.find('[data-nav-panel]').exists()).toBe(false);

        await toggle.trigger('click');
        expect(wrapper.find('[data-nav-panel]').exists()).toBe(true);

        await toggle.trigger('click');
        expect(wrapper.find('[data-nav-panel]').exists()).toBe(false);
    });

    it('closes the mobile menu on Escape', async () => {
        const wrapper = mountLayout();

        await wrapper.get('[data-nav-toggle]').trigger('click');
        expect(wrapper.find('[data-nav-panel]').exists()).toBe(true);

        await wrapper.get('[data-nav-panel]').trigger('keydown', { key: 'Escape' });
        expect(wrapper.find('[data-nav-panel]').exists()).toBe(false);
    });
});
```

- [ ] **Step 2: Run it to verify it fails**

Run: `npx vitest run resources/js/Layouts/__tests__/LandingLayout.test.js`
Expected: FAIL — no `[data-nav-toggle]`, no `/#how` link.

- [ ] **Step 3: Rebuild the header**

Replace the `navLinks` array with route-name links:

```js
const navLinks = [
    { label: 'Features', routeName: 'features.index' },
    { label: 'Integrations', routeName: 'integrations.index' },
    { label: 'Security', routeName: 'security.index' },
    { label: 'Pricing', routeName: 'pricing.index' },
    { label: 'About', routeName: 'about.index' },
];
```

Render `:href="route(link.routeName)"`. Keep the `hidden md:flex` desktop nav and its existing classes.

Add, after the desktop nav and before the auth buttons:

```js
const menuOpen = ref(false);
```

plus a `keydown` listener registered in `onMounted` and removed in `onBeforeUnmount` that sets `menuOpen.value = false` on `Escape`. A `data-nav-toggle` button, `md:hidden`, `aria-expanded="menuOpen"`, `aria-controls="marketing-nav-panel"`, showing `Icon name="menu"` when closed and `Icon name="x"` when open, with `aria-label="Menu"` / `"Close menu"`. Panel: `v-if="menuOpen"`, `data-nav-panel`, `id="marketing-nav-panel"`, full-width below the `h-16` header row, `border-t border-border bg-background`, links in the same `text-[13.5px] font-medium` treatment at `py-3`, plus Sign in and Start free. Each panel link sets `menuOpen = false` on click.

- [ ] **Step 4: Rebuild the footer**

Replace `footerLinks` with three groups, matching the spec:

```js
const footerGroups = [
    { title: 'Product', links: [
        { label: 'Features', routeName: 'features.index' },
        { label: 'Integrations', routeName: 'integrations.index' },
        { label: 'Security', routeName: 'security.index' },
        { label: 'Pricing', routeName: 'pricing.index' },
        { label: 'Changelog', routeName: 'changelog.index' },
        { label: 'How it works', href: route('landing.index') + '#how' },
    ] },
    { title: 'Company', links: [
        { label: 'About', routeName: 'about.index' },
        { label: 'Contact', routeName: 'contact.show' },
    ] },
    { title: 'Legal', links: [
        { label: 'Terms', routeName: 'legal.terms' },
        { label: 'Privacy', routeName: 'legal.privacy' },
    ] },
];
```

Links carry `routeName` or `href`; render `:href="link.routeName ? route(link.routeName) : link.href"`. `How it works` must produce `/#how` (concatenating `route('landing.index')`, never a literal `#how`). Group headings: `text-[11.5px] font-semibold text-foreground`. Layout: brand row first (logo, wordmark, copyright, and the **Sign in** link, which stays in that row as the spec requires), then the three groups in `grid grid-cols-2 gap-8 sm:grid-cols-3`.

- [ ] **Step 5: Cross-link the landing page**

- In `HowItWorks.vue`, the "Insights" step gets a `Link :href="route('features.index')"` reading "See what each step produces" under the `<ol>`.
- In `WhatYouGet.vue`, the "breakage" item gets a `Link :href="route('security.index')"` reading "How we handle your data" beneath its body copy.

Both use `text-[13px] font-semibold text-accent hover:underline`. Do not restructure either section.

- [ ] **Step 6: Run the tests to verify they pass**

Run: `npx vitest run resources/js/Layouts/__tests__/LandingLayout.test.js` — expect PASS (4 tests).
Run: `npx vitest run` — expect the existing suite still green.

- [ ] **Step 7: Commit**

Run `npm run build` first.

```bash
git add resources/js/Layouts/LandingLayout.vue resources/js/Layouts/__tests__/LandingLayout.test.js resources/js/Components/Landing/HowItWorks.vue resources/js/Components/Landing/WhatYouGet.vue
git commit -m "feat(marketing): rework the header and footer around the new pages"
```

---

### Task 7: Sitemap, robots, and host isolation

**Files:**
- Create: `app/Support/MarketingPages.php`
- Create: `app/Http/Controllers/SitemapController.php`
- Create: `app/Http/Controllers/RobotsController.php`
- Modify: `routes/web.php` (two routes: `sitemap` inside the marketing group, `robots` outside both groups)
- Delete: `public/robots.txt`
- Test: `tests/Feature/LandingRoutingTest.php` (extend)
- Test: `tests/Feature/SitemapAndRobotsTest.php` (create)

**Interfaces:**
- Produces: `MarketingPages::paths(): array<int, string>` — route names in canonical order; `route('sitemap')` at `/sitemap.xml`; route `robots` at `/robots.txt`.

- [ ] **Step 1: Write the failing tests**

```php
// tests/Feature/SitemapAndRobotsTest.php
namespace Tests\Feature;

use App\Support\MarketingPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapAndRobotsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_lists_every_marketing_page_once(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', $response->headers->get('Content-Type'));

        $body = $response->getContent();

        foreach (MarketingPages::paths() as $routeName) {
            $this->assertSame(1, substr_count($body, route($routeName)), "Sitemap is missing {$routeName}.");
        }
    }

    public function test_sitemap_covers_the_five_new_pages(): void
    {
        $body = $this->get('/sitemap.xml')->getContent();

        foreach (['/features', '/integrations', '/security', '/about', '/changelog'] as $path) {
            $this->assertStringContainsString($path, $body);
        }
    }

    public function test_marketing_host_robots_allows_crawling_and_names_the_sitemap(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertStringContainsString('Allow: /', $response->getContent());
        $this->assertStringContainsString(route('sitemap'), $response->getContent());
    }

    public function test_app_host_robots_disallows_crawling(): void
    {
        config(['app.domains.marketing' => 'test.local']);

        $this->get('http://app.test.local/robots.txt')
            ->assertOk()
            ->assertSeeText('Disallow: /')
            ->assertDontSee('Sitemap:');
    }
}
```

Extend `tests/Feature/LandingRoutingTest.php`:

```php
public function test_new_marketing_pages_resolve_without_domain_config(): void
{
    config(['app.domains.app' => null, 'app.domains.marketing' => null]);

    foreach (['/features', '/integrations', '/security', '/about', '/changelog', '/sitemap.xml'] as $path) {
        $this->get($path)->assertOk();
    }
}

public function test_new_marketing_pages_are_not_served_on_the_app_host(): void
{
    $this->bootWithDomains(app: 'app.test.local', marketing: 'test.local');

    foreach (['/features', '/integrations', '/security', '/about', '/changelog'] as $path) {
        $this->get('http://app.test.local'.$path)->assertNotFound();
    }
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/SitemapAndRobotsTest.php tests/Feature/LandingRoutingTest.php`
Expected: FAIL — 404 on `/sitemap.xml`; `/robots.txt` still serves the static file with no `Sitemap:` line; the app-host robots test gets `Allow: /`.

- [ ] **Step 3: Write `app/Support/MarketingPages.php`**

```php
public static function paths(): array
```

Returns, in this order: `landing.index`, `features.index`, `integrations.index`, `security.index`, `about.index`, `changelog.index`, `pricing.index`, `contact.show`, `legal.terms`, `legal.privacy`. One source of truth used by the sitemap; nothing else hardcodes this list.

- [ ] **Step 4: Write the sitemap**

`SitemapController::__invoke(): Response` builds `<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">` with one `<url><loc>{route($name)}</loc></url>` per path — escaped with `e()` — and returns `response($xml, 200, ['Content-Type' => 'application/xml'])`. No `lastmod`: it would be made up.

Route inside the marketing group: `Route::get('sitemap.xml', SitemapController::class)->name('sitemap');`

- [ ] **Step 5: Write robots and delete the static file**

`RobotsController::__invoke(Request $request): Response`. If `config('app.domains.marketing')` is set and `$request->getHost()` is not the marketing host, return `"User-agent: *\nDisallow: /\n"`. Otherwise return the same header plus `Sitemap: {route('sitemap')}`.

Route outside both domain groups (next to the Stripe webhook route, with a comment saying why):

```php
// One robots file per host, written from config: a static file in public/ is
// served before PHP and cannot tell the marketing host from the app host.
Route::get('robots.txt', RobotsController::class)->name('robots');
```

Then `git rm public/robots.txt`.

- [ ] **Step 6: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/SitemapAndRobotsTest.php tests/Feature/LandingRoutingTest.php`
Expected: PASS (all).

- [ ] **Step 7: Commit**

Run `vendor/bin/pint --dirty --format agent`.

```bash
git add app/Support/MarketingPages.php app/Http/Controllers/SitemapController.php app/Http/Controllers/RobotsController.php routes/web.php tests/Feature/SitemapAndRobotsTest.php tests/Feature/LandingRoutingTest.php
git rm --cached public/robots.txt 2>/dev/null; git add -A public/robots.txt
git commit -m "feat(marketing): add sitemap and per-host robots"
```

---

### Task 8: Full verification

**Files:** none created; fixes only.

- [ ] **Step 1: Run the whole PHP suite**

Run: `php artisan test --compact`
Expected: PASS. A failure in `PricingPageTest`, `LegalPagesTest`, or `ContactLeadTest` means a layout or route change leaked outside the marketing pages — fix it, do not adjust those tests.

- [ ] **Step 2: Run the whole JS suite**

Run: `npx vitest run`
Expected: PASS.

- [ ] **Step 3: Build**

Run: `npm run build`
Expected: succeeds, no "Unable to locate file in Vite manifest".

- [ ] **Step 4: Walk the five pages in a browser**

Start `composer run dev`, then visit `/features`, `/integrations`, `/security`, `/about`, `/changelog`, plus `/` at a 390px viewport width. Check: the mobile menu opens, closes on a link, and closes on Escape; no horizontal overflow; every footer link lands on a real page; the footer's "How it works" lands on `/#how` with the section in view; the Security page contains no encryption claim and no compliance badge; the changelog shows three entries dated 2026-12-11.

- [ ] **Step 5: Format and commit any fixes**

Run `vendor/bin/pint --dirty --format agent` and commit with `fix(marketing): …` describing what the walk found.

---

## Follow-up work (not in this plan)

- **Encrypt connection credentials at rest.** `Connection::config` is a plain `array` cast. Add `encrypted:array`, a migration for existing rows, and a test — then the Privacy and Security pages may claim encryption again.
- **Docs.** No help/docs surface exists; the footer's Product column is where a link will go once there is one.
- **About's identity paragraph** — names, location, founding year, hiring status, when the operator supplies them.
