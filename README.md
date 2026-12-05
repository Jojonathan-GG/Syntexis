# Syntexis

An EAI (enterprise application integration) console: connect your data sources, run
pipelines over them, and get insights back — instead of opening a dashboard and
interpreting it yourself.

**Insights, not dashboards.**

---

## What it does

Syntexis pulls data from external sources, lands it as canonical records, runs
scheduled pipelines over it, and turns the result into insights, alerts, and an
adaptive dashboard. An AI copilot sits on top and answers questions about the
workspace using read-only tools.

The workspace is multi-tenant: every record, connection, pipeline and insight is
scoped to an **organization**, and every user belongs to one.

### Features

| Area | What you get |
|---|---|
| **Connections** | REST/JSON APIs, PostgreSQL, MySQL, CSV uploads, SFTP, inbound webhooks, Salesforce, Stripe |
| **Pipelines** | Schedule-driven runs over a connection, run history, per-run status, manual run and pause/toggle |
| **Datasets** | Canonical records with schema inference and per-column profiling |
| **Insights** | Metrics, anomaly alerts, acknowledgement, and a weekly digest email |
| **AI Copilot** | Streaming chat plus one-shot analysis, backed by read-only tools over your own data |
| **Adaptive dashboard** | An AI-curated dashboard that proposes widgets and layout changes you can accept, dismiss, or rearrange |
| **Billing** | Cashier/Stripe subscriptions, plan limits enforced per organization, admin billing screens |
| **Admin** | AI provider settings, usage reporting, audit log |

## Tech stack

- **Backend:** PHP 8.3+, Laravel 13, Cashier 16 (Stripe), Sanctum, Ziggy
- **Frontend:** Inertia.js v2, Vue 3.5, Tailwind CSS v4 (via `@tailwindcss/vite`),
  shadcn-vue / reka-ui primitives, Lucide icons, Sonner toasts
- **Build:** Vite 8
- **Data:** SQLite by default (`DB_CONNECTION=sqlite`), MySQL/Postgres supported
- **Tests:** PHPUnit 12 · **Formatting:** Pint

## Requirements

- PHP 8.3 or newer (with `pdo_sqlite`, and the `pgsql`/`mysql` PDO drivers if you
  use those connectors)
- Composer 2
- Node.js 20+ and npm
- Optional: Redis (cache/queue), a Stripe account (billing), an AI provider key
  (copilot)

## Getting started

The fastest path is the bundled setup script, which installs dependencies, creates
`.env`, generates a key, migrates, and builds assets:

```bash
composer run setup
```

Then start the app — this boots the PHP server, the Vite dev server, and the queue
listener together:

```bash
composer run dev
```

Open <http://localhost:8000>.

> **Careful:** `npm run dev` starts **only** Vite (the asset server, on port 5173).
> It does not serve the application. If `localhost:8000` refuses to connect, that
> is why — use `composer run dev` instead.

### Manual setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite   # if you keep the default SQLite driver
php artisan migrate
npm install
npm run build
```

### Running the pieces separately

```bash
php artisan serve      # application on :8000
npm run dev            # assets on :5173 (HMR)
php artisan queue:work # queued jobs: pipeline runs, AI curation, digests
```

## Configuration

Configuration lives in `.env`; `.env.example` documents every value. The groups
worth knowing:

### Domains

The app splits public marketing routes from the application itself by domain.

| Variable | Meaning |
|---|---|
| `APP_DOMAIN` | Host for the authenticated app, e.g. `app.example.com` |
| `MARKETING_DOMAIN` | Host for the public landing page, e.g. `example.com` |
| `SESSION_DOMAIN` | Set to `.example.com` in production so the session cookie spans both |

Leave `APP_DOMAIN` and `MARKETING_DOMAIN` **empty in development** — every route
then serves on `localhost:8000` with no extra setup.

### Billing (Stripe)

```dotenv
STRIPE_KEY=
STRIPE_SECRET=
STRIPE_WEBHOOK_SECRET=
STRIPE_PRICE_PRO=
STRIPE_PRICE_PRO_PLUS=
STRIPE_PRICE_APEX=
```

Plan definitions — labels, monthly prices, limits, and feature bullets — live in
`config/plans.php`, which is the single source of truth. The billing UI degrades
gracefully while these are empty, so you can develop without Stripe.

### AI provider

The copilot needs an API key, configured through the admin **Settings → AI** screen
(stored encrypted in `ai_settings`) rather than in `.env`. Verify it with:

```bash
php artisan ai:test
```

### Other

```dotenv
DB_CONNECTION=sqlite
QUEUE_CONNECTION=database   # pipeline runs and AI jobs are queued
CACHE_STORE=database
MAIL_MAILER=log             # digests and alerts are written to the log locally
```

Run a worker in any environment where queued work matters:

```bash
php artisan queue:work
```

## Scheduled work

`routes/console.php` registers the schedule; run `php artisan schedule:work` locally
or a cron entry in production.

| Command | Cadence | Purpose |
|---|---|---|
| `notifications:digest` | Sundays 18:00 | Weekly email digest to opted-in members |
| `billing:reconcile` | Daily 03:00 | Repair `organizations.plan` when it drifts from Stripe |
| `uploads:prune` | Daily 04:00 | Delete uploads no connection or pipeline references |
| `ai:digest` | Daily 06:00 | Generate the per-organization AI workspace digest |
| `ai:prune-usage` | Mondays 03:00 | Delete AI usage logs past the retention window |
| `dashboard:curate` | Daily 07:00 | Run AI dashboard curation |

Plus on-demand: `ai:usage`, `dashboard:regenerate`.

## Development

```bash
composer run dev                     # app + assets + queue
php artisan test --compact           # test suite
php artisan test tests/Feature/FooTest.php --filter=testName
vendor/bin/pint --dirty --format agent   # format changed files
npm run build                        # production asset build
```

Tests are PHPUnit (not Pest) and use `RefreshDatabase` against an in-memory SQLite
database. Create new ones with `php artisan make:test --phpunit SomeFeatureTest`.

### Project layout

```
app/
  Console/Commands/     scheduled and on-demand artisan commands
  Http/Controllers/     one controller per resource area
  Http/Middleware/      organization context, admin gate, Inertia shared props
  Jobs/                 RunPipeline, AiDashboardCurator
  Models/               Organization, Connection, Pipeline, Dataset, Alert, …
  Services/
    Ai/                 provider client, tool registry, read-only data tools
    Dashboard/          adaptive-dashboard generation, curation, profiling
    Ingestion/          connectors (REST, SQL, CSV, SFTP, webhook), schema inference
    PlanService.php     plan resolution and limit enforcement
resources/js/
  Pages/                Inertia pages (Dashboard, Connections, Pipelines, …)
  Layouts/              AppShell, GuestLayout
  Components/Ui/        shadcn-vue primitives and shared presentation components
  css/app.css           design tokens (colour, type, radius, density) and base styles
config/plans.php        plan catalogue — labels, prices, limits, features
routes/web.php          domain-split routing
docs/superpowers/       design docs and implementation plans
```

## Design system

The UI is built on a single token layer in `resources/css/app.css` (a palette called
**Ledger**): warm off-white surfaces, near-black ink, one rust accent for brand, and
separate status colours that must never be confused with brand. Type is Inter for
text and JetBrains Mono for numerals, with tabular figures on all metrics. Dark mode
is class-based and derives from the same tokens.

Conventions worth preserving:

- No raw Tailwind colour utilities for themeable chrome — use the tokens.
- Status is a tinted badge with a leading dot; brand is text or a solid button.
- Hairline borders, no drop shadows on data surfaces; shadows only on overlays.
- Motion is deliberate: one orchestrated moment per surface, always guarded by
  `prefers-reduced-motion`.

## License

MIT.
