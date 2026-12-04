# Adaptive Dashboard (Phase 1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the hardcoded dashboard with a generated, user-curable one: the engine reads each dataset's schema, produces a fitted draft (central + per-dataset), the user confirms/edits it, and post-confirmation new widget candidates arrive as reviewable proposals.

**Architecture:** Three new organization-scoped models (`Dashboard`, `DashboardProposal`, `DashboardSnapshot`) hold versioned layouts, reviewable proposals, and pre-computed widget data. A deterministic `DashboardGenerator` (fed by `ColumnProfiler`) writes drafts on ingest and diffs into proposals once confirmed. Widgets reference a finite `WidgetTemplates` registry; every widget instance is validated server-side. Vue renders widgets from snapshot data only — no page-load scans of `data_records`.

**Tech Stack:** Laravel 13 / PHP 8.5, Inertia v2 + Vue 3, PHPUnit, existing shadcn-style UI kit.

**Spec:** `docs/superpowers/specs/2026-12-04-adaptive-dashboard-design.md`

## Global Constraints

- All new models use the `BelongsToOrganization` trait (global scope + auto-stamp), like `Dataset`.
- Status enums exactly: dashboard `empty|draft|confirmed`; proposal `pending|accepted|dismissed`; origin `generated|user|ai_accepted|system` (widget instances) and `engine|ai` (proposals).
- Widget instances are validated against `WidgetTemplates` before any write; unknown template keys are rejected server-side and render nothing client-side.
- Page loads never aggregate `data_records` ad hoc; widgets read `dashboard_snapshots`. Snapshot aggregation samples the latest 1000 records (bounded).
- Regeneration never removes or reorders widgets with origin `user` or `ai_accepted`; confirmed dashboards keep `status: confirmed` and receive proposals instead.
- Curation endpoints are available to any authenticated organization member; no admin gate.
- Follow existing conventions: factories with `Fake`, `RefreshDatabase`, plain imperative commit messages, curly braces, constructor promotion, explicit return types.
- Run `vendor/bin/pint --dirty --format agent` before each commit that touches PHP.

## Review Focus

- **Wrong-org leakage:** every dashboard endpoint and query must be scoped to the current organization (the global scope helps only when `Organization::currentId()` is set). Test: a second organization's dashboard/proposal is never readable or mutable. → pinned in Tasks 8–10.
- **Confirmed-layout corruption:** layout updates and proposal acceptance must validate every widget instance and reject unknown templates/params instead of storing them. Test: POST an instance with `template: 'nonsense'` expect unprocessable, layout unchanged. → Task 9.
- **Empty/degenerate data:** datasets with zero records, all-null columns, or a single row must generate valid (possibly sparse) widgets, never throw. Test: generate from an empty dataset and a single-row dataset. → Tasks 3–4.
- **Duplicate proposals:** repeated ingests must not pile up duplicate pending proposals for the same candidate. Test: run generation twice post-confirmation, expect one proposal. → Task 5.
- **Deleted datasets:** a widget bound to a deleted dataset renders as an empty state, not an error; dataset-scoped dashboard rows cascade away. Test: delete a dataset, central dashboard still renders. → Task 8.

---

### Task 1: Dashboard models, migrations, factories

**Files:**
- Create: `database/migrations/2026_12_04_000001_create_dashboards_table.php`
- Create: `database/migrations/2026_12_04_000002_create_dashboard_proposals_table.php`
- Create: `database/migrations/2026_12_04_000003_create_dashboard_snapshots_table.php`
- Create: `app/Models/Dashboard.php`, `app/Models/DashboardProposal.php`, `app/Models/DashboardSnapshot.php`
- Create: `database/factories/DashboardFactory.php`, `database/factories/DashboardProposalFactory.php`
- Test: `tests/Feature/DashboardModelsTest.php`

**Interfaces:**
- Produces: `Dashboard` with fillable `['organization_id','scope','dataset_id','status','version','layout']`, cast `layout => array`; relations `dataset()`, `proposals()`, `snapshots()`; static helpers `centralFor(int $organizationId): ?self`, `forDataset(int $organizationId, int $datasetId): ?self`; instance helper `widgets(): array` (returns `layout['widgets'] ?? []`).
- Produces: `DashboardProposal` with fillable `['organization_id','dashboard_id','kind','origin','payload','rationale','status']`, casts `payload => array`; relation `dashboard()`.
- Produces: `DashboardSnapshot` with fillable `['organization_id','dashboard_id','dataset_id','key','data','computed_at']`, casts `data => array`, `computed_at => datetime`; relation `dashboard()`.

- [ ] **Step 1: Write the failing test**

`tests/Feature/DashboardModelsTest.php`:
- `test_central_dashboard_can_be_stored_and_read_back`: create org, act as its user (so the org scope resolves — mirror the acting-as pattern from `DashboardEmptyStateTest`), `Dashboard::create([...scope: 'central', dataset_id: null, status: 'draft', version: 1, layout: ['widgets' => [['id' => 'w_abc', 'template' => 'stat_card']]]])`; assert `Dashboard::centralFor($org->id)` finds it and `->widgets()[0]['template'] === 'stat_card'`.
- `test_dataset_dashboard_helper_scopes_by_dataset`: create two dataset-scoped dashboards for the org; assert `forDataset` returns the right one and `null` for a missing dataset id.
- `test_proposal_belongs_to_dashboard`: create dashboard + proposal (`kind: 'widget'`, `origin: 'engine'`, `status: 'pending'`); assert relation and `payload` array cast.
- `test_snapshots_unique_per_dashboard_and_key`: assert a DB unique violation when inserting two snapshots with the same `dashboard_id` + `key` (use `$this->expectException(UniqueConstraintViolationException::class)`).

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/DashboardModelsTest.php`
Expected: FAIL (class `Dashboard` not found).

- [ ] **Step 3: Write migrations and models**

- `dashboards`: id; `foreignId('organization_id')->constrained()->cascadeOnDelete()`; `string('scope')` (central|dataset); `foreignId('dataset_id')->nullable()->constrained()->cascadeOnDelete()`; `string('status')->default('empty')`; `unsignedInteger('version')->default(1)`; `json('layout')->nullable()`; timestamps; `unique(['organization_id', 'scope', 'dataset_id'])`; index `organization_id`.
- `dashboard_proposals`: org FK cascade; `foreignId('dashboard_id')->constrained()->cascadeOnDelete()`; `string('kind')`; `string('origin')`; `json('payload')`; `text('rationale')->nullable()`; `string('status')->default('pending')`; timestamps; index `['dashboard_id', 'status']`.
- `dashboard_snapshots`: org FK cascade; `foreignId('dashboard_id')->constrained()->cascadeOnDelete()`; `foreignId('dataset_id')->nullable()->constrained()->nullOnDelete()`; `string('key')`; `json('data')`; `timestamp('computed_at')`; timestamps; `unique(['dashboard_id', 'key'])`.
- Models follow `Dataset.php` exactly: `#[Fillable([...])]` attribute, `BelongsToOrganization`, `HasFactory`, `casts()` method.
- Factories mirror `DatasetFactory` style; `DashboardFactory` definition: `scope: 'central'`, `dataset_id: null`, `status: 'draft'`, `version: 1`, `layout: ['widgets' => []]`. `DashboardProposalFactory`: `dashboard_id: Dashboard::factory()`, `kind: 'widget'`, `origin: 'engine'`, `payload: ['template' => 'stat_card']`, `status: 'pending'`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/DashboardModelsTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add database/migrations/2026_12_04_0000* app/Models/Dashboard*.php database/factories/Dashboard* tests/Feature/DashboardModelsTest.php
git commit -m "Add dashboard, proposal and snapshot models"
```

---

### Task 2: WidgetTemplates registry

**Files:**
- Create: `app/Services/Dashboard/WidgetTemplates.php`
- Test: `tests/Unit/WidgetTemplatesTest.php`

**Interfaces:**
- Produces (consumed by Tasks 4–10):
  - `WidgetTemplates::exists(string $template): bool`
  - `WidgetTemplates::catalog(): array` — all template keys (see list below)
  - `WidgetTemplates::operational(): array` — `['pipeline_stats','run_volume_chart','alerts_feed','activity_feed','top_datasets']`
  - `WidgetTemplates::paramSchema(string $template): array` — param name => spec string
  - `WidgetTemplates::validateInstance(array $widget): array` — returns validation error strings; empty array = valid.

Widget instance contract (this shape is referenced by every later task):

```php
[
    'id' => 'w_<13-char uniqid>',      // string, required
    'template' => 'line_chart',        // string, required, must exist
    'title' => 'Amount over time',     // string, required, 1..120 chars
    'dataset_id' => 3,                 // nullable int; required for dataset-bound templates
    'params' => ['x' => 'created_at'], // array, validated against paramSchema
    'origin' => 'generated',           // generated|user|ai_accepted|system
    'hidden' => false,                 // bool
    'section' => 'overview',           // string ('overview' or 'dataset:<id>')
]
```

Param schemas (pin exactly):

- `stat_card`: `agg => 'string:sum|avg|count|min|max'`, `field => 'string'` (field optional when agg is count)
- `line_chart`: `x => 'string'`, `y => 'string'`, `agg => 'string:sum|avg|count|min|max'`
- `bar_chart`: same as `line_chart`
- `top_n_table`: `group_by => 'string'`, `agg => 'string:sum|avg|count|min|max'`, `field => 'string'` (optional when count), `n => 'number'`
- `category_breakdown`: `field => 'string'`, `agg => 'string:sum|avg|count|min|max'`
- `freshness_indicator`: `[]` (no params)
- `pipeline_stats`, `run_volume_chart`, `alerts_feed`, `activity_feed`, `top_datasets`: `[]` (no dataset binding)
- `anomaly_flag` is phase 2 — NOT in the registry yet.

Dataset-bound templates (must have `dataset_id`): `stat_card`, `line_chart`, `bar_chart`, `top_n_table`, `category_breakdown`, `freshness_indicator`.

- [ ] **Step 1: Write the failing test**

`tests/Unit/WidgetTemplatesTest.php`:
- `test_catalog_contains_all_phase_one_templates`: assert `catalog()` contains exactly the 11 keys listed above.
- `test_validate_instance_rejects_unknown_template`: instance with `template: 'nonsense'` returns an error containing `nonsense`.
- `test_validate_instance_rejects_missing_required_param`: `line_chart` without `x` returns an error mentioning `x`.
- `test_validate_instance_rejects_invalid_enum_param`: `stat_card` with `agg: 'median'` returns an error mentioning `agg`.
- `test_validate_instance_requires_dataset_binding`: `line_chart` with `dataset_id: null` returns an error mentioning `dataset_id`.
- `test_validate_instance_accepts_valid_generated_widget`: a fully-formed `line_chart` instance returns `[]`.
- `test_operational_templates_bind_no_dataset`: `pipeline_stats` with `dataset_id: null` and empty params validates clean.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Unit/WidgetTemplatesTest.php`
Expected: FAIL (class not found).

- [ ] **Step 3: Implement WidgetTemplates**

Final class, static methods. `validateInstance` checks: `id` non-empty string; `template` exists; `title` string 1..120; `origin` in enum; `hidden` bool; `section` non-empty string; `dataset_id` null or int; params present per schema, scalar-typed, and enum specs (`name => 'type:opt1|opt2'`) restricted to listed options. Return all errors, not just the first.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Unit/WidgetTemplatesTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Dashboard/WidgetTemplates.php tests/Unit/WidgetTemplatesTest.php
git commit -m "Add widget template registry with instance validation"
```

---

### Task 3: ColumnProfiler

**Files:**
- Create: `app/Services/Dashboard/ColumnProfiler.php`
- Test: `tests/Feature/ColumnProfilerTest.php`

**Interfaces:**
- Consumes: `Dataset` model with `records()` relation and `schema_json` cast.
- Produces: `ColumnProfiler::profile(Dataset $dataset, int $sampleSize = 500): array` returning `array<string, array{type: string, cardinality: int, null_rate: float, min: mixed, max: mixed, timestamp_like: bool, distinct: array<int, string>}>` keyed by column name.

Classification rules (pinned):
- Base `type` from `schema_json` (`number`, `boolean`, `string`, `json`); unknown column (in data but not schema) typed from first non-null value with the same rules as `SchemaInferrer`.
- `timestamp_like: true` when type is `string` AND ≥ 80% of non-null sampled values match `/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2})?/` or parse with `strtotime()` AND contain a digit.
- `cardinality` = distinct non-null count in sample; `distinct` = up to 25 distinct string values; `null_rate` = nulls / sampled rows (0.0 when no rows).
- Sample = `DataRecord::where('dataset_id', $dataset->id)->latest('id')->limit($sampleSize)->get()` — pluck `data`, iterate in PHP.

- [ ] **Step 1: Write the failing test**

`tests/Feature/ColumnProfilerTest.php`:
- `test_profiles_numeric_categorical_and_timestamp_columns`: org + user (org scope), dataset with `schema_json` for `amount (number)`, `region (string)`, `created_at (string)`, `status (string)`; create 10 `DataRecord`s with `amount` numeric, `region` cycling 3 values, `created_at` `'2026-11-01T10:00:00Z'` style strings, `status` random words; assert `amount.cardinality >= 5` and `timestamp_like` false; `region.cardinality === 3` and `distinct` has 3 entries; `created_at.timestamp_like === true`.
- `test_handles_empty_dataset_without_error`: dataset with 0 records returns an entry per schema column with `cardinality 0`, `null_rate 0.0`, `timestamp_like false`.
- `test_handles_all_null_column`: dataset whose single record has `note: null` (schema type string) returns `null_rate 1.0`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/ColumnProfilerTest.php`
Expected: FAIL (class not found).

- [ ] **Step 3: Implement ColumnProfiler**

Final class with one public method per the signature above. Implement classification rules exactly as pinned; keep the regex constant as a private const.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/ColumnProfilerTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Dashboard/ColumnProfiler.php tests/Feature/ColumnProfilerTest.php
git commit -m "Add column profiler for dataset shape analysis"
```

---

### Task 4: DashboardGenerator — candidates and per-dataset drafts

**Files:**
- Create: `app/Services/Dashboard/DashboardGenerator.php`
- Test: `tests/Feature/DashboardGeneratorTest.php`

**Interfaces:**
- Consumes: `ColumnProfiler::profile()`, `WidgetTemplates::validateInstance()`, `Dashboard::forDataset()/centralFor()`, factories.
- Produces: `DashboardGenerator::generateForOrganization(int $organizationId): void` (full generation, used by Task 5 for central composition too).

Candidate rules (pinned, per dataset, using profile data):
- For each numeric column (type `number`, not all null): a `stat_card` candidate (`agg: 'sum'`, `field: <column>`, title `<Column> total`) — at most 3 per dataset, first three numeric columns by schema order.
- If the dataset has ≥ 1 timestamp-like column AND ≥ 1 numeric column: a `line_chart` (`x: <first timestamp column>`, `y: <first numeric column>`, `agg: 'sum'`, title `<Column> over time`) — one per dataset.
- For each string column with `2 <= cardinality <= 20`: a `category_breakdown` (`field: <column>`, `agg: 'count'`, title `Records by <Column>`) — at most 2, first two by schema order.
- For each string column with `cardinality > 20`: a `top_n_table` (`group_by: <column>`, `agg: 'count'`, `n: 10`, title `Top <Column>`) — at most 1.
- Always: a `freshness_indicator` (title `Data freshness`, no params).
- Empty dataset (no records): only the `freshness_indicator` candidate.

Section values: `overview` on the central dashboard; `dataset:<id>` on dataset dashboards. Widget `id` = `'w_'.uniqid()`.

- [ ] **Step 1: Write the failing test**

`tests/Feature/DashboardGeneratorTest.php`:
- `test_generates_a_draft_dataset_dashboard_from_schema`: dataset with numeric `amount`, categorical `region` (3 values), timestamp-like `created_at`; run generator; assert `Dashboard::forDataset($org->id, $dataset->id)` exists with `status: 'draft'`; its widgets include a `stat_card` for `amount`, a `line_chart` with `params.x === 'created_at'` and `params.y === 'amount'`, a `category_breakdown` with `params.field === 'region'`, and a `freshness_indicator`; every widget has non-empty `id`, `title`, `origin === 'generated'`, and passes `WidgetTemplates::validateInstance` with no errors.
- `test_empty_dataset_yields_only_freshness_widget`: dataset with zero records; assert dataset dashboard draft has exactly one widget, `freshness_indicator`.
- `test_generation_is_idempotent_for_drafts`: run generator twice; assert still `status: 'draft'`, and the widget id set is identical between run 1 and run 2 (no duplicate widgets, no reset churn).

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/DashboardGeneratorTest.php`
Expected: FAIL (class not found).

- [ ] **Step 3: Implement candidate building + dataset dashboard writing**

Implement `generateForOrganization` to loop the org's datasets and, for each: profile → build candidates per the rules → write/upsert the dataset-scoped `Dashboard` (status `draft` when absent or already draft; when confirmed, defer to Task 5 semantics — for now confirmed dataset dashboards are left untouched). Store candidates as the `layout.widgets` array in the pinned instance shape. Keep candidate building in a private `candidatesFor(Dataset $dataset, array $profile): array` method — Task 5 reuses it for the central composition.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/DashboardGeneratorTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Dashboard/DashboardGenerator.php tests/Feature/DashboardGeneratorTest.php
git commit -m "Add dashboard generator with dataset draft candidates"
```

---

### Task 5: DashboardGenerator — central composition and post-confirm proposals

**Files:**
- Modify: `app/Services/Dashboard/DashboardGenerator.php`
- Modify: `tests/Feature/DashboardGeneratorTest.php`

**Interfaces:**
- Consumes: Task 4's `candidatesFor`, `Dashboard::centralFor()`, `DashboardProposal`.
- Produces: complete `generateForOrganization` semantics used by the ingest hook (Task 7) and command (Task 7).

Composition rules (pinned):
- Central draft (no central dashboard yet, or `status: empty|draft`): take up to 6 widget candidates per dataset (strongest first: `line_chart`, then `stat_card`s, then `category_breakdown`/`top_n_table`, then `freshness_indicator`), `section: 'overview'`, then — only if the org has ≥ 1 pipeline — the five operational templates (`pipeline_stats`, `run_volume_chart`, `alerts_feed`, `activity_feed`, `top_datasets`, each with `dataset_id: null`, title in plain words: "Pipeline health", "Run volume", "Alerts", "Recent activity", "Top datasets"), then the `freshness_indicator` of the largest dataset. Write as draft.
- Confirmed central: for each new candidate (template + dataset_id + params JSON not already present as a widget or as a pending proposal), create a `DashboardProposal` (`kind: 'widget'`, `origin: 'engine'`, `payload: <full widget instance>`, `rationale: 'Generated from your <dataset name> data.'`); do NOT touch the layout; do NOT touch `status`/`version`.
- Same draft-vs-proposal semantics for dataset-scoped dashboards (finish the Task 4 deferral).

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/DashboardGeneratorTest.php`:
- `test_composes_central_draft_from_multiple_datasets`: two datasets with distinct shapes; assert central dashboard draft exists; widgets from both datasets present; no dataset contributes more than 6 dataset-bound widgets; operational templates present (org has a pipeline via `PipelineFactory`).
- `test_operational_templates_omitted_without_pipelines`: org with datasets but zero pipelines; central draft contains none of `WidgetTemplates::operational()`.
- `test_confirmed_central_dashboard_receives_proposals_not_changes`: generate (draft), confirm by setting `status: 'confirmed'`, `version: 1`; add a NEW dataset; run generator again; assert central dashboard `status` still `confirmed`, `version` still 1, layout widget count unchanged, and a `DashboardProposal` exists (`origin: 'engine'`, `kind: 'widget'`, `status: 'pending'`) whose payload references the new dataset.
- `test_no_duplicate_proposals_on_repeated_generation`: run generator again after the previous test's state; assert still exactly one pending proposal for that candidate.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/DashboardGeneratorTest.php`
Expected: the four new tests FAIL; Task 4's tests still PASS.

- [ ] **Step 3: Implement central composition + proposal semantics**

Add private `composeCentral(...)` and `proposeNewWidgets(Dashboard $dashboard, array $candidates)`; wire both into `generateForOrganization`. Duplicate check: compare `template`, `dataset_id`, and `sha1(json_encode($params))` against existing widgets and pending proposals' payloads.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/DashboardGeneratorTest.php`
Expected: ALL PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Dashboard/DashboardGenerator.php tests/Feature/DashboardGeneratorTest.php
git commit -m "Add central dashboard composition and engine proposals"
```

---

### Task 6: SnapshotBuilder

**Files:**
- Create: `app/Services/Dashboard/SnapshotBuilder.php`
- Test: `tests/Feature/SnapshotBuilderTest.php`

**Interfaces:**
- Consumes: `Dashboard` (with `widgets()`), `DataRecord`, `DashboardSnapshot`.
- Produces:
  - `SnapshotBuilder::buildForDashboard(Dashboard $dashboard): void` — compute snapshots for every visible widget.
  - `SnapshotBuilder::buildWidget(Dashboard $dashboard, array $widget): void` — one widget (used for manual adds).
  - `SnapshotBuilder::keyFor(array $widget): string` — `$widget['template'].':'.($widget['dataset_id'] ?? 0).':'.sha1(json_encode($widget['params']))`.

Snapshot data shapes (pinned — the Vue components in Task 11 consume these):
- `stat_card`: `['value' => float|int|null, 'series' => array<int, float|int>]`
- `line_chart`/`bar_chart`/`run_volume_chart`: `['points' => [['label' => string, 'value' => float|int], ...]]`
- `top_n_table`: `['rows' => [['label' => string, 'value' => float|int], ...]]` (top n by value desc)
- `category_breakdown`: `['segments' => [['label' => string, 'value' => float|int], ...]]`
- `freshness_indicator`: `['freshness_at' => string|null, 'record_count' => int]`
- `pipeline_stats`: `['connections' => int, 'activePipelines' => int, 'records' => int, 'successRate' => float]`
- `alerts_feed`: `['alerts' => [['id','title','severity','source','created_at'], ...]]` (max 5, latest)
- `activity_feed`: `['activity' => [['id','description','user','created_at'], ...]]` (max 5, latest)
- `top_datasets`: `['datasets' => [['id','name','record_count'], ...]]` (max 5, by record_count desc)

Aggregation rules (pinned):
- Dataset-bound templates: read `DataRecord::where('dataset_id')->latest('id')->limit(1000)` and aggregate the `data` JSON in PHP (same bounded-sample approach as `ColumnProfiler`).
- `line_chart`/`bar_chart`: group by the date part (`Y-m-d`) of the `x` field, aggregate `y` per `agg`, sorted by date ascending, labels formatted `M d`.
- Non-dataset templates (`pipeline_stats`, `alerts_feed`, `activity_feed`, `top_datasets`): computed from their own org-scoped queries — reuse the same queries as the current `DashboardController::index` for stats/alerts/activity/datasets, and the same 14-day run-volume bucketing for `run_volume_chart`.
- `stat_card.series`: up to 12 numeric values (per-date aggregates when an `x`-like timestamp column exists in the data, else the values themselves capped at 12) — deterministic and simple over the sample.
- Write via `DashboardSnapshot::updateOrCreate(['dashboard_id' => ..., 'key' => ...], ['data' => ..., 'computed_at' => now(), 'dataset_id' => $widget['dataset_id'] ?? null])`.

- [ ] **Step 1: Write the failing test**

`tests/Feature/SnapshotBuilderTest.php`:
- `test_stat_card_snapshot_sums_the_sampled_field`: dataset with 3 records having `amount` 100, 200, 300; dashboard + `stat_card` widget (`agg: 'sum'`, `field: 'amount'`, `dataset_id` set); run `buildForDashboard`; assert snapshot exists with `data.value === 600`.
- `test_line_chart_snapshot_groups_by_day`: records on two distinct dates with amounts; assert `points` has 2 entries sorted by date with correct sums.
- `test_top_n_table_snapshot_ranks_and_caps`: records across 3 `region` values; `top_n_table` widget with `group_by: 'region'`, `agg: 'count'`, `n: 2`; assert 2 rows, ordered by value desc.
- `test_operational_snapshot_reads_org_queries`: org with 2 datasets, 1 pipeline; `pipeline_stats` widget; assert `data.connections >= 0` keys exist and `data.activePipelines === 1`.
- `test_build_widget_computes_a_single_snapshot`: after `buildForDashboard`, add one new widget and call `buildWidget`; assert only that widget's snapshot was created.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/SnapshotBuilderTest.php`
Expected: FAIL (class not found).

- [ ] **Step 3: Implement SnapshotBuilder**

Final class; one private renderer method per template family (`statCard`, `timeSeries`, `topN`, `breakdown`, `freshness`, plus the five operational ones). Aggregate over the bounded sample in PHP; no raw SQL. Follow the pinned shapes exactly.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/SnapshotBuilderTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Dashboard/SnapshotBuilder.php tests/Feature/SnapshotBuilderTest.php
git commit -m "Add snapshot builder serving widget data"
```

---

### Task 7: Ingest hook and regenerate command

**Files:**
- Modify: `app/Jobs/RunPipeline.php` (post-success block, after the run `forceFill` at ~line 155)
- Create: `app/Console/Commands/DashboardRegenerateCommand.php`
- Test: `tests/Feature/DashboardIngestHookTest.php`

**Interfaces:**
- Consumes: `DashboardGenerator::generateForOrganization(int $organizationId): void` (Task 5).
- Produces: artisan command signature `dashboard:regenerate {--organization=}`; ingest behavior: a successful `RunPipeline` triggers generation for its organization.

- [ ] **Step 1: Write the failing test**

`tests/Feature/DashboardIngestHookTest.php`:
- `test_successful_ingest_generates_the_dashboard`: build connection (CSV upload type per `IngestionTest` patterns), pipeline, and run `RunPipeline` dispatch-sync with a stubbed connector exactly the way `IngestionTest` does; assert `Dashboard::centralFor($org->id)` exists afterward with `status: 'draft'` and at least one widget.
- `test_failing_ingest_does_not_generate`: force the connector to throw (as `IngestionTest` failure cases do); assert no central dashboard row exists.
- `test_regenenerate_command_runs_for_organization`: seed a dataset; run `$this->artisan('dashboard:regenerate', ['--organization' => $org->id])`; assert the central dashboard exists and command exits 0.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/DashboardIngestHookTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement hook and command**

In `RunPipeline::handle`, immediately after the success `forceFill([...])->save()` line, call `(new DashboardGenerator)->generateForOrganization($this->organizationId);`. In the catch path, do nothing. Create the command with `php artisan make:command DashboardRegenerateCommand` (signature `dashboard:regenerate {--organization=}`), looping `generateForOrganization` over the given org or all org ids when the option is absent.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/DashboardIngestHookTest.php`
Expected: PASS. Also run `php artisan test --compact tests/Feature/IngestionTest.php` — must still PASS (hook must not break ingest).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Jobs/RunPipeline.php app/Console/Commands/DashboardRegenerateCommand.php tests/Feature/DashboardIngestHookTest.php
git commit -m "Generate dashboards on ingest and via artisan command"
```

---

### Task 8: DashboardController serves layout + snapshots; delete-dataset resilience

**Files:**
- Modify: `app/Http/Controllers/DashboardController.php`
- Modify: `resources/js/Pages/Dashboard.vue` (props only — full UI rewrite is Task 12; here make the page render the new props without errors)
- Modify: `tests/Feature/DashboardEmptyStateTest.php`
- Test: `tests/Feature/DashboardPageTest.php`

**Interfaces:**
- Consumes: `Dashboard`, `DashboardProposal`, `DashboardSnapshot`, `SnapshotBuilder` (to ensure freshness when a dashboard exists but a snapshot is missing).
- Produces (consumed by Tasks 9–12): the `Dashboard` page props contract:
  - `dashboard`: `null` or `['id' => int, 'status' => string, 'version' => int, 'widgets' => array<int, array>]` where each visible widget instance has a `data` key merged in from its snapshot (missing snapshot → `data: null`).
  - `proposals`: `array<int, array>` — pending proposals for the central dashboard, each `['id' => int, 'kind' => string, 'origin' => string, 'payload' => array, 'rationale' => ?string]` with `payload` carrying a full widget instance.
  - `datasets`: `array<int, ['id' => int, 'name' => string]>` — for the manual add-widget picker.
  - Legacy props (`stats`, `metrics`, `runVolume`, `recentRuns`, `recentActivity`, `alerts`, `topDatasets`) are removed.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/DashboardPageTest.php`:
- `test_serves_generated_draft_with_widget_data`: generate a dashboard for an org with one dataset (`SnapshotBuilder` run via the generator flow); `actingAs` user; `get('/')->assertOk()->assertInertia(...)` asserting `component('Dashboard')`, `dashboard.status === 'draft'`, `dashboard.widgets` has ≥ 1 widget whose `data` is not null, and `datasets` lists the dataset.
- `test_serves_null_dashboard_when_nothing_generated`: fresh org; assert `dashboard === null` and `proposals === []`.
- `test_serves_pending_proposals`: create a pending proposal; assert it appears in `proposals` with its payload; a dismissed one does not.
- `test_widgets_for_deleted_dataset_render_with_null_data`: dashboard with a `stat_card` widget bound to a dataset id that no longer exists; assert the page renders OK (200) and that widget's `data` is `null` — no 500.
Update `DashboardEmptyStateTest`: the `test_dashboard_renders_empty_collections_for_a_fresh_workspace` assertions change to `dashboard === null`; other tests in that file stay.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/DashboardPageTest.php tests/Feature/DashboardEmptyStateTest.php`
Expected: FAIL.

- [ ] **Step 3: Rewrite DashboardController::index**

Load `Dashboard::centralFor($org->id)` with visible widgets; batch-load snapshots for the current version's widget keys (`SnapshotBuilder::keyFor`); merge `data` (null when absent or when the bound dataset no longer exists). Load pending proposals. Render `Dashboard` with the pinned props contract. Remove the legacy prop building (the old queries move into `SnapshotBuilder` — Task 6 already ported them).

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/DashboardPageTest.php tests/Feature/DashboardEmptyStateTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/DashboardController.php resources/js/Pages/Dashboard.vue tests/Feature/DashboardPageTest.php tests/Feature/DashboardEmptyStateTest.php
git commit -m "Serve the adaptive dashboard layout from the controller"
```

---

### Task 9: Curation endpoints — confirm, layout, add/remove widget

**Files:**
- Create: `app/Http/Controllers/DashboardCurationController.php`
- Modify: `routes/web.php` (inside the existing `auth, verified` group, next to the dashboard route)
- Test: `tests/Feature/DashboardCurationTest.php`

**Interfaces:**
- Consumes: `WidgetTemplates::validateInstance()`, `SnapshotBuilder::buildWidget()`, `Dashboard::centralFor()`.
- Produces (routes + methods, all returning `RedirectResponse` / back):
  - `POST /dashboard/confirm` → `dashboard.confirm` → `confirm()`: sets `status: 'confirmed'`, increments `version`.
  - `PATCH /dashboard/layout` → `dashboard.layout.update` → `updateLayout(Request $request)`: body `{ widgets: <full ordered widget array> }`; validates EVERY instance with `WidgetTemplates::validateInstance` — on any error, 422 back with the errors, layout untouched; on success replaces `layout.widgets`, stamps origin `user` on any instance whose origin was `generated`, bumps `version`.
  - `POST /dashboard/widgets` → `dashboard.widgets.store` → `storeWidget(Request $request)`: body `{ template, title, dataset_id?, params? }`; builds a full instance (`origin: 'user'`, `hidden: false`, `section: 'overview'`, generated id); validates; appends to layout; calls `SnapshotBuilder::buildWidget` so it has data immediately; bumps `version`.
  - `DELETE /dashboard/widgets/{widgetId}` → `dashboard.widgets.destroy` → `destroyWidget(string $widgetId)`: removes the instance with that `id` from the layout (404 back when absent); bumps `version`.
- All methods 404 (abort) when the org has no central dashboard, except `storeWidget` which requires one too.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/DashboardCurationTest.php`:
- `test_confirm_transitions_draft_to_confirmed_and_bumps_version`: draft dashboard (version 1); POST confirm; assert DB `status: 'confirmed'`, `version: 2`.
- `test_layout_update_rejects_invalid_widget_and_preserves_layout`: PATCH layout containing an instance with `template: 'nonsense'`; assert response 422 (or redirect with errors) and the dashboard's stored layout is byte-identical to before.
- `test_layout_update_stamps_user_origin_and_bumps_version`: PATCH with a reordered/edited valid widget set; assert stored layout matches the payload, edited widgets have `origin: 'user'`, `version` bumped.
- `test_store_widget_adds_instance_and_snapshot`: POST valid `stat_card` for a dataset; assert layout gained one `origin: 'user'` widget AND a `DashboardSnapshot` exists for its key (`SnapshotBuilder::keyFor`).
- `test_destroy_widget_removes_only_that_widget`: with two widgets, DELETE one id; assert one remains, version bumped.
- `test_other_organization_dashboard_is_not_mutable`: dashboard belongs to org A; user of org B (both authenticated org contexts per existing test patterns) POSTs confirm; assert 404 or redirect and org A's dashboard unchanged.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/DashboardCurationTest.php`
Expected: FAIL (routes not found).

- [ ] **Step 3: Implement controller and routes**

`php artisan make:controller DashboardCurationController` — plain invokable-style methods per the signatures above, using `redirect()->back()` responses like the existing `PipelineController::run/toggle` pattern (check that file for the exact response convention and follow it). Register the five routes in `routes/web.php` in the auth group with the names pinned above.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/DashboardCurationTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/DashboardCurationController.php routes/web.php tests/Feature/DashboardCurationTest.php
git commit -m "Add dashboard curation endpoints"
```

---

### Task 10: Proposal accept/dismiss endpoints

**Files:**
- Modify: `app/Http/Controllers/DashboardCurationController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/DashboardProposalTest.php`

**Interfaces:**
- Consumes: `DashboardProposal`, `SnapshotBuilder::buildWidget()`.
- Produces:
  - `POST /dashboard/proposals/{proposal}/accept` → `dashboard.proposals.accept` → `acceptProposal(DashboardProposal $proposal)`: only when `status: 'pending'` and the proposal's dashboard is the org's central dashboard (else 404/abort); appends `payload` as a widget instance with `origin: 'ai_accepted'` (engine proposals accepted keep this origin — it means "accepted from a proposal"); marks proposal `accepted`; calls `SnapshotBuilder::buildWidget` for the new widget; bumps dashboard `version`.
  - `POST /dashboard/proposals/{proposal}/dismiss` → `dashboard.proposals.dismiss` → `dismissProposal(DashboardProposal $proposal)`: marks `dismissed` (row retained per spec); layout untouched.
  - Route model binding must be org-safe: proposals are organization-scoped via the global scope, so a foreign org's proposal id 404s naturally — assert this in tests.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/DashboardProposalTest.php`:
- `test_accepting_a_proposal_appends_the_widget`: confirmed dashboard + pending widget proposal; POST accept; assert layout gained the payload widget with `origin: 'ai_accepted'`, proposal `status: 'accepted'`, a snapshot exists for the new widget, version bumped.
- `test_accepting_an_already_accepted_proposal_is_rejected`: POST accept twice; second call must not append a second widget (layout count unchanged) and must not 500.
- `test_dismissing_keeps_layout_and_marks_dismissed`: POST dismiss; assert proposal `status: 'dismissed'`, layout unchanged, no snapshot created.
- `test_foreign_organization_proposal_is_not_accessible`: proposal for org A; org B user POSTs accept; assert 404 and org A state unchanged.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/DashboardProposalTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement the two endpoints**

Add the methods and routes per the signatures above; follow the same response conventions as Task 9.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/DashboardProposalTest.php tests/Feature/DashboardCurationTest.php`
Expected: PASS (both files).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/DashboardCurationController.php routes/web.php tests/Feature/DashboardProposalTest.php
git commit -m "Add proposal accept and dismiss endpoints"
```

---

### Task 11: Vue widget components and renderer

**Files:**
- Create: `resources/js/Components/DashboardWidgets/WidgetRenderer.vue`
- Create: `resources/js/Components/DashboardWidgets/StatCardWidget.vue`, `LineChartWidget.vue`, `BarChartWidget.vue`, `TopNTableWidget.vue`, `CategoryBreakdownWidget.vue`, `FreshnessWidget.vue`, `PipelineStatsWidget.vue`, `RunVolumeChartWidget.vue`, `AlertsFeedWidget.vue`, `ActivityFeedWidget.vue`, `TopDatasetsWidget.vue`
- Test: `tests/Feature/RootTemplateTest.php` must keep passing (it guards the page shell); new behavior is covered by Task 12's page test — component correctness is visually verified via the existing UI kit, so no component-level JS tests (project has no JS test runner).

**Interfaces:**
- Consumes: snapshot data shapes pinned in Task 6; existing components `StatCard`, `BarChart`, `Card/CardHeader/CardTitle/CardContent`, `Table*`, `Badge`, `Icon`, `EmptyState`, `Skeleton`.
- Produces: `WidgetRenderer` with props `widget: Object` (a widget instance including `data`), `editing: Boolean` (default false); emits `remove` and `toggle-hidden` when `editing`. All widget components take `widget` and `data` props and render `EmptyState` (icon `activity`) when `data` is null.

- [ ] **Step 1: Write the components**

Each widget component is presentational only — no fetching, no computation beyond formatting (`Intl.NumberFormat`, relative time helper copied from the current `Dashboard.vue` into a shared `resources/js/Components/DashboardWidgets/format.js`). Mapping (template key → component, rendered inside a shared `Card`):
- `stat_card` → `StatCardWidget` (value, unit-free; series via existing `Sparkline` if the data has one)
- `line_chart`/`bar_chart` → `LineChartWidget`/`BarChartWidget` (points → existing `BarChart` `data` shape; `line_chart` may reuse `BarChart` with a `variant` prop rather than adding a new chart — check `BarChart.vue` first and follow what it supports)
- `top_n_table` → `TopNTableWidget` (rows as a two-column Table)
- `category_breakdown` → `CategoryBreakdownWidget` (horizontal bars via widths, like the current Top datasets block)
- `freshness_indicator` → `FreshnessWidget` (relative time + record count)
- `pipeline_stats` → `PipelineStatsWidget` (2×2 mini stat grid)
- `run_volume_chart` → `RunVolumeChartWidget` (points → `BarChart`)
- `alerts_feed`, `activity_feed`, `top_datasets` → port the corresponding blocks from the current `Dashboard.vue` into widget components (alerts list, activity dots list, dataset bars).
`WidgetRenderer.vue` maps `widget.template` to the component with a `markRaw` map; unknown keys render nothing. When `editing`, show a remove (X) button and title in an editable input state handled by the parent (Task 12).

- [ ] **Step 2: Verify the build**

Run: `npm run build`
Expected: build succeeds with no errors (new components compile).

- [ ] **Step 3: Commit**

```bash
git add resources/js/Components/DashboardWidgets/
git commit -m "Add dashboard widget components and renderer"
```

---

### Task 12: Dashboard.vue rewrite — review banner, edit mode, proposal strip

**Files:**
- Modify: `resources/js/Pages/Dashboard.vue` (full rewrite)
- Test: `tests/Feature/DashboardPageTest.php` (extend)

**Interfaces:**
- Consumes: page props from Task 8 (`dashboard`, `proposals`, `datasets`), `WidgetRenderer` from Task 11, routes from Tasks 9–10 via Ziggy (`route('dashboard.confirm')` etc.), existing `AppShell`, `PageHeader`, `EmptyState`.
- Produces: the full phase-1 adaptive dashboard UI.

- [ ] **Step 1: Extend the page tests**

Add to `tests/Feature/DashboardPageTest.php`:
- `test_draft_dashboard_page_holds_review_and_proposal_markers`: with a draft dashboard and a pending proposal, assert the Inertia page passes both (already covered by props) — this test guards the props shape against regressions while the Vue side evolves; no DOM assertions (project has none).
- Run the existing suite: `php artisan test --compact tests/Feature/DashboardPageTest.php tests/Feature/RootTemplateTest.php` — must PASS before UI work.

- [ ] **Step 2: Rewrite Dashboard.vue**

Structure:
- `dashboard === null` → keep the current onboarding empty state (point at Connections/Pipelines; reuse the existing empty-state block from the current file).
- `dashboard.status === 'draft'` → `PageHeader` + a review banner Card: "We generated a dashboard from your data — confirm or adjust." with Confirm button → `router.post(route('dashboard.confirm'))` (use `useRouter`/Inertia `router` per existing pages).
- Widget grid: sections in layout order (`overview` first, then `dataset:<id>` groups in layout order); each visible widget rendered by `WidgetRenderer`, grid classes matching the current page's `grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3` patterns (stat cards 4-up like today).
- Edit mode: "Edit dashboard" button toggles `editing`; when editing, `WidgetRenderer` shows remove buttons; up/down reorder arrows per widget swap adjacent array entries client-side; "Add widget" opens the existing `Dialog`/`Sheet` component with a template picker (`datasets` prop for bindings); Save calls `router.patch(route('dashboard.layout.update'), { widgets })`; Cancel discards local state.
- Proposal strip ("Suggested for you"): renders when `proposals.length > 0` — each proposal card shows payload title + `rationale` + Accept/Dismiss buttons calling `dashboard.proposals.accept/dismiss` with the proposal id.
- Empty widget list (confirmed but zero visible widgets) → `EmptyState` with "Add widget" shortcut.

- [ ] **Step 3: Verify build and suite**

Run: `npm run build && php artisan test --compact`
Expected: build succeeds; full suite PASSES (this is the final integration point — the whole phase hangs off this page).

- [ ] **Step 4: Commit**

```bash
git add resources/js/Pages/Dashboard.vue tests/Feature/DashboardPageTest.php
git commit -m "Render the adaptive dashboard with review, edit and proposals"
```

---

### Task 13: Per-dataset dashboards on the dataset page (read-only)

**Files:**
- Modify: `app/Http/Controllers/DatasetController.php` (`show`)
- Modify: `resources/js/Pages/Datasets/Show.vue` (add a Dashboard tab using the existing `tabs` UI kit)
- Test: `tests/Feature/DatasetDashboardTest.php`

**Interfaces:**
- Consumes: `Dashboard::forDataset()`, `DashboardSnapshot`, `WidgetRenderer` (Task 11), existing `tabs` components.
- Produces: `DatasetController::show` gains a `dashboard` prop (same merge contract as Task 8, minus proposals); dataset dashboards are read-only in phase 1 (no curation UI) — record this as the plan's call.

- [ ] **Step 1: Write the failing test**

`tests/Feature/DatasetDashboardTest.php`:
- `test_dataset_show_serves_its_dashboard_when_generated`: generate for an org with one dataset; `get(route('datasets.show', $dataset))`; assert Inertia `component('Datasets/Show')` and `dashboard` prop present with ≥ 1 widget carrying non-null `data`.
- `test_dataset_show_serves_null_dashboard_without_generation`: dataset with no dashboard row; assert `dashboard === null`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/DatasetDashboardTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement**

In `DatasetController::show`, load the dataset dashboard + snapshots (same helper approach as Task 8 — extract a small shared private method or `DashboardSnapshot` scope if it avoids duplication), pass the `dashboard` prop. In `Datasets/Show.vue`, add a "Dashboard" tab alongside the existing content tabs; when `dashboard` is null show a short "Generated dashboard appears once data is ingested" empty state; otherwise render the widgets through `WidgetRenderer` (read-only, no edit affordances).

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/DatasetDashboardTest.php tests/Feature/DashboardPageTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/DatasetController.php resources/js/Pages/Datasets/Show.vue tests/Feature/DatasetDashboardTest.php
git commit -m "Show generated dashboards on dataset pages"
```

---

### Task 14: Full-suite verification and cleanup

**Files:**
- Modify: only whatever the full run surfaces.

- [ ] **Step 1: Run the full suite**

Run: `php artisan test --compact`
Expected: all PASS. Fix any regressions in the owning task's files; rerun.

- [ ] **Step 2: Format and lint**

Run: `vendor/bin/pint --dirty --format agent && npm run build`
Expected: Pint reports no remaining changes; Vite build succeeds.

- [ ] **Step 3: Final commit if needed**

```bash
git add -A
git commit -m "Polish adaptive dashboard phase one"
```
(Only if steps 1–2 produced changes; otherwise skip.)
