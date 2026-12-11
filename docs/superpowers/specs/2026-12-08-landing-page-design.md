# Syntexis Landing Page — Design

Date: 2026-12-08
Scope: new public landing page at the apex domain; existing app moves to the `app.` subdomain.

## 1. Intent

Syntexis is pre-traction: no customers yet. The landing page's job is to attract
clients and convert them — every tier is priced and self-serve, with a
"contact us" path only for teams that need a quote and an enterprise line below
the tiers. The page must also make the product's promise legible to a cold
visitor in one screen.

The chosen hero promise: **"Insights, not dashboards."** — the outcome is
insights, and the name of the enemy is dashboard fatigue.

## 2. Goals, non-goals, anti-goals

### Goals
- A cold visitor understands what Syntexis does and wants an account within
  one screen.
- Pricing is concrete: three real numbers, no "contact us" wall between the
  visitor and the product.
- Page pricing and app billing agree: `config/plans.php` and the Stripe price
  env vars are reconciled to the page's tiers as part of this project.
- The page reuses the existing Ledger design system (tokens, shadcn-vue
  primitives) — one design system, two registers: quiet for data surfaces,
  expressive for first-impression surfaces.
- Auth survives the domain split (login on the app subdomain, landing on the
  apex, no session breakage).

### Non-goals
- No proof section of testimonials, metrics, or invented customers (the
  real-brand logo carousel in §5/Visual direction is the operator-approved
  exception).
- No demo-booking calendar. "Talk to us" is a contact path, not scheduling.
- No changes to the authenticated app's pages, routes, or behaviour — the app
  moves to the `app.` subdomain wholesale.
- No CMS. Copy lives in the page component; a developer edits it.

### Anti-goals — this is a failure if
- The landing page looks like a different product from the app (same failure
  mode the UI overhaul spec called out for auth screens).
- The pricing section reads as three identical grey cards.
- The hero is a stock gradient, a big number with a small label, or a tracked
  ALL-CAPS eyebrow — the generic treatments the frontend-design guidance warns
  against.
- The hero is a stock gradient, a big number with a small label, or a tracked
  ALL-CAPS eyebrow — the generic treatments the frontend-design guidance warns
  against.
- The visitor can no longer log in after the domain split (broken sessions).
- `npm run build` or `php artisan test` goes red at any task boundary.

## 3. Approaches considered

### A. One app, subdomain routing (chosen)
Keep the single Laravel app. Public landing routes live on the apex domain;
everything that exists today moves under an `app.` subdomain route group
behind auth. Session and cookie config updated so auth survives across
subdomains.

- **Trade-off:** domain-level routing config is the fiddliest part (local dev
  needs both hostnames resolvable), but it is one codebase, one deploy, one
  design system, and the pricing/plan logic already lives in the app
  (Cashier).
- **Why it wins:** every alternative duplicates the design system or adds a
  second deploy target, both of which cost more than the routing config.

### B. Separate marketing app/site
A second Laravel (or static) codebase just for the landing page.

- **Rejected:** two places to keep design tokens, fonts, and copy in sync.
  For one page plus a footer, that overhead buys nothing.

### C. Single domain, landing at `/`
Keep everything on one host; the landing page takes `/` and the dashboard
keeps `/dashboard`.

- **Rejected:** the operator explicitly wants the dashboard under
  `app.syntexis.{domain}`. Also, the root `/` route is currently the
  authenticated dashboard route (`Route::get('/', ...) → dashboard`), so this
  path touches more existing behaviour, not less.

## 4. Routing & domain split

- `syntexis.{domain}` (apex, and `localhost` in dev): public routes only —
  landing page, contact/quote form, legal pages.
- `app.syntexis.{domain}`: everything that exists today, unchanged, behind
  the same `auth`/`verified` middleware.
- Implementation: a `Route::domain(...)` split keyed off config
  (`config/app.php` → `app_domain`, `marketing_domain`), `.env`-driven so dev
  (`localhost` for both) and production (`syntexis.com` / `app.syntexis.com`)
  differ without code changes.
- `SESSION_DOMAIN` becomes `.{domain}` so the session cookie spans subdomains;
  `APP_URL` and the Inertia `shared` URLs follow the split. CSRF/`stateful`
  config checked for the same.
- The current root-route dashboard (`Route::get('/', [DashboardController…])`)
  moves under the app domain group; the apex `/` becomes the landing page.
- Local dev: both hostnames must resolve. Documented in the plan (hosts-file
  entries or `valet`/`herd` domain) — not a code concern, but a setup step the
  plan must include.

## 5. Page structure

```
[nav: wordmark · Product · Pricing · Sign in · Start free (solid)]

HERO
  "Insights, not dashboards."
  sub-line: "Syntexis connects your data sources, runs your pipelines,
  and surfaces what matters — automatically."
  [Start free]  [Talk to us]
  → the one memorable element: a field of randomized numbers that
    coalesces into a structured insight (see Visual direction)

HOW IT WORKS — Connect · Pipeline · Insight
  three steps shown with real UI fragments (connection form, pipeline run,
  insight card) — the same three words as the app's own nav

LOGO CAROUSEL — real-brand wordmarks, slow continuous scroll (see note
  in Visual direction)

WHAT YOU GET
  AI copilot · adaptive dashboard · alerts
  each shown as a real UI fragment, not icon + paragraph

PRICING
  ribbon: "Free forever, no card."
  Pro $19        Pro Plus $29      Apex $50
  [Start free]   [Start free]      [Start free]

  ↳ Running something bigger? Talk to us about Enterprise. [Contact us]

FINAL CTA + footer (minimal: wordmark, Product, Pricing, Sign in, legal)
```

### Copy voice
Plain, outcome-first, no jargon the product doesn't use. The pricing tiers are
named **Pro, Pro Plus, Apex** (operator's choice). Solo/self-serve is the
default story; Enterprise is the escape hatch, one line, not a fourth card.

Free tier framing on the page: "Free forever, no card." Caps on the free tier
(1 connection, capped insights/copilot usage) are a billing-side concern; the
landing page states the promise, not the limits — limits appear in-app where
they're real.

### Visual direction
The landing page is the **expressive register** of the Ledger system (same
tokens as the auth screens' intent, not the quiet data surfaces):
- Ledger palette: warm off-white `#FAFAF8` base, near-black `#14161A`, rust
  accent `#D6462F`; dark-mode equivalents preserved.
- Inter + JetBrains Mono carried over; tabular numerals in pricing.
- **Hero animation (operator-specified):** a field of randomized numbers —
  flickering, noisy, unordered — that progressively coalesces into a
  structured form (a chart taking shape, or the numbers resolving into one
  highlighted insight). The metaphor is the product: Syntexis cuts through
  noise and numbers to find the insight. This is the page's one orchestrated
  moment, guarded by `prefers-reduced-motion` (static end-state shown
  instead). Scattered per-section entrances and hover-on-every-card effects
  stay out.
- Structural honesty in the How-it-works section: it is a genuine sequence
  (connect → pipeline → insight), so sequential treatment is earned, not
  decorative numbering.
- **Logo carousel (operator-specified):** a scrolling strip of *real* brand
  wordmarks — recognizable companies — implying adoption. The operator has
  explicitly approved this as fictional usage (school project); it must use
  real brand names, not invented ones. Implementation: text-set wordmarks or
  simple marks, continuous slow scroll, static on reduced-motion. No
  testimonials or metrics attached — the strip stands alone.

## 6. Backend surface (deliberately small)

- A `LandingPageController` (or closure) serving Inertia `Pages/Landing/Index.vue`;
  no data props needed on day one.
- A contact/quote route + form (stores a lead or mails the team — decided in
  the plan; either satisfies "Talk to us").
- Legal pages: bare Inertia pages with copy, linked from the footer.
- No models beyond the lead table (§6.2). Billing **is** in scope, but only
  the plan reconciliation in §6.1 — not the free-tier enforcement work.

## 6.1 Plan reconciliation (in scope)

The page shows **Pro $19 / Pro Plus $29 / Apex $50** (operator-decided).
`config/plans.php` currently defines Free / Pro $29 / Scale $99 / Internal,
with Stripe price env vars pointing at those products. This project updates
the plan config (names, prices, limits mapping) and the Stripe price env
vars so page and checkout agree. Free and Internal plans remain; Free is the
"Start free" tier. Whether existing Stripe products need recreating in the
Stripe dashboard (prices are immutable) is a launch-checklist item the plan
must spell out.

## 6.2 Talk to us page

A dedicated public page (`/contact`) with a form: name, work email, company,
message (plus a what-do-you-need selector if the builder finds it natural).
Submission stores a lead row (new `leads` table — the one migration this
project needs) and attempts a mail notification to the team when mail is
configured; if mail is not configured, the row alone is the record — nothing
bounces. Deliverability/SPF for the team inbox is a launch checklist item.

## 6.3 Legal pages

Terms of Service and Privacy Policy pages, generated from a reputable
generator/template **then reviewed and owned by the operator** — the build
ships generated drafts, the operator's review is a launch checklist item.
The product ingests third-party data via connections, so the privacy copy
must be treated as real, not cosmetic.

## 6.4 Logged-in visitors at the apex

A visitor with a valid session who hits the landing page is redirected to
the app subdomain (product-first for returning users). Unauthenticated
visitors see the landing page. The nav's "Sign in" reflects the session
state accordingly.

## 7. Domain status

No production domain is chosen or registered yet. Everything
(`APP_URL`, `SESSION_DOMAIN`, app/marketing domain config) is parameterized
via `.env`; production DNS, SSL for the `app.` subdomain, and Stripe product
setup are launch prerequisites the plan lists but does not execute.

## 8. Assets & dependencies

The builder is authorized to pull what the page needs from the internet:
real brand wordmarks/marks for the logo strip (SVG assets from official
press/brand pages or established mark libraries), icon packs, and
open-source UI libraries/registry components as needed. Approved dependency
adds are limited to what this page needs (e.g. a carousel/marquee helper or
animation helper); anything beyond a small, well-known package goes back to
the operator first. Downloaded brand assets land in `public/` (or inlined
SVG components), never fetched at runtime.

## 9. What's left to the builder

- Exact free-tier caps and their in-app copy (out of scope here).
- The contact form's exact field set (§6.2 names the minimum).
- The hero animation's exact choreography (one orchestrated moment, reduced-
  motion-safe; the *idea* is fixed, the execution is the builder's).
- Tier blurbs under each price (short, concrete, product-honest).
- Local-dev hostname setup steps for both domains.
