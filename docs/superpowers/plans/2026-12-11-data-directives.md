# Data Directives Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Turn each dataset into a small set of numbered, evidence-backed business directives (pricing, discount, inventory, marketing, risk) that operators act on and managers get summarised weekly, with the evidence visualised through the existing A2UI catalog and available to the copilot as a rendered surface.

**Architecture:** A deterministic analyzer (`ColumnRoles` → `SegmentStats` → `DirectiveAnalyzer`) computes candidates from one 1000-row sample; an optional AI phraser may only rewrite copy under a numeric guard; `DirectiveSurfaceBuilder` composes and resolves an A2UI fragment per directive, stored alongside it so page loads never aggregate records. Directives persist with a dedupe key and a `new`/`dismissed`/`done` lifecycle.

**Tech Stack:** PHP 8.5, Laravel, Inertia v2 + Vue 3 + Tailwind CSS 4, PHPUnit, Vitest, SQLite/MySQL via Eloquent.

**Spec:** `docs/superpowers/specs/2026-12-11-data-directives-design.md`

## Global Constraints

- PHP 8.5 / Laravel; no new Composer or npm dependencies.
- Models use `BelongsToOrganization` (global tenant scope + org stamping).
- Aggregations read at most 1000 most-recent records per dataset (`RecordAggregator::SAMPLE_LIMIT`); every directive carries `sample_size`.
- Max 5 directives per dataset and max 2 per check, per run.
- AI phrasing at most once per dataset per 24 hours, only when the rule copy changed, and only when managed quota remaining is greater than 5; AI may never introduce a number absent from `evidence` (0.1% relative tolerance, any of value / ×100 / ÷100).
- Writing rules: English UI copy; `vendor/bin/pint --dirty --format agent` after PHP edits; tests via `php artisan test --compact <path>`; frontend tests via `npm test`.
- Parameter names for queries are declared in `QueryContract`; a query parameter that is not declared there does not exist.

## Review Focus

1. Ingested CSV columns arrive as numeric strings (`"18360.1"`); analyzer, `SegmentStats`, and breakdown must coerce them, never silently drop them.
2. Zero, null, or negative revenue/profit; margin must be `null` instead of a division by zero, and checks needing margin must skip.
3. A dimension column with a single distinct value (no segments); no directive may be produced and nothing may divide by that segment's zero share.
4. AI configured but failing, exhausted, or on managed quota ≤ 5; directives must still be written with template copy and the job must not throw.
5. Two pipeline runs regenerating the same dataset; unique `(dataset_id, key)` upsert must not duplicate rows and must not resurrect dismissed/done ones.

---

### Task 1: Directives table, model, factory

**Files:**
- Create: `database/migrations/2026_12_11_000100_create_directives_table.php`
- Create: `app/Models/Directive.php`
- Create: `database/factories/DirectiveFactory.php`
- Test: `tests/Feature/Directives/DirectiveModelTest.php`

**Interfaces:**
- Produces: `App\Models\Directive` with constants `ACTIONS = ['discount','inventory','marketing','pricing','risk','focus']`, `STATUSES = ['new','dismissed','done']`, `PRIORITIES = ['high','medium','low']`; relations `dataset(): BelongsTo`; casts `segment`, `evidence`, `surface`, `surface_data` → `array`, `computed_at`, `ai_phrased_at` → `datetime`.
- Produces: columns `organization_id, dataset_id, key, check, action, priority, status, source, title, summary, segment, evidence, surface, surface_data, sample_size, rule_fingerprint, computed_at, ai_phrased_at`; unique `(dataset_id, key)`; index `(organization_id, status)`.

- [ ] **Step 1: Write the failing test**

```php
public function test_a_directive_casts_its_json_columns(): void
{
    $directive = Directive::factory()->create([
        'segment' => ['field' => 'region', 'value' => 'EMEA'],
        'evidence' => ['margin' => 0.081],
        'surface' => ['id' => 'root'],
        'surface_data' => ['d_1' => ['value' => 10]],
    ]);

    $this->assertSame('EMEA', $directive->fresh()->segment['value']);
    $this->assertSame(0.081, $directive->fresh()->evidence['margin']);
    $this->assertIsArray($directive->fresh()->surface_data);
}

public function test_the_same_key_cannot_be_written_twice_for_one_dataset(): void
{
    $dataset = Dataset::factory()->create();

    Directive::factory()->create(['dataset_id' => $dataset->id, 'organization_id' => $dataset->organization_id, 'key' => 'k1']);

    $this->expectException(\Illuminate\Database\QueryException::class);
    Directive::factory()->create(['dataset_id' => $dataset->id, 'organization_id' => $dataset->organization_id, 'key' => 'k1']);
}
```

- [ ] **Step 2: Run it and watch it fail**

Run: `php artisan test --compact tests/Feature/Directives/DirectiveModelTest.php`
Expected: FAIL — class `App\Models\Directive` not found.

- [ ] **Step 3: Create the model, migration and factory**

`php artisan make:model Directive -mf --no-interaction`, then fill the migration with the columns above and the model with `#[Fillable([...])]`, the trait, the constants and `casts()`. The factory defaults: `organization_id => Organization::factory()`, `dataset_id => Dataset::factory()`, `key => sha1(fake()->uuid())`, `check => 'margin_gap'`, `action => 'pricing'`, `priority => 'medium'`, `status => 'new'`, `source => 'rules'`, `title => fake()->sentence(4)`, `summary => fake()->sentence(12)`, `evidence => ['margin' => 0.08]`, `surface => ['id' => 'root', 'component' => 'section', 'props' => ['title' => 'Overview'], 'binding' => null, 'children' => [], 'meta' => ['title' => 'Overview', 'hidden' => false, 'origin' => 'system', 'section' => 'overview']]`, `surface_data => []`, `sample_size => 100`, `rule_fingerprint => sha1(fake()->uuid())`, `computed_at => now()`.

- [ ] **Step 4: Run the test again**

Run: `php artisan test --compact tests/Feature/Directives/DirectiveModelTest.php`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Models/Directive.php database/factories/DirectiveFactory.php database/migrations/2026_12_11_000100_create_directives_table.php tests/Feature/Directives/DirectiveModelTest.php
git commit -m "feat(directives): add directives table and model"
```

---

### Task 2: Breakdown measures + shared number coercion

**Files:**
- Create: `app/Services/A2ui/Data/Numbers.php`
- Modify: `app/Services/A2ui/Data/RecordAggregator.php` (`numericOrNull` delegates to `Numbers::toFloatOrNull`; `numericValues` unchanged in behavior)
- Modify: `app/Services/A2ui/Data/Queries/BreakdownQuery.php`
- Modify: `app/Services/A2ui/Data/QueryContract.php` (`breakdown` params)
- Test: `tests/Feature/A2ui/QueryRegistryTest.php`, `tests/Unit/A2ui/QueryContractTest.php`

**Interfaces:**
- Produces: `App\Services\A2ui\Data\Numbers::toFloatOrNull(mixed $value): int|float|null`.
- Produces: `breakdown` accepts `field` (group, required), optional `value` (measure column), `agg` (`count|sum|avg|min|max`, default `count`). Payload stays `['segments' => [['label' => string, 'value' => int|float], ...]]`, ordered by value desc. With no `value` (or `agg = count`) it counts records exactly as today.
- Produces: `QueryContract::forClient()['breakdown']` contains `field`, `value`, `agg`; aliases `group_by|group|category → field`, `value_field|metric → value`.

- [ ] **Step 1: Write the failing tests**

```php
// tests/Feature/A2ui/QueryRegistryTest.php
public function test_breakdown_aggregates_a_measure_per_group(): void
{
    $organization = Organization::factory()->create();
    $dataset = Dataset::factory()->create(['organization_id' => $organization->id]);
    DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'EMEA', 'revenue_usd' => '10.5']]);
    DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'EMEA', 'revenue_usd' => '4.5']]);
    DataRecord::factory()->create(['organization_id' => $organization->id, 'dataset_id' => $dataset->id, 'data' => ['region' => 'AMER', 'revenue_usd' => '2']]);

    $result = (new QueryRegistry($organization->id))->run(new QuerySpec('breakdown', $dataset->id, [
        'field' => 'region', 'value' => 'revenue_usd', 'agg' => 'sum',
    ]));

    $this->assertEquals([['label' => 'EMEA', 'value' => 15], ['label' => 'AMER', 'value' => 2]], $result->payload['segments']);
}

public function test_breakdown_accepts_the_group_by_alias(): void
{
    // same fixture, params ['group_by' => 'region', 'value' => 'revenue_usd', 'agg' => 'sum']
    // asserts the same segments payload as the previous test
}
```

```php
// tests/Unit/A2ui/QueryContractTest.php
public function test_breakdown_declares_a_group_and_a_measure_parameter(): void
{
    $params = QueryContract::forClient()['breakdown'];

    $this->assertArrayHasKey('field', $params);
    $this->assertArrayHasKey('value', $params);
    $this->assertArrayHasKey('agg', $params);
}
```

- [ ] **Step 2: Run them and watch them fail**

Run: `php artisan test --compact tests/Feature/A2ui/QueryRegistryTest.php tests/Unit/A2ui/QueryContractTest.php`
Expected: FAIL — `breakdown` ignores `value` (segments are record counts) and the contract lacks `value`.

- [ ] **Step 3: Implement**

`Numbers::toFloatOrNull` accepts `int|float` as-is, `is_numeric(trim($string))` → `trim($string) + 0`, everything else `null`. Point `RecordAggregator::numericOrNull` at it. In `BreakdownQuery`, when `agg !== 'count'` and `value` is a non-empty string, collect `Numbers::toFloatOrNull($row[$value])` per group (dropping nulls) and emit `aggregate($values, $agg) ?? 0`; otherwise count. Declare the three params in `QueryContract` with the aliases above (order matters: `field` before `value`).

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Feature/A2ui/QueryRegistryTest.php tests/Unit/A2ui/QueryContractTest.php`
Expected: PASS, including the pre-existing breakdown and contract tests.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/A2ui/Data tests/Feature/A2ui/QueryRegistryTest.php tests/Unit/A2ui/QueryContractTest.php
git commit -m "feat(a2ui): let breakdown aggregate a measure column"
```

---

### Task 3: Column role detection

**Files:**
- Create: `app/Services/Directives/ColumnRoles.php`
- Test: `tests/Feature/Directives/ColumnRolesTest.php`

**Interfaces:**
- Produces: `new ColumnRoles(?ColumnProfiler $profiler = null)` and
  `detect(Dataset $dataset): array{revenue: ?string, profit: ?string, cost: ?string, discount: ?string, quantity: ?string, time: ?string, status: ?string, dimensions: array<int, string>}`.

- [ ] **Step 1: Write the failing test**

```php
public function test_it_identifies_measures_dimensions_and_time(): void
{
    [$dataset] = $this->datasetWith([
        ['date' => '2026-01-02', 'region' => 'EMEA', 'product' => 'A', 'revenue_usd' => '10', 'net_profit_usd' => '1', 'discount_rate' => '0.05', 'units_sold' => '2', 'status' => 'paid'],
        ['date' => '2026-01-03', 'region' => 'AMER', 'product' => 'B', 'revenue_usd' => '20', 'net_profit_usd' => '3', 'discount_rate' => '0.1', 'units_sold' => '4', 'status' => 'canceled'],
    ]);

    $roles = (new ColumnRoles)->detect($dataset);

    $this->assertSame('revenue_usd', $roles['revenue']);
    $this->assertSame('net_profit_usd', $roles['profit']);
    $this->assertSame('discount_rate', $roles['discount']);
    $this->assertSame('units_sold', $roles['quantity']);
    $this->assertSame('date', $roles['time']);
    $this->assertSame('status', $roles['status']);
    $this->assertSame(['product', 'region'], $roles['dimensions']);
}

public function test_it_returns_no_dimensions_for_a_single_value_column(): void
{
    [$dataset] = $this->datasetWith([
        ['channel' => 'web', 'amount' => '5'],
        ['channel' => 'web', 'amount' => '7'],
    ]);

    $this->assertSame([], (new ColumnRoles)->detect($dataset)['dimensions']);
}

public function test_it_reports_nothing_recognisable_for_an_unknown_schema(): void
{
    [$dataset] = $this->datasetWith([
        ['id' => 'a'], ['id' => 'b'],
    ]);

    $roles = (new ColumnRoles)->detect($dataset);

    $this->assertNull($roles['revenue']);
    $this->assertNull($roles['time']);
    $this->assertSame([], $roles['dimensions']);
}
```

Helper (used by every directive test): the trait `tests/Feature/Directives/InteractsWithDirectiveData.php` provides
- `datasetWith(array $rows): array{0: Dataset, 1: Organization}` — creates the organization, a dataset whose `schema_json` is the union of the row keys (type `number` when every value is numeric, `string` otherwise), and one `DataRecord` per row;
- `rowsForSegment(array $marginsBySegment, array $units = [], array $revenue = []): array<int, array<string, mixed>>` — rows with `region`, `revenue_usd` (default 100), `net_profit_usd = revenue * margin`, and `units_sold` when provided, so margins are exact;
- `only(array $directives, string $check): array` — asserts exactly one candidate with that `check` and returns it;
- `configureAi(Organization $organization): AiSetting` — `AiSetting::factory()->create(['organization_id' => ..., 'is_enabled' => true, 'api_key' => 'k', 'base_url' => 'https://api.test/v1', 'model' => 'm'])`.

Use the trait from Task 3 onward.

- [ ] **Step 2: Run it and watch it fail**

Run: `php artisan test --compact tests/Feature/Directives/ColumnRolesTest.php`
Expected: FAIL — class `ColumnRoles` not found.

- [ ] **Step 3: Implement**

Rules, in this order: `time` = the first profile column that is `timestamp_like` (or schema type `date`); `status` = a string column with cardinality ≤ 8 whose distinct values contain at least one entry of `config('directives.negative_statuses')`; measures = numeric columns classified by lowercase name substring (`revenue|sales|amount|total|price|gmv` → revenue, `profit|margin` → profit, `cogs|cost` → cost, `discount|promo` → discount, `units|quantity|qty|volume` → quantity), first match wins per role; when no revenue candidate exists, revenue = the numeric column with the largest non-null sum. `dimensions` = string columns with cardinality 2–25, excluding the chosen `time` and `status` columns, ranked by (a) business name keywords `product|sku|item|region|country|market|channel|category|segment|department|plan|tier|customer|industry`, then (b) cardinality 2–12 before others, then (c) lower null rate, truncated to `config('directives.dimension_limit')`. Also create `config/directives.php` with the keys and defaults listed in Task 5 Step 3.

- [ ] **Step 4: Run the test again**

Run: `php artisan test --compact tests/Feature/Directives/ColumnRolesTest.php`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Directives/ColumnRoles.php config/directives.php tests/Feature/Directives
git commit -m "feat(directives): detect business column roles"
```
---

### Task 4: Segment statistics

**Files:**
- Create: `app/Services/Directives/SegmentStats.php`
- Test: `tests/Feature/Directives/SegmentStatsTest.php`

**Interfaces:**
- Consumes: `ColumnRoles::detect()` output, `Numbers::toFloatOrNull()`.
- Produces: `SegmentStats::for(array $roles, Illuminate\Support\Collection $rows): self`;
  `total(): array{rows:int, revenue:float, profit:float, units:float, margin:?float}`;
  `segments(string $dimension): array<string, array{rows:int, revenue:float, profit:float, units:float, margin:?float, revenue_share:float, unit_share:float}>`;
  `rows(): Collection<int, array<string, mixed>>`.

- [ ] **Step 1: Write the failing test**

```php
public function test_it_totals_the_sample_and_segment_shares(): void
{
    $roles = ['revenue' => 'revenue_usd', 'profit' => 'net_profit_usd', 'quantity' => null, 'cost' => null, 'discount' => null, 'time' => null, 'status' => null, 'dimensions' => ['region']];
    $rows = collect([
        ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '10'],
        ['region' => 'EMEA', 'revenue_usd' => '300', 'net_profit_usd' => '30'],
        ['region' => 'AMER', 'revenue_usd' => '400', 'net_profit_usd' => '80'],
        ['region' => '', 'revenue_usd' => '200', 'net_profit_usd' => '20'],
    ]);

    $stats = SegmentStats::for($roles, $rows);

    $this->assertEqualsWithDelta(1000.0, $stats->total()['revenue'], 0.0001);
    $this->assertEqualsWithDelta(0.14, $stats->total()['margin'], 0.0001);
    $this->assertSame(400.0, $stats->segments('region')['AMER']['revenue']);
    $this->assertEqualsWithDelta(0.4, $stats->segments('region')['AMER']['revenue_share'], 0.0001);
    $this->assertArrayNotHasKey('', $stats->segments('region'));
    $this->assertCount(4, $stats->rows());
}

public function test_it_returns_a_null_margin_when_revenue_is_zero(): void
{
    $roles = ['revenue' => 'revenue_usd', 'profit' => 'net_profit_usd', 'quantity' => null, 'cost' => null, 'discount' => null, 'time' => null, 'status' => null, 'dimensions' => ['region']];
    $stats = SegmentStats::for($roles, collect([['region' => 'EMEA', 'revenue_usd' => '0', 'net_profit_usd' => '5']]));

    $this->assertNull($stats->total()['margin']);
    $this->assertNull($stats->segments('region')['EMEA']['margin']);
}
```

- [ ] **Step 2: Run it and watch it fail**

Run: `php artisan test --compact tests/Feature/Directives/SegmentStatsTest.php`
Expected: FAIL — class `SegmentStats` not found.

- [ ] **Step 3: Implement**

Store the rows; lazily compute totals and a per-dimension aggregate cache. Values come from `Numbers::toFloatOrNull(...) ?? 0.0` and are cast to `float` in the returned arrays (so `revenue`, `profit`, `units`, `margin`, shares are always floats). `margin = revenue > 0 ? profit / revenue : null` (per total and per segment). `revenue_share = revenue / total revenue` (0.0 when total revenue is 0), `unit_share` likewise over `units`. Rows whose dimension value is `null`, `''`, or whitespace-only are excluded from `segments()` but included in `total()`.

- [ ] **Step 4: Run the test again**

Run: `php artisan test --compact tests/Feature/Directives/SegmentStatsTest.php`
Expected: PASS (2 tests).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Directives/SegmentStats.php tests/Feature/Directives/SegmentStatsTest.php
git commit -m "feat(directives): aggregate the shared sample by segment"
```

---

### Task 5: Analyzer checks 1–4

**Files:**
- Create: `app/Services/Directives/DirectiveAnalyzer.php`
- Modify: `config/directives.php`
- Test: `tests/Feature/Directives/DirectiveAnalyzerTest.php`

**Interfaces:**
- Consumes: `ColumnRoles::detect()`, `SegmentStats`, `RecordAggregator` trait (`recordsFor`), `DirectiveNumber` (created in this task).
- Produces: `analyze(Dataset $dataset): array<int, array{key:string, check:string, action:string, priority:string, segment:?array{field:string, value:string}, title:string, summary:string, evidence:array<string, mixed>, sample_size:int}>`. `key = sha1(implode('|', [$dataset->id, $check, $dimension ?? '', $segmentValue ?? '']))`. Titles/summaries interpolate evidence through `DirectiveNumber::percent/points/count` — never `round()` — so the card, the template copy and the guard all read the same strings.
- Produces: `private function priority(float $effect, float $threshold): string` → `high` when `$effect >= 2 * $threshold`, `medium` when `>= $threshold`, else `low`.
- Produces: `App\Services\Directives\DirectiveNumber` with `percent(float $fraction, int $decimals = 1): string`, `points(float $fraction, int $decimals = 1): string`, `count(int $value): string`, `allNumbers(array $evidence): array<int, float>`, `appearsIn(string $text, array $evidence): bool` (the guard is tested in Task 7).

- [ ] **Step 1: Write the failing tests**

Every analyzer test starts with `$this->allowSmallSamples();` (trait helper: `config(['directives.min_dataset_rows' => 1, 'directives.min_sample' => 1])`) so fixtures can stay tiny.

```php
public function test_it_flags_a_segment_below_the_dataset_margin(): void
{
    $this->allowSmallSamples();
    [$dataset] = $this->datasetWith($this->rowsForSegment(['EMEA' => [0.02, 0.03], 'AMER' => [0.30, 0.28]]));

    $directives = (new DirectiveAnalyzer)->analyze($dataset);

    $directive = $this->only($directives, 'margin_gap');

    $this->assertSame('pricing', $directive['action']);
    $this->assertSame(['field' => 'region', 'value' => 'EMEA'], $directive['segment']);
    $this->assertSame('high', $directive['priority']);          // 13.25 pts vs a 4 pt threshold
    $this->assertSame(2, $directive['sample_size']);            // EMEA rows only
    $this->assertEqualsWithDelta(0.025, $directive['evidence']['margin'], 0.0001);
    $this->assertEqualsWithDelta(0.1575, $directive['evidence']['dataset_margin'], 0.0001);
    $this->assertStringContainsString('2.5%', $directive['summary']);
}

public function test_it_flags_discounts_that_do_not_pay_for_themselves(): void
{
    $this->allowSmallSamples();
    [$dataset] = $this->datasetWith([
        ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '5', 'discount_rate' => '0.20'],
        ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '5', 'discount_rate' => '0.30'],
        ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '20', 'discount_rate' => '0.02'],
        ['region' => 'EMEA', 'revenue_usd' => '100', 'net_profit_usd' => '20', 'discount_rate' => '0.05'],
    ]);

    $directive = $this->only((new DirectiveAnalyzer)->analyze($dataset), 'discount_not_paying');

    $this->assertSame('discount', $directive['action']);
    $this->assertEqualsWithDelta(0.05, $directive['evidence']['high_discount_margin'], 0.0001);
    $this->assertEqualsWithDelta(0.20, $directive['evidence']['low_discount_margin'], 0.0001);
}

public function test_it_flags_high_margin_segments_with_a_small_volume_share(): void
{
    $this->allowSmallSamples();
    [$dataset] = $this->datasetWith($this->rowsForSegment(
        ['EMEA' => [0.40], 'AMER' => [0.05, 0.05, 0.05, 0.05]],
        units: ['EMEA' => [1], 'AMER' => [20, 20, 20, 20]],
    ));

    $this->assertSame('marketing', $this->only((new DirectiveAnalyzer)->analyze($dataset), 'high_margin_low_volume')['action']);
}

public function test_it_flags_revenue_concentration(): void
{
    $this->allowSmallSamples();
    [$dataset] = $this->datasetWith($this->rowsForSegment(
        ['EMEA' => [0.2, 0.2, 0.2], 'AMER' => [0.2]],
        revenue: ['EMEA' => [900, 900, 900], 'AMER' => [100]],
    ));

    $this->assertSame('risk', $this->only((new DirectiveAnalyzer)->analyze($dataset), 'revenue_concentration')['action']);
}

public function test_it_returns_no_directives_when_the_dataset_is_unrecognisable(): void
{
    $this->allowSmallSamples();
    [$dataset] = $this->datasetWith([['id' => 'a'], ['id' => 'b']]);

    $this->assertSame([], (new DirectiveAnalyzer)->analyze($dataset));
}

public function test_it_skips_segments_under_the_minimum_sample(): void
{
    $this->allowSmallSamples();
    config(['directives.min_sample' => 3]);
    [$dataset] = $this->datasetWith($this->rowsForSegment(['EMEA' => [0.01], 'AMER' => [0.4]]));

    $this->assertSame([], (new DirectiveAnalyzer)->analyze($dataset));
}
```

Also add `tests/Unit/Directives/DirectiveNumberTest.php` in this task:

```php
public function test_it_formats_percent_points_and_counts(): void
{
    $this->assertSame('2.5%', DirectiveNumber::percent(0.025));
    $this->assertSame('4.1 pts', DirectiveNumber::points(0.041));
    $this->assertSame('1,000', DirectiveNumber::count(1000));
}
```

`rowsForSegment(array $marginsBySegment, array $units = [], array $revenue = [])` builds rows with `region`, `revenue_usd` (default 100 per row), `net_profit_usd = revenue * margin`, and optional `units_sold`, so margins are exact.

- [ ] **Step 2: Run it and watch it fail**

Run: `php artisan test --compact tests/Feature/Directives/DirectiveAnalyzerTest.php`
Expected: FAIL — class `DirectiveAnalyzer` not found.

- [ ] **Step 3: Implement the checks and config**

Create `DirectiveNumber` (formats via `number_format`: `percent` = fraction × 100 with `%`, `points` = fraction × 100 with ` pts`, `count` = thousands-separated integer) and the analyzer's title/summary templates on top of it.

Add to `config/directives.php`: `min_dataset_rows => 50`, `min_sample => 30`, `dimension_limit => 2`, `max_directives => 5`, `max_per_check => 2`, `margin_gap_points => 4.0`, `discount_high_threshold => 0.15`, `discount_margin_gap_points => 3.0`, `margin_premium_points => 3.0`, `low_volume_share => 0.10`, `concentration_share => 0.55`, `trend_drop_ratio => 0.20`, `trend_min_rows => 20`, `status_share => 0.15`, `negative_statuses => ['canceled','cancelled','refunded','failed','returned']`, `ai => ['max_items' => 5, 'title_chars' => 90, 'summary_chars' => 220, 'quota_reserve' => 5, 'min_hours_between' => 24]`.

`analyze()` returns `[]` when the sample has fewer than `min_dataset_rows`, or when `roles['dimensions']` is empty, or when `roles['revenue']` is null. Otherwise, for each of the (max 2) dimensions build `SegmentStats` and run:

- **margin_gap** (needs revenue + profit): for each segment with `rows >= min_sample`, `gap = dataset_margin - segment_margin`; emit when `dataset_margin !== null && segment_margin !== null && gap * 100 >= margin_gap_points`. Action `pricing`. Evidence: `dimension, segment, margin, dataset_margin, margin_gap_points, rows, revenue`.
- **discount_not_paying** (needs discount + revenue + profit): split rows into `discount >= discount_high_threshold` and `< threshold`; compute margin per band per segment; emit when `high_rows >= min_sample`, the high band margin is lower by `>= discount_margin_gap_points` points. Action `discount`. Evidence: `dimension, segment, high_discount_margin, low_discount_margin, margin_gap_points, high_discount_rows, low_discount_rows, discount_threshold`.
- **high_margin_low_volume** (needs revenue + profit + quantity, dimension): segments with `rows >= min_sample`, margin premium `>= margin_premium_points` over the dataset margin, and `unit_share <= low_volume_share`. Action `marketing`. Evidence: `dimension, segment, margin, dataset_margin, margin_premium_points, volume_share, units, rows`.
- **revenue_concentration** (needs revenue + dimension): a single segment with `revenue_share >= concentration_share` and at least 2 segments present. Action `risk`. Evidence: `dimension, segment, revenue_share, revenue, dataset_revenue, rows`.

Every emitted candidate carries `sample_size` = the rows behind its evidence (the segment's row count, or the high-discount band count for the discount check).

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Feature/Directives/DirectiveAnalyzerTest.php`
Expected: PASS (6 tests).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Directives/DirectiveAnalyzer.php app/Services/Directives/DirectiveNumber.php config/directives.php tests/Feature/Directives/DirectiveAnalyzerTest.php tests/Unit/Directives/DirectiveNumberTest.php
git commit -m "feat(directives): analyse margin, discount, volume and concentration"
```

---

### Task 6: Trend, stock, status checks, ordering and caps

**Files:**
- Modify: `app/Services/Directives/DirectiveAnalyzer.php`
- Test: `tests/Feature/Directives/DirectiveAnalyzerTest.php`

**Interfaces:**
- Produces: two more candidate checks and the final cap: candidates sorted by priority rank (`high` 3, `medium` 2, `low` 1) descending then `sample_size` descending, filtered to at most `max_per_check` per `check` and at most `max_directives` overall.
- Produces (checks): `trend_drop` (action `marketing` when the dropping measure is revenue/profit, `inventory` when it is units), `slow_moving_stock` (`inventory`), `status_mix` (`risk`).

- [ ] **Step 1: Write the failing tests**

Add `problemRows(): array` to the trait — 40 rows that trigger four checks at once: `region` of `EMEA` (32 rows) and `AMER` (8 rows); `EMEA` revenue 100 per row with margin 0.02 and `AMER` revenue 100 per row with margin 0.40 (→ `margin_gap` and `revenue_concentration`); every fifth row `status = 'canceled'` (8/40 = 20% → `status_mix`); `date` ascending with `units_sold = 5` on the 20 newest rows and `units_sold = 12` on the 20 older ones (→ `trend_drop`).

```php
public function test_it_flags_a_recent_volume_drop(): void
{
    $this->allowSmallSamples();
    config(['directives.trend_min_rows' => 2]);
    [$dataset] = $this->datasetWith($this->datedRows([1, 1, 10, 10]));   // newest two rows: 1 unit each; older two: 10 each

    $directive = $this->only((new DirectiveAnalyzer)->analyze($dataset), 'trend_drop');

    $this->assertSame('inventory', $directive['action']);
    $this->assertEqualsWithDelta(0.9, $directive['evidence']['drop_ratio'], 0.0001);
}

public function test_it_flags_slow_moving_stock_for_a_thin_margin_product(): void
{
    $this->allowSmallSamples();
    config(['directives.trend_min_rows' => 2]);
    [$dataset] = $this->datasetWith([
        // Starter CRM: units falling 10 → 1, thin margin
        ['product' => 'Starter CRM', 'date' => '2026-01-01', 'units_sold' => '10', 'revenue_usd' => '100', 'net_profit_usd' => '3'],
        ['product' => 'Starter CRM', 'date' => '2026-01-02', 'units_sold' => '10', 'revenue_usd' => '100', 'net_profit_usd' => '3'],
        ['product' => 'Starter CRM', 'date' => '2026-02-01', 'units_sold' => '1', 'revenue_usd' => '100', 'net_profit_usd' => '3'],
        ['product' => 'Starter CRM', 'date' => '2026-02-02', 'units_sold' => '1', 'revenue_usd' => '100', 'net_profit_usd' => '3'],
        // Growth Pack: stable units, healthy margin
        ['product' => 'Growth Pack', 'date' => '2026-01-01', 'units_sold' => '10', 'revenue_usd' => '100', 'net_profit_usd' => '30'],
        ['product' => 'Growth Pack', 'date' => '2026-01-02', 'units_sold' => '10', 'revenue_usd' => '100', 'net_profit_usd' => '30'],
        ['product' => 'Growth Pack', 'date' => '2026-02-01', 'units_sold' => '10', 'revenue_usd' => '100', 'net_profit_usd' => '30'],
        ['product' => 'Growth Pack', 'date' => '2026-02-02', 'units_sold' => '10', 'revenue_usd' => '100', 'net_profit_usd' => '30'],
    ]);

    $directive = $this->only((new DirectiveAnalyzer)->analyze($dataset), 'slow_moving_stock');

    $this->assertSame('inventory', $directive['action']);
    $this->assertSame('Starter CRM', $directive['segment']['value']);
}

public function test_it_flags_a_bad_status_mix(): void
{
    $this->allowSmallSamples();
    [$dataset] = $this->datasetWith($this->problemRows());

    $directive = $this->only((new DirectiveAnalyzer)->analyze($dataset), 'status_mix');

    $this->assertSame('risk', $directive['action']);
    $this->assertSame(8, $directive['evidence']['negative_rows']);
}

public function test_it_caps_directives_per_dataset_and_per_check(): void
{
    $this->allowSmallSamples();
    config(['directives.max_directives' => 3, 'directives.max_per_check' => 1]);
    [$dataset] = $this->datasetWith($this->problemRows());

    $directives = (new DirectiveAnalyzer)->analyze($dataset);

    $this->assertCount(3, $directives);
    $this->assertSame(3, count(array_unique(array_column($directives, 'check'))));
}

public function test_it_orders_high_priority_directives_first(): void
{
    $this->allowSmallSamples();
    [$dataset] = $this->datasetWith($this->problemRows());

    $priorities = array_map(
        fn (array $directive): int => ['high' => 3, 'medium' => 2, 'low' => 1][$directive['priority']],
        (new DirectiveAnalyzer)->analyze($dataset),
    );
    $sorted = $priorities;
    rsort($sorted);

    $this->assertSame($sorted, $priorities);
}
```

`datedRows(array $units): array` (trait helper) builds rows newest-last with `date` = `2026-01-01 + i day`, `region`/`product` fixed, `revenue_usd` = 100, `net_profit_usd` = 2 and the given `units_sold`.

- [ ] **Step 2: Run them and watch them fail**

Run: `php artisan test --compact tests/Feature/Directives/DirectiveAnalyzerTest.php`
Expected: FAIL — unknown checks, caps not applied.

- [ ] **Step 3: Implement**

- **trend_drop** (needs `roles.time` and a measure): split the sample by the window's midpoint date range — take the newest `min(trend_min_rows * 2, rows)` dated rows, split in half by record order (newest half = recent) — and compare summed units (preferred, if quantity) else revenue. Emit when `previous > 0` and `(previous - recent) / previous >= trend_drop_ratio` and both halves have `>= trend_min_rows / 2` rows. Segment null. Evidence: `measure, recent_total, previous_total, drop_ratio, recent_rows, previous_rows, window_days` (= 14).
- **slow_moving_stock** (needs time + quantity + dimension, and margin for "thin"): per segment, same recent/previous split as trend; emit when units dropped by `>= trend_drop_ratio`, the segment's margin is below the dataset margin, and both windows have `>= min_sample / 2` rows. Evidence: `dimension, segment, units_recent, units_previous, units_drop_ratio, margin, rows`.
- **status_mix** (needs `roles.status`): share of rows whose status (lowercased) is in `negative_statuses`; emit when `share >= status_share` and rows `>= min_sample`. Segment null. Evidence: `field, negative_statuses, negative_share, rows, negative_rows`.
- Then apply the sort and caps described in Interfaces.

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Feature/Directives/DirectiveAnalyzerTest.php`
Expected: PASS (11 tests).

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Directives/DirectiveAnalyzer.php tests/Feature/Directives/DirectiveAnalyzerTest.php
git commit -m "feat(directives): add trend, stock and status checks with caps"
```

---

### Task 7: Number guard and AI phrasing

**Files:**
- Modify: `app/Services/Directives/DirectiveNumber.php` (add `allNumbers` and `appearsIn`)
- Create: `app/Services/Directives/DirectivePhraser.php`
- Test: `tests/Unit/Directives/DirectiveNumberTest.php` (add guard tests), `tests/Feature/Directives/DirectivePhraserTest.php`

**Interfaces:**
- Produces: `DirectiveNumber::allNumbers(array $evidence): array<int, float>` and `appearsIn(string $text, array $evidence): bool`.
- Produces: `DirectivePhraser::phrase(int $organizationId, array $candidates): array<string, array{title: string, summary: string}>` and `fingerprint(array $candidates): string` (sha1 of `key|title|summary` lines, sorted). Uses `AiProviderResolver`; returns `[]` when no provider resolves.

- [ ] **Step 1: Write the failing tests**

Add to `tests/Unit/Directives/DirectiveNumberTest.php`:

```php
public function test_it_accepts_a_percentage_written_from_a_fraction(): void
{
    $this->assertTrue(DirectiveNumber::appearsIn('EMEA nets 2.5% margin.', ['margin' => 0.025]));
}

public function test_it_accepts_thousands_separators(): void
{
    $this->assertTrue(DirectiveNumber::appearsIn('Revenue was 45,859.54 this week.', ['revenue' => 45859.54]));
}

public function test_it_rejects_a_number_the_evidence_does_not_contain(): void
{
    $this->assertFalse(DirectiveNumber::appearsIn('EMEA nets 12.4% margin.', ['margin' => 0.025]));
}

public function test_it_rejects_text_where_only_one_of_two_numbers_is_evidenced(): void
{
    $this->assertFalse(DirectiveNumber::appearsIn('EMEA nets 2.5% on 900 rows.', ['margin' => 0.025, 'rows' => 4]));
}
```

```php
// tests/Feature/Directives/DirectivePhraserTest.php
public function test_it_returns_nothing_without_an_ai_provider(): void
{
    $organization = Organization::factory()->create();

    $this->assertSame([], (new DirectivePhraser)->phrase($organization->id, [$this->candidate()]));
}

public function test_it_keeps_text_whose_numbers_appear_in_the_evidence(): void
{
    $organization = $this->configureAi(Organization::factory()->create());
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode(['items' => [
        ['key' => 'k1', 'title' => 'Review pricing in EMEA', 'summary' => 'EMEA nets 2.5% against 15.8% across the dataset.'],
    ]])]]]])]);

    $this->assertSame('Review pricing in EMEA', (new DirectivePhraser)->phrase($organization->id, [$this->candidate()])['k1']['title']);
}

public function test_it_drops_text_that_invents_a_number(): void
{
    // same fixture, summary says "EMEA nets 40.2% ..." → result is []
}

public function test_it_drops_unknown_keys_and_overlong_text(): void
{
    // items: key 'nope' and a 300-char summary for k1 → []
}

public function test_it_logs_usage_for_the_call(): void
{
    // after a successful phrase, AiUsageLog has one row with kind 'directives' and status 'ok'
}
```

`candidate()` returns `['key' => 'k1', 'check' => 'margin_gap', 'action' => 'pricing', 'priority' => 'medium', 'segment' => ['field' => 'region', 'value' => 'EMEA'], 'title' => 'Review pricing in EMEA', 'summary' => 'EMEA nets 2.5% against 15.8% across the dataset.', 'evidence' => ['margin' => 0.025, 'dataset_margin' => 0.1575, 'rows' => 4], 'sample_size' => 4]` — a private method of the test class. `configureAi(...)` is the trait helper (Task 3).

- [ ] **Step 2: Run them and watch them fail**

Run: `php artisan test --compact tests/Unit/Directives/DirectiveNumberTest.php tests/Feature/Directives/DirectivePhraserTest.php`
Expected: FAIL — classes not found.

- [ ] **Step 3: Implement**

`DirectiveNumber::allNumbers` walks the evidence array and keeps every `int|float` leaf plus numeric strings (as floats). `appearsIn` extracts tokens with `/\d+(?:[.,]\d+)?%?/u`, normalises each to a float (strip thousands separators, `%` divides by 100), and returns true only when **every** token matches some evidence number within 0.1% relative tolerance against that number, `×100`, or `÷100`.

`DirectivePhraser`: resolve `(new AiProviderResolver)->resolve($organizationId)`; null → `[]`. Build one system message ("rewrite these business directives; keep every number exactly; JSON only `{\"items\":[{\"key\",\"title\",\"summary\"}]}`") and a user message containing the candidates (title, summary, segment, evidence, limits from config). Call `runForJson`, `json_decode`, then keep an item only when: `key` is one of the candidates, `title` ≤ `ai.title_chars`, `summary` ≤ `ai.summary_chars`, and `DirectiveNumber::appearsIn($title.' '.$summary, $candidate['evidence'])`. Record `AiUsageLog::recordFor($organizationId, 'directives', 'ok'|'error', $durationMs, $error, $service->model(), $service->source())` around the call.

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Unit/Directives/DirectiveNumberTest.php tests/Feature/Directives/DirectivePhraserTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Directives/DirectiveNumber.php app/Services/Directives/DirectivePhraser.php tests/Unit/Directives tests/Feature/Directives/DirectivePhraserTest.php
git commit -m "feat(directives): phrase directives with a numeric guard"
```
---

### Task 8: A2UI evidence fragments

**Files:**
- Create: `app/Services/Directives/DirectiveSurfaceBuilder.php`
- Test: `tests/Feature/Directives/DirectiveSurfaceBuilderTest.php`

**Interfaces:**
- Consumes: `QuerySpec`, `QueryRegistry`, `Validator`, `Catalog`.
- Produces: `build(Dataset $dataset, array $directive, array $roles): array{surface: array<string, mixed>, data: array<string, array<string, mixed>|null>}` — `surface` is a validated `section` node, `data` is keyed by child node id.

- [ ] **Step 1: Write the failing test**

```php
public function test_it_builds_a_validated_section_with_a_metric_and_a_peer_table(): void
{
    [$dataset] = $this->datasetWith($this->retailRows());
    $roles = (new ColumnRoles)->detect($dataset);
    $directive = ['key' => 'k1', 'check' => 'margin_gap', 'segment' => ['field' => 'region', 'value' => 'EMEA'], 'evidence' => ['margin' => 0.02], 'sample_size' => 4];

    $fragment = (new DirectiveSurfaceBuilder)->build($dataset, $directive, $roles);

    $this->assertSame('section', $fragment['surface']['component']);
    $this->assertSame('EMEA', $fragment['surface']['props']['title']);
    $this->assertSame(['metric', 'chart', 'table'], array_column($fragment['surface']['children'], 'component'));
    $this->assertTrue((new Validator)->validate($fragment['surface'])->isValid());

    foreach ($fragment['surface']['children'] as $child) {
        $this->assertArrayHasKey($child['id'], $fragment['data']);
        $this->assertNotNull($fragment['data'][$child['id']]);
    }
}

public function test_it_omits_the_chart_when_the_dataset_has_no_time_column(): void
{
    // roles without time → children are metric + table
}

public function test_it_falls_back_to_an_unavailable_node_when_no_measure_can_be_bound(): void
{
    // roles with revenue null → children[0]['component'] === 'unavailable'
}
```

- [ ] **Step 2: Run them and watch them fail**

Run: `php artisan test --compact tests/Feature/Directives/DirectiveSurfaceBuilderTest.php`
Expected: FAIL — class not found.

- [ ] **Step 3: Implement**

Root node: `['id' => 'dir_'.substr(sha1($directive['key']), 0, 12), 'component' => 'section', 'props' => ['title' => $directive['segment']['value'] ?? 'Dataset'], 'binding' => null, 'children' => [...], 'meta' => ['title' => ..., 'hidden' => false, 'origin' => 'system', 'section' => 'directives']]`. Children (ids `dir_<hash>_m|_c|_t`):

1. `metric` props `['label' => 'Revenue total']`, binding `stat_aggregate` `{field: roles.revenue, agg: 'sum'}` — omitted when revenue is null.
2. `chart` props `['kind' => 'line', 'title' => 'Revenue over time']`, binding `time_series` `{x: roles.time, y: roles.revenue, agg: 'sum'}` — only when both time and revenue exist.
3. `table` props `['title' => 'Profit by '.$dimension]`, binding `breakdown` `{field: $dimension, value: roles.profit ?? roles.revenue, agg: 'sum'}` — only when the dimension exists and one measure exists.

When no child can be built, or `Validator` rejects the tree, return a `section` containing one `unavailable` child with `props.reason = 'no_measure'` / `'surface_unbuildable'` and `data => []`. Resolve each child's data with `(new QueryRegistry($dataset->organization_id))->run(QuerySpec::fromArray($child['binding']))?->payload`.

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Feature/Directives/DirectiveSurfaceBuilderTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Directives/DirectiveSurfaceBuilder.php tests/Feature/Directives/DirectiveSurfaceBuilderTest.php
git commit -m "feat(directives): build A2UI evidence fragments"
```

---

### Task 9: Repository, generation job, command, ingest hook

**Files:**
- Create: `app/Services/Directives/DirectiveRepository.php`
- Create: `app/Jobs/GenerateDirectives.php`
- Create: `app/Console/Commands/GenerateDirectivesCommand.php`
- Modify: `app/Jobs/RunPipeline.php:153` (dispatch after `DashboardGenerator`)
- Test: `tests/Feature/Directives/GenerateDirectivesTest.php`, `tests/Feature/Directives/GenerateDirectivesCommandTest.php`

**Interfaces:**
- Produces: `DirectiveRepository::synchronize(int $organizationId, int $datasetId, array $candidates): void`, `prune(int $datasetId): void`, `ruleFingerprints(int $datasetId): array<string, string>`.
- Produces: `GenerateDirectives implements ShouldQueue` with `__construct(int $datasetId, int $organizationId)`, `$tries = 2`, `handle(DirectiveAnalyzer $analyzer, DirectiveSurfaceBuilder $surfaceBuilder, DirectivePhraser $phraser, DirectiveRepository $repository): void`.
- Produces: `directives:generate {--dataset=} {--organization=}` (uses `GenerateDirectives::dispatchSync` per dataset).
- Produces (reconcile rules): candidates upsert by `(dataset_id, key)`; rows with `status = new` are updated (`evidence`, `surface`, `surface_data`, `sample_size`, `computed_at`, `rule_fingerprint`); rows with `status` `dismissed`/`done` are never modified; `new` rows whose key is absent from the run are deleted.
- Produces (phrasing gate, in `handle`, before `synchronize`): phrase only when (a) the candidates' `fingerprint` differs from `ruleFingerprints($datasetId)` for at least one key, (b) `max(ai_phrased_at)` for the dataset is more than `ai.min_hours_between` ago (or null), and (c) `AiProviderResolver::resolveWithReason()->service` is non-null and, when the resolved service is managed, `remainingToday($organizationId) > ai.quota_reserve`. Phrased text sets `source = 'ai'` and `ai_phrased_at = now()`; otherwise `source = 'rules'`.

- [ ] **Step 1: Write the failing test**

```php
public function test_it_writes_directives_with_surface_and_resolved_data(): void
{
    [$dataset] = $this->datasetWith($this->retailRowsWithABadSegment());

    (new GenerateDirectives($dataset->id, $dataset->organization_id))->handle(
        new DirectiveAnalyzer, new DirectiveSurfaceBuilder, new DirectivePhraser, new DirectiveRepository,
    );

    $directive = Directive::where('dataset_id', $dataset->id)->firstOrFail();
    $this->assertSame('new', $directive->status);
    $this->assertSame('section', $directive->surface['component']);
    $this->assertNotEmpty($directive->surface_data);
    $this->assertSame('rules', $directive->source);
}

public function test_it_updates_new_rows_and_freezes_dismissed_rows(): void
{
    // run once, dismiss one via Directive::update(['status' => 'dismissed']) with a sentinel title,
    // add more bad rows, run again:
    // - the dismissed row keeps its sentinel title and evidence
    // - the still-triggering 'new' row keeps its id and gets a newer computed_at
    // - no duplicate keys
}

public function test_it_removes_new_directives_that_no_longer_trigger(): void
{
    // run once, then delete the offending records, run again → no 'new' rows remain
}

public function test_it_keeps_template_copy_when_the_ai_call_fails(): void
{
    // configureAi + Http::fake(500) → job returns normally, rows exist with source = 'rules',
    // and AiUsageLog has a 'directives'/'error' row
}

public function test_a_second_run_produces_no_duplicate_keys(): void
{
    [$dataset] = $this->datasetWith($this->retailRowsWithABadSegment());
    $handle = fn () => (new GenerateDirectives($dataset->id, $dataset->organization_id))->handle(
        new DirectiveAnalyzer, new DirectiveSurfaceBuilder, new DirectivePhraser, new DirectiveRepository,
    );

    $handle();
    $keys = Directive::where('dataset_id', $dataset->id)->pluck('key')->all();
    $handle();

    $this->assertSame($keys, Directive::where('dataset_id', $dataset->id)->orderBy('id')->pluck('key')->all());
    $this->assertSame(count($keys), count(array_unique($keys)));
}

public function test_it_skips_phrasing_when_the_rule_copy_is_unchanged(): void
{
    $this->configureAi($this->organization);
    Http::fake(['*' => Http::response($this->phrasingResponse())]);

    run the job twice; Http::assertSentCount(1);          // second run had an identical fingerprint
}

public function test_it_skips_phrasing_when_phrased_recently(): void
{
    // seed a directive row with ai_phrased_at = now()->subHour() and a differing fingerprint
    // Http::assertNothingSent()
}

public function test_it_skips_phrasing_when_the_managed_quota_is_low(): void
{
    // managed config (config('ai.managed')) + 24 of 25 used → Http::assertNothingSent(),
    // directives still written with source = 'rules'
}

public function test_a_successful_pipeline_run_dispatches_the_job(): void
{
    Queue::fake();

    // arrange a successful RunPipeline run (see tests/Feature/SnapshotBuilderTest.php / PipelineRunTest for the pattern)

    Queue::assertPushed(GenerateDirectives::class, fn ($job): bool => $job->datasetId === $dataset->id);
}
```

- [ ] **Step 2: Run them and watch them fail**

Run: `php artisan test --compact tests/Feature/Directives/GenerateDirectivesTest.php`
Expected: FAIL — job/repository not found.

- [ ] **Step 3: Implement**

`DirectiveRepository` uses `Directive::withoutGlobalScopes()` for reads/writes keyed by explicit ids (jobs run without a tenant context) and always sets `organization_id`. `GenerateDirectives` logs and returns on `Throwable` around analysis only when the dataset is gone (`Dataset::withoutGlobalScopes()->find($datasetId)` null → return); other exceptions propagate so the queue retries. Add `GenerateDirectives::dispatch($dataset->id, $this->organizationId)` immediately after `(new DashboardGenerator)->generateForOrganization(...)` in `RunPipeline::handle` (inside the success branch, before `catch`).

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Feature/Directives/GenerateDirectivesTest.php tests/Feature/Directives/GenerateDirectivesCommandTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Directives/DirectiveRepository.php app/Jobs/GenerateDirectives.php app/Console/Commands/GenerateDirectivesCommand.php app/Jobs/RunPipeline.php tests/Feature/Directives
git commit -m "feat(directives): generate and reconcile directives after ingest"
```

---

### Task 10: Page payloads, status endpoint

**Files:**
- Modify: `app/Services/Directives/DirectiveRepository.php` (read methods + `payload`)
- Create: `app/Http/Controllers/DirectiveController.php`
- Modify: `routes/web.php` (after the `insights` route)
- Modify: `app/Http/Controllers/DatasetController.php` (Inertia props of `show`)
- Modify: `app/Http/Controllers/InsightController.php` (Inertia props of `index`)
- Test: `tests/Feature/Directives/DirectivePagesTest.php`, `tests/Feature/Directives/DirectiveStatusTest.php`

**Interfaces:**
- Produces: `DirectiveRepository::forDataset(int $datasetId): array{active: array<int, array<string, mixed>>, resolved: array<int, array<string, mixed>>, resolved_count: int}`, `forOrganization(int $organizationId, ?int $datasetId, int $limit): array<int, array<string, mixed>>`.
- Produces: payload shape `{id:int, dataset_id:int, dataset_name:?string, action:string, priority:string, title:string, summary:string, segment:?array, evidence:array, sample_size:int, computed_at:?string, surface:array, surface_data:array, status:string}` (org list adds `dataset_name`; dataset list does not need it but may include it).
- Produces: `PATCH directives/{directive}` → `DirectiveController@update`, name `directives.update`, body `status` in `new,dismissed,done`; redirect back with `success` flash; writes `AuditService::record('updated', $directive, 'Changed a directive status.')`.
- Produces: Inertia props `directives` on `Datasets/Show` (the object above) and `Insights/Index` (array of payloads).

- [ ] **Step 1: Write the failing tests**

```php
public function test_the_dataset_page_lists_active_directives(): void
{
    $directive = Directive::factory()->create([... org + dataset ...]);

    $this->actingAs($user)->get(route('datasets.show', $dataset))
        ->assertInertia(fn ($page) => $page
            ->component('Datasets/Show')
            ->has('directives.active', 1)
            ->where('directives.active.0.title', $directive->title)
            ->has('directives.active.0.surface'));
}

public function test_the_dataset_page_separates_resolved_directives(): void
{
    // one new + one dismissed → active has 1, resolved has 1, resolved_count = 1
}

public function test_the_insights_page_shows_the_top_three(): void
{
    // four 'new' directives across two datasets with priorities high,high,medium,low
    // → insights prop 'directives' has 3, ordered high first, each with dataset_name
}

public function test_a_member_can_dismiss_a_directive(): void
{
    $this->actingAs($user)->patch(route('directives.update', $directive), ['status' => 'dismissed'])
        ->assertRedirect();

    $this->assertSame('dismissed', $directive->fresh()->status);
}

public function test_a_directive_from_another_workspace_is_not_found(): void
{
    // directive in another org; acting as this org's user → assertNotFound()
}

public function test_an_invalid_status_is_rejected(): void
{
    $this->actingAs($user)->patch(route('directives.update', $directive), ['status' => 'archived'])
        ->assertSessionHasErrors('status');
}
```

- [ ] **Step 2: Run them and watch them fail**

Run: `php artisan test --compact tests/Feature/Directives/DirectivePagesTest.php tests/Feature/Directives/DirectiveStatusTest.php`
Expected: FAIL — route/prop missing.

- [ ] **Step 3: Implement**

Read methods order `new` rows by priority rank (`high,medium,low`) then `computed_at` desc; `resolved` = `dismissed`/`done`, latest first. `forOrganization` filters `status = new`, optionally by dataset, and joins dataset names (eager-load `dataset`); the Insights page calls it as `forOrganization($organizationId, null, 3)`. `payload()` casts `computed_at?->toIso8601String()`. Add the route inside the authenticated group next to `insights`, and add `directives` to both controllers' `Inertia::render` arrays. `DatasetController@show` must use `(new DirectiveRepository)->forDataset($dataset->id)` — no per-request aggregation.

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Feature/Directives/DirectivePagesTest.php tests/Feature/Directives/DirectiveStatusTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/DirectiveController.php app/Http/Controllers/DatasetController.php app/Http/Controllers/InsightController.php routes/web.php app/Services/Directives/DirectiveRepository.php tests/Feature/Directives
git commit -m "feat(directives): expose directives on pages and allow dismissing"
```

---

### Task 11: Directive cards and evidence UI

**Files:**
- Create: `resources/js/Components/Directives/DirectiveCard.vue`
- Create: `resources/js/Components/Directives/DirectiveList.vue`
- Modify: `resources/js/Pages/Datasets/Show.vue` (render `<DirectiveList>` above the stat grid)
- Modify: `resources/js/Pages/Insights/Index.vue` (a "Directives today" card near the top)
- Test: `resources/js/Components/Directives/__tests__/directiveCard.test.js`

**Interfaces:**
- Consumes: payload shape from Task 10; `SurfaceView` (`tree`, `data`, `bindings`), `Badge`, `Button`, `EmptyState`, `Icon`.
- Produces: `DirectiveCard` props `{directive: Object, readonly: Boolean}` emitting `status` with `'dismissed'|'done'`; `DirectiveList` props `{directives: Object}` (the `{active, resolved, resolved_count}` object) posting `router.patch(route('directives.update', directive.id), {status})`.

- [ ] **Step 1: Write the failing test**

```js
it('renders the title, action badge and sample size', () => {
    const wrapper = mount(DirectiveCard, { props: { directive: sample } });

    expect(wrapper.text()).toContain('Review pricing in EMEA');
    expect(wrapper.text()).toContain('Pricing');
    expect(wrapper.text()).toContain('4 records');
});

it('hides the evidence surface until it is toggled', async () => {
    const wrapper = mount(DirectiveCard, { props: { directive: sample }, global: { stubs: { SurfaceView: { template: '<div class="surface-stub" />' } } } });

    expect(wrapper.find('.surface-stub').exists()).toBe(false);
    await wrapper.find('[data-test="evidence-toggle"]').trigger('click');
    expect(wrapper.find('.surface-stub').exists()).toBe(true);
});

it('emits a status change when dismissed', async () => {
    const wrapper = mount(DirectiveCard, { props: { directive: sample } });

    await wrapper.find('[data-test="dismiss"]').trigger('click');
    expect(wrapper.emitted('status')[0]).toEqual(['dismissed']);
});
```

`sample` mirrors the Task 10 payload with `action: 'pricing'`, `sample_size: 4`, `segment: {field:'region', value:'EMEA'}`, a valid `section` `surface`, and `surface_data: {}`.

- [ ] **Step 2: Run it and watch it fail**

Run: `npm test -- resources/js/Components/Directives`
Expected: FAIL — component not found.

- [ ] **Step 3: Implement**

`DirectiveCard`: card with action badge (map `discount → Discount`, `inventory → Inventory`, `marketing → Marketing`, `pricing → Pricing`, `risk → Risk`, `focus → Focus`), priority dot, title, summary, `segment.value`, `{{ directive.sample_size }} records`, toggle button `data-test="evidence-toggle"` that renders `<SurfaceView :tree="directive.surface" :data="directive.surface_data" :bindings="{}" />`, and (when `!readonly`) `Dismiss` (`data-test="dismiss"`) and `Done` (`data-test="done"`) buttons. Resolved rows render with `readonly` and an "as of {{ date }}" line. `DirectiveList`: renders active cards, or `EmptyState` with title "No directives yet" and description "Directives appear once a dataset has enough recognisable columns."; resolved rows inside `<details>` summarised by `resolved_count`.

Page wiring: `Datasets/Show.vue` declares the prop `directives: { type: Object, required: false, default: null }` and renders `<DirectiveList v-if="directives" :directives="directives" />` between `PageHeader` and the stat grid. `Insights/Index.vue` declares `directives: { type: Array, default: () => [] }` and renders a `Card` titled "Directives today" (near the top, after the page header) that holds one readonly `DirectiveCard` per item, each wrapped in `<Link :href="route('datasets.show', directive.dataset_id)">`; when the array is empty the card shows `EmptyState` with the same copy. No status buttons on the Insights strip.

- [ ] **Step 4: Verify**

Run: `npm test -- resources/js/Components/Directives`
Expected: PASS.
Run: `npm run build`
Expected: build succeeds (no missing-manifest errors).

- [ ] **Step 5: Commit**

```bash
git add resources/js/Components/Directives resources/js/Pages/Datasets/Show.vue resources/js/Pages/Insights/Index.vue
git commit -m "feat(directives): show directive cards with A2UI evidence"
```

---

### Task 12: Copilot tool with a compact payload

**Files:**
- Modify: `app/Services/Ai/AiToolResult.php` (optional payload)
- Modify: `app/Services/Ai/ToolRegistry.php` (register the tool)
- Create: `app/Services/Ai/Tools/GetDirectivesTool.php`
- Test: `tests/Feature/A2ui/GetDirectivesToolTest.php`, modify `tests/Feature/A2ui/RenderSurfaceToolTest.php`

**Interfaces:**
- Consumes: `DirectiveRepository::forOrganization(int $organizationId, ?int $datasetId, int $limit): array<int, array<string, mixed>>` (Task 10).
- Produces: `AiToolResult::withSurface(Surface $surface, array $payload = [])`; `toArray(): array{result: array, surface: array, rendered: true}` (payload first so it survives the 4000-character truncation in `AiService::toolResultContent`).
- Produces: `GetDirectivesTool implements AiTool` — name `get_directives`, parameters `{dataset_id?: integer, limit?: integer}` (default limit 3, max 5), returns `AiToolResult::withSurface($surface, ['directives' => $compact])->toArray()`, or `['error' => ...]` when no workspace is in context. Compact item: `{id:int, dataset_id:int, action:string, priority:string, segment:?array, title:string, summary:string, evidence:array, sample_size:int}`. The surface tree is a `container` whose children are the stored `section` fragments **with every `binding` set to `null`** (data is pre-resolved), and `data` is the merged `surface_data` maps; `bindings` is `[]`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_it_returns_a_surface_with_one_section_per_directive(): void
{
    Directive::factory()->count(2)->create(['organization_id' => $this->organization->id, 'status' => 'new']);

    $result = (new GetDirectivesTool)->execute([]);

    $this->assertSame('container', $result['surface']['tree']['component']);
    $this->assertCount(2, $result['surface']['tree']['children']);
    $this->assertSame([], $result['surface']['bindings']);
}

public function test_it_returns_a_compact_payload_before_the_surface(): void
{
    Directive::factory()->create(['organization_id' => $this->organization->id, 'status' => 'new']);

    $result = (new GetDirectivesTool)->execute([]);

    $this->assertSame(['result', 'surface', 'rendered'], array_keys($result));
    $this->assertSame('pricing', $result['result']['directives'][0]['action']);
}

public function test_it_caps_and_filters_by_dataset(): void
{
    // 6 directives overall, 2 in the target dataset → execute(['dataset_id' => X, 'limit' => 5]) returns 2
}

public function test_it_reports_an_empty_workspace_without_erroring(): void
{
    $result = (new GetDirectivesTool)->execute([]);

    $this->assertSame([], $result['result']['directives']);
    $this->assertArrayNotHasKey('error', $result);
}

public function test_render_surface_still_returns_its_surface(): void
{
    $result = (new RenderSurfaceTool)->execute(['component' => 'metric', 'props' => ['label' => 'X']]);

    $this->assertTrue($result['rendered']);
    $this->assertSame([], $result['result']);
    $this->assertArrayHasKey('surface', $result);
}
```

- [ ] **Step 2: Run them and watch them fail**

Run: `php artisan test --compact tests/Feature/A2ui/GetDirectivesToolTest.php`
Expected: FAIL — tool not found.

- [ ] **Step 3: Implement**

`AiToolResult` gains the payload; keep `rendered = true`. The tool resolves `Organization::currentId()`, reads directives through `DirectiveRepository::forOrganization(...)` (Task 10), strips bindings recursively, composes the container with `meta` `['title' => 'Directives', 'hidden' => false, 'origin' => 'system', 'section' => 'directives']`, and returns the compact payload. Register the tool in `ToolRegistry`. Description: "List this workspace's current business directives (pricing, discount, inventory, marketing, risk) with their evidence, rendered as a surface. Use when the user asks what to do next or what the data suggests."

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Feature/A2ui/GetDirectivesToolTest.php tests/Feature/A2ui/RenderSurfaceToolTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Services/Ai app/Services/Directives/DirectiveRepository.php tests/Feature/A2ui/GetDirectivesToolTest.php tests/Feature/A2ui/RenderSurfaceToolTest.php
git commit -m "feat(ai): expose directives to the copilot as a surface"
```

---

### Task 13: Weekly digest

**Files:**
- Modify: `app/Console/Commands/SendWeeklyDigest.php`
- Modify: `app/Notifications/WeeklyDigest.php`
- Modify: `resources/views/mail/weekly-digest.blade.php`
- Test: `tests/Feature/NotificationEmailsTest.php`

**Interfaces:**
- Produces: `WeeklyDigest::__construct(string $organizationName, array $summary, array $directives = [])` where each directive is `['action' => string, 'title' => string, 'summary' => string]`; the mailed view lists up to 3 of them after the counters, and renders exactly as before when `$directives === []`.

- [ ] **Step 1: Write the failing test**

```php
public function test_the_digest_lists_the_workspace_top_directives(): void
{
    Notification::fake();
    // org + opted-in user + a recent run (so the digest sends) + one 'new' directive

    $this->artisan('notifications:digest')->assertExitCode(0);

    Notification::assertSentTo($user, WeeklyDigest::class, fn (WeeklyDigest $notification): bool => count($notification->directives) === 1
        && $notification->directives[0]['title'] === $directive->title);
}

public function test_the_digest_still_sends_when_a_workspace_has_no_directives(): void
{
    // same, no directives → directives === []
}
```

- [ ] **Step 2: Run them and watch them fail**

Run: `php artisan test --compact tests/Feature/NotificationEmailsTest.php`
Expected: FAIL — `WeeklyDigest` has no `directives`.

- [ ] **Step 3: Implement**

In the command, `$directives = (new DirectiveRepository)->forOrganization($organization->id, null, 3)` mapped to `['action' => ..., 'title' => ..., 'summary' => ...]`; pass to `new WeeklyDigest($organization->name, $summary, $directives)`. In the view add a "What to do next" block rendered only when `! empty($directives)`, numbering each `{{ $loop->iteration }}. **{{ $directive['title'] }}** — {{ $directive['summary'] }}`.

- [ ] **Step 4: Run the tests again**

Run: `php artisan test --compact tests/Feature/NotificationEmailsTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Console/Commands/SendWeeklyDigest.php app/Notifications/WeeklyDigest.php resources/views/mail/weekly-digest.blade.php tests/Feature/NotificationEmailsTest.php
git commit -m "feat(directives): include top directives in the weekly digest"
```

---

## Final verification

- [ ] `php artisan test --compact` — whole suite passes.
- [ ] `npm test` — component tests pass.
- [ ] `npm run build` — assets build.
- [ ] `vendor/bin/pint --format agent` — no style changes left.
- [ ] Manual: `php artisan directives:generate --dataset=<id>` on a retail-like dataset, then open the dataset page and confirm cards, evidence surfaces, dismiss/done, and the Insights strip.
