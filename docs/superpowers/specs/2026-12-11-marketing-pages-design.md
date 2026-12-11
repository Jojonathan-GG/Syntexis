# Syntexis Marketing Pages — Design

Date: 2026-12-11
Scope: five new public marketing pages (Features, Integrations, Security, About,
Changelog), a header/footer that can hold them, and the SEO plumbing that makes
them findable. Builds on `2026-12-08-landing-page-design.md`.

## 1. Intent

Syntexis is sold self-serve and has no customers to cite yet. Right now the
marketing site is one long landing page plus pricing, contact, and the two legal
pages. A visitor who wants detail before signing up has nowhere to go, and a
buyer who asks "how do you handle my data?" has to email us.

The job of these five pages is to answer the questions a cold visitor asks after
the landing page, without inventing proof we do not have:

- What does it actually do, feature by feature? → **Features**
- Does it connect to what I run? → **Integrations**
- Can I trust it with credentials and customer data? → **Security**
- Who is behind this? → **About**
- Is it alive / being worked on? → **Changelog**

The chosen scope is the standard SaaS marketing set minus the pages that would be
empty shells (Blog, Docs, Customers, Careers, Status), which were dropped on
purpose — an empty blog or a case-study page with no customers reads worse than
no page at all.

## 2. Goals, non-goals, anti-goals

### Goals

- Each new page earns its place: it says something true and specific that the
  landing page does not.
- Pages that describe things the product knows (`Integrations`, `Changelog`) are
  driven by that data — `App\Services\ConnectorCatalog` and
  `config/changelog.php` — never by retyped copies that can drift.
- The header works with five destinations and, for the first time, on a phone.
- One design system: the new pages reuse the landing vocabulary — `max-w-6xl`,
  `border-b border-border` sections, `text-[28px]/[34px]` extrabold tight
  tracking, mono numerals, `Icon` names already registered in
  `resources/js/Components/Ui/Icon.vue`.
- Every new page sets its own `<Head>` title and meta description, and all
  marketing URLs appear in a sitemap.
- `php artisan test` and `npm run build` stay green.

### Non-goals

- No CMS, no database-backed content, no admin editing surface. Copy lives in
  Vue components; `changelog` and plans-style data live in `config/`. (Carried
  forward from the landing spec.)
- No blog, docs app, status page, careers page, or customer/testimonial section.
- No testimonials, logos, customer counts, uptime numbers, or compliance badges
  that are not true today.
- No changes to the authenticated app, its routes, or its design.
- No split of the landing page into separate pages. `/` keeps its full sequence.
- No new JS dependencies.

### Anti-goals — this is a failure if

- A new page states something the code does not do (see the credential-encryption
  finding in §5 — this is the concrete risk).
- A new page is a hero, three icon cards, and a "coming soon".
- `Integrations` lists a connector that `ConnectorCatalog::all()` does not have,
  or omits one it does.
- The header nav overflows, wraps, or is unreachable on a phone.
- Marketing links from a subpage point at `#pricing` / `#how` and land nowhere
  because the visitor is not on `/`.

## 3. Current state

| Path | Route name | Component |
|---|---|---|
| `/` | `landing.index` | `Pages/Landing/Index.vue` |
| `/pricing` | `pricing.index` | `Pages/Landing/Pricing.vue` |
| `/contact` | `contact.show` | `Pages/Landing/Contact.vue` |
| `/terms` | `legal.terms` | `Pages/Landing/Legal/Terms.vue` |
| `/privacy` | `legal.privacy` | `Pages/Landing/Legal/Privacy.vue` |

- All marketing routes sit in one `Route::domain(config('app.domains.marketing'))`
  group in `routes/web.php`; the app lives in the second group on
  `app.domains.app`. `RedirectAuthenticatedFromLanding` middleware is on
  `landing.index` only.
- `resources/js/Layouts/LandingLayout.vue` holds the header and footer. Both nav
  lists are inline arrays; the header nav is `hidden md:flex` with **no mobile
  fallback**, and the `#how` / `#pricing` hrefs only work on `/`.
- `public/robots.txt` is `Disallow:` with no sitemap reference; no sitemap route
  exists.
- Tests that cover this ground: `tests/Feature/LandingRoutingTest.php`,
  `LandingPageTest.php`, `PricingPageTest.php`, `LegalPagesTest.php`,
  `ContactLeadTest.php`.
- `resources/js/Pages/__tests__` exists and vitest is configured
  (`resources/js/**/__tests__/**/*.test.js`, jsdom).

## 4. Approaches considered

### A. Static Vue pages, copy inline; data-driven only where the product owns the data — **chosen**

Four pages are components with their copy in the file (`Features`, `Security`,
`About`), matching `HowItWorks.vue` / `WhatYouGet.vue`. Two are fed by data:
`Integrations` from `ConnectorCatalog::all()`, `Changelog` from a new
`config/changelog.php`.

- **Trade-off:** a code change to edit copy or post a changelog entry.
- **Why it wins:** it is the convention the landing page already set ("no CMS"),
  and it makes drift impossible for the two pages where drift would be a lie.
  `plans` already shows the pattern: cards render `config/plans.php` verbatim and
  `LandingPageTest` asserts it.

### B. All five pages static, integrations listed by hand

Simplest to write, but the integration list is exactly the kind of copy that
rots: someone adds a connector to `ConnectorCatalog` and the marketing page
starts understating the product; someone removes one and the page is now false.
Rejected.

### C. Bring in a CMS or MDX files per page

Solves a problem we do not have yet (non-developers editing copy) at the cost of
a dependency and a build pipeline. Rejected; revisit if marketing copy starts
changing weekly.

### Nav shape

- **Flat header of five links** (`Features`, `Integrations`, `Security`,
  `Pricing`, `About`), `Changelog` in the footer. **Chosen** — a dropdown for
  five items is more chrome than content, and it keeps the header to what fits
  at `md`.
- A "Product" dropdown grouping Features/Integrations/Security/Changelog: more
  standard at scale, but adds a reka-ui popover and a hover-intent decision for
  four links. Rejected for now.
- Anchors-only header (status quo): cannot reach the new pages. Rejected.

## 5. Constraints and findings

- **Marketing host split.** New routes go inside the existing marketing domain
  group. Tests must assert they 404 on the app host, as `LandingRoutingTest`
  already does for `/contact`.
- **Anchor links must be absolute.** Any link to a landing section from a
  subpage becomes `route('landing.index') + '#how'`. The header's `Pricing` link
  now goes to `route('pricing.index')` (a real page), not `#pricing`.
- **Credential encryption — resolved: option (2), soften the copy.**
  `resources/js/Pages/Landing/Legal/Privacy.vue` claims connection credentials
  are encrypted. In code, `App\Models\Connection` casts `config` to `array`
  (plain JSON); the only `encrypted` cast in the app is `AiSetting::$api_key`. The
  claim is **not true today**, so the operator chose to soften it rather than
  take on the encryption change here. Both paragraphs move together
  (`Privacy.vue` §5 "stored encrypted", §11 "credentials are encrypted") and get
  replacement wording that describes what is actually true: credentials are
  used only to reach the source you configured, a connection can be revoked at
  any time, each workspace is isolated, and a read-only account is enough.
  Making the claim true — `encrypted:array` on `Connection::config`, a migration
  for existing rows, a test — is real follow-up work, not part of this change.
  The Security page copies the softened claims, not the old ones.
- **AI processing claims** must match what the app actually does: the provider is
  configured per workspace in admin (`AiSetting`), excerpts are sent to it, and
  the feature is unavailable when no provider is configured. No "your data never
  leaves" claims.
- **The claim is in two places.** `Privacy.vue` paragraph 5 ("stored
  encrypted") and paragraph 11 ("credentials are encrypted"). Both have to move
  together — softening one leaves the other false. The operator has approved
  softening; the builder writes the replacement wording, keeping it a statement
  of access control rather than a security guarantee.
- **Icons.** `ConnectorCatalog` entries carry icons (`api`, `database`, `file`,
  `folder`, `bolt`, `cloud`, `card`) that all exist in `Icon.vue`. New page
  chrome should draw from the registered names; adding a new icon means adding
  it to `Icon.vue`'s map.
- **Tone.** Copy is plain, specific, and unsentimental — no "supercharge",
  no invented metrics, no ALL-CAPS eyebrows (existing anti-goal).

## 6. The pages

Section headings below are content decisions for the builder to flesh out;
the counts and data sources are fixed.

### 6.1 Features — `/features`, `features.index`

`Pages/Landing/Features.vue`, controller `FeaturesController` (returns the page
plus `fromPrice` for the closing CTA). Copy inline in the component.

Title: "Everything between a source and an answer."

Six capability blocks, taken from what actually ships (README feature table),
each with the same fragment surface used in `HowItWorks.vue`:

| Block | Real detail to use |
|---|---|
| Connections | 8 source types incl. PostgreSQL, MySQL, REST/JSON, CSV, SFTP, webhook, Salesforce, Stripe; schema inferred on the way in |
| Pipelines | schedule-driven, run history, per-run status, manual run, pause/toggle |
| Datasets | canonical records, schema inference, per-column profiling |
| Insights | metrics, anomaly alerts with acknowledgement, weekly digest email |
| Copilot | streaming chat + one-shot analysis over read-only tools on your own data |
| Adaptive dashboard | AI-proposed widgets and layout, accept / dismiss / rearrange |

Ends with `FinalCta`.

### 6.2 Integrations — `/integrations`, `integrations.index`

`Pages/Landing/Integrations.vue`, controller `IntegrationsController`.

Payload: `ConnectorCatalog::all()` mapped to
`{type, label, category, icon, description}` — `fields` is deliberately dropped,
it is setup detail for the app, not marketing copy.

Layout: grouped by `category` in catalog order (API, Database, File, Event,
SaaS), each group a rules-divided list — icon, label, description — matching the
`HowItWorks` `<ol class="divide-y divide-border">` treatment rather than a grid
of cards. Counts come from the payload, not from prose.

Closing rule: "Not on the list?" → contact form. No "coming soon" list.

Test asserts the page renders exactly the catalog's types, in order, with
`fields` absent.

### 6.3 Security — `/security`, `security.index`

`Pages/Landing/Security.vue`, controller `SecurityController`, copy inline.

Title: "How we handle your data."

Sections, each limited to what the code does today:

1. **Isolation** — every connection, pipeline, dataset, insight is scoped to one
   organization; users belong to one organization.
2. **Credentials** — you supply them, you can revoke a connection, and a
   read-only database user is enough. *(No encryption-at-rest claim — see §5.)*
3. **AI processing** — the provider is configured per workspace by an admin;
   relevant excerpts go to it to answer a request; with no provider configured
   the copilot is unavailable rather than silently failing.
4. **Payments** — Stripe/Cashier; we store plan and subscription status, not card
   numbers.
5. **Audit** — admin audit log and AI usage reporting.
6. **Reporting a concern** — contact route, and a plain sentence that we do not
   hold certifications (SOC 2 / ISO) yet, so nobody has to infer it.

`FinalCta` at the end. No badges, no logos, no checklist graphics implying
certification.

### 6.4 About — `/about`, `about.index`

`Pages/Landing/About.vue`, controller `AboutController`, copy inline.

Title: "Built because a dashboard is not an answer."

The page is narrative, not a company fact sheet. Who we are: a small group of
students building Syntexis — that is the one identity fact that is true, so it
carries the page. What the page says: the problem (dashboards tell you where to
look, not what happened), the bet (the product should surface the change and the
meaning unprompted), and what that forces on the build (schema inference so
nobody writes mappings, read-only copilot tools, insights with owners). Then a
short "how to reach us" block pointing at the contact form.

The operator's instruction is to write the About copy rather than wait for
facts. That does not extend to inventing verifiable company details: no named
founders, no headshots, no city, no founding year, no funding, no headcount, no
advisor logos. Years, places, and people are exactly what a reader checks. When
the operator supplies them, they drop into the marked slot; until then the page
says "a group of students" and nothing more specific.

The rule is the same one the Security page lives by: anything that reads as a
factual claim about the company has to be one of the two things we actually know
— a group of students, and why the product exists.

### 6.5 Changelog — `/changelog`, `changelog.index`

`Pages/Landing/Changelog.vue`, controller `ChangelogController` reading
`config/changelog.php`, new `config/changelog.php` file.

Entry shape:

```php
[
    'date' => '2026-12-11',        // ISO date, sorted descending by the controller
    'title' => 'Copilot remembers your conversation',
    'tag' => 'AI',                  // short label, not a category system
    'summary' => 'One line on what changed for the user.',
    'items' => ['...', '...'],      // optional detail bullets
]
```

Dates are real ship dates, never invented to make a timeline look longer. This
checkout's whole history lands on 2026-12-11, so the seed reads as what it is —
a launch list of the work that exists (AI chat persistence, data directives, the
A2UI dashboard), all dated the day it landed. Rule for the future: an entry
ships when the thing ships, dated that day. An empty or one-entry changelog is
acceptable; a backfilled one is not.

Layout: a rules-divided list, mono date in the left column, title + summary on
the right — the same two-column rules treatment as the pricing and how-it-works
sections.

## 7. Layout changes — `resources/js/Layouts/LandingLayout.vue`

- `navLinks` becomes `Features`, `Integrations`, `Security`, `Pricing`
  (→ `pricing.index`), `About`. `Changelog` moves to the footer.
- Landing anchors survive as `route('landing.index') + '#how'` for in-page use;
  the header no longer carries `#how`.
- **Mobile menu:** a disclosure button (`Icon name="menu"` / `"x"`, `md:hidden`)
  toggling a full-width panel under the header with the same links plus Sign in.
  Plain `ref` + `v-if`, no popover library. Closes on navigation and on `Escape`.
  Header height stays `h-16`; the panel sits below it and must not trap scroll.
- **Footer:** brand + copyright row stays, links group into three labelled
  columns — Product (Features, Integrations, Security, Pricing, Changelog) /
  Company (About, Contact) / Legal (Terms, Privacy) — with Sign in kept in the
  brand row. Stacked on mobile, three columns from `sm`.
- **`How it works` survives in the footer**, pointing at
  `route('landing.index') + '#how'`. It leaves the header (five page links use
  the space), but the landing section keeps a site-wide entry point rather than
  becoming reachable only by scrolling to it.

## 8. SEO

- Each new page sets `<Head title="…">` with a `<meta name="description">`
  child. Nothing in the app emits a description today, so these are the first
  instances — there is no existing pattern to copy, only `Pricing.vue`'s bare
  `<Head title>`.
- New route `sitemap.xml` (`sitemap`) in the marketing group, returning XML
  built from one in-code list of marketing paths and `route()` for absolute URLs
  (so the host follows `app.domains.marketing` in every environment). `lastmod`
  is omitted rather than faked.
- **`robots.txt` becomes a route, and the static file is deleted.**
  `public/robots.txt` is served by the web server before PHP ever runs, so it
  cannot know the marketing host, and one tracked file would be served on both
  hosts. Instead: delete `public/robots.txt` and answer `/robots.txt` in each
  domain group — marketing returns `Allow: /` plus
  `Sitemap: {route('sitemap')}`, the app host returns `Disallow: /`. The app host
  is entirely authenticated (`/dashboard`, `/profile`, `/login`), so nothing on
  it should be indexed; allowing it today is an oversight, not a decision.

## 9. Tests

Feature tests (PHPUnit, narrow):

- `tests/Feature/MarketingPagesTest.php`
  - each new route returns 200 for a guest and renders the expected Inertia
    component;
  - `Integrations` payload equals the catalog's `type` order and carries no
    `fields` key;
  - `Changelog` entries are sorted newest-first and every entry has
    `date`, `title`, `summary`;
  - `Features` passes `fromPrice` from `PlanCatalog::fromPrice()`.
- `tests/Feature/LandingRoutingTest.php` (extend)
  - the five new paths resolve with no domain config;
  - they 404 on the app host;
  - `sitemap.xml` returns 200, is XML, and lists every marketing path including
    the five new ones;
  - `/robots.txt` allows the marketing host, names the sitemap there, and
    disallows the app host.
- `tests/Feature/AboutAndSecurityPagesTest.php` — optional; only if there is a
  server-side assertion worth making. The copy itself is not tested.

No vitest tests: the pages are static shells, and `LandingLayout`'s mobile
toggle is the only logic — covered by a single jsdom test only if the plan finds
the toggle hard to verify by hand.

## 10. What is left to the builder

- Section headings and body copy for Features, Security, About (subject to §5
  and §6.4 constraints).
- Exact changelog seed entries and their wording.
- The mobile-menu interaction details (transition, focus handling) beyond the
  requirements above.
- Whether `FinalCta` appears on every new page or only Features/Security.
- Where the new pages are cross-linked from the landing page itself (one link
  per relevant section is expected; the landing sequence does not change).
