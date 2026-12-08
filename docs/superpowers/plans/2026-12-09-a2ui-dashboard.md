# A2UI Adaptive Dashboard Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the twelve hardcoded dashboard widget templates with an A2UI v1.0 surface — a validated component tree plus a data model — rendered by our own Vue renderer, with a working agent action channel.

**Architecture:** Extract the eleven data shapes out of `SnapshotBuilder` into a query registry keyed by query identity, so a component tree can reference shared queries without recomputation. Persist a component tree in `dashboards.layout` alongside untouched legacy widgets, and assemble a surface (tree + resolved data model) at read time from `dashboard_snapshots`. One catalog declaration drives validation, the curator prompt, and the client renderer.

**Tech Stack:** PHP 8.3, Laravel 13, Inertia v2, Vue 3.4, Tailwind v4, PHPUnit 12, vitest (new dev dependency, approved).

**Spec:** `docs/superpowers/specs/2026-12-09-a2ui-dashboard-design.md`

## Global Constraints

- PHP 8.3+ / Laravel 13; every new PHP file uses `declare(strict_types=1)` only if sibling files do — they do not, so do not add it.
- Explicit return types and parameter type hints on every method. Curly braces on every control structure.
- Use `php artisan make:` for new classes, migrations, and tests, with `--no-interaction`.
- Tests are PHPUnit, created with `php artisan make:test --phpunit {Name}`. Most tests are feature tests. Use factories, never hand-built models, when factories exist.
- Never write raw Tailwind colour utilities for themeable chrome — use the Ledger tokens in `resources/css/app.css`. Status is a tinted badge with a leading dot; brand is text or a solid button. Hairline borders, no drop shadows on data surfaces.
- Motion is guarded by `prefers-reduced-motion`.
- Every model query stays organization-scoped. New handlers re-resolve their subject through scoped models; client-supplied ids never establish scope.
- Validation budgets, exact values: nodes per surface `200`, tree depth `8`, distinct query bindings per surface `12`, serialized props per node `4096` bytes.
- Sample limit for record aggregation stays `1000` (`SnapshotBuilder::SAMPLE_LIMIT`).
- Run `vendor/bin/pint --dirty --format agent` after any PHP edit, and `php artisan test --compact` before every commit.
- Do not add any dependency other than vitest.

## Review Focus

These are the inputs and conditions most likely to bite a real user. Each is pinned by a test in the task named.

1. **AI emits a component name that is not in the catalog.** A reasonable person expects the rest of the dashboard to render and the bad node to be absent — never a blank page or a broken grid. (Task 5, Task 15)
2. **A tree references a dataset that was deleted after the tree was saved.** The node should degrade to a visible "unavailable" state and its siblings must still render. (Task 5, Task 10)
3. **Record data contains text that looks like instructions or markup.** It must reach the screen as inert text, and nodes carrying props outside the catalog's declared set must be dropped rather than forwarded to the browser. (Task 5, Task 11)
4. **An action is invoked for a record belonging to another organization.** Expect `403`, no mutation, and no success audit entry. (Task 17)
5. **A surface whose tree resolves to more than twelve distinct queries.** Expect the excess bindings to be rejected while the surface still renders within budget — this is the guard against the performance anti-goal. (Task 5, Task 10)

---

## Phase 1 — Extract the query layer

### Task 1: Query identity

**Files:**
- Create: `app/Services/A2ui/Data/QuerySpec.php`
- Create: `app/Services/A2ui/Data/QueryResult.php`
- Create: `app/Services/A2ui/Data/Query.php`
- Test: `tests/Unit/A2ui/QuerySpecTest.php`, `tests/Unit/A2ui/QueryResultTest.php`

**Interfaces:**
- Produces: `QuerySpec::__construct(string $name, ?int $datasetId, array $params)`, `QuerySpec::key(): string`, `QuerySpec::toArray(): array`, `QuerySpec::fromArray(array $data): ?self`; `QueryResult::__construct(string $key, array $payload, \DateTimeInterface $computedAt)`; `Query::name(): string`, `Query::execute(int $organizationId, ?int $datasetId, array $params): array`

- [ ] **Step 1: Write the failing tests**

```php
// tests/Unit/A2ui/QuerySpecTest.php
public function test_key_is_stable_and_param_order_independent(): void
{
    $a = new QuerySpec('stat_aggregate', 3, ['agg' => 'sum', 'field' => 'total']);
    $b = new QuerySpec('stat_aggregate', 3, ['field' => 'total', 'agg' => 'sum']);

    $this->assertSame($a->key(), $b->key());
    $this->assertStringStartsWith('stat_aggregate:3:', $a->key());
}

public function test_key_differs_by_dataset_and_params(): void
{
    $this->assertNotSame(
        (new QuerySpec('stat_aggregate', 3, ['field' => 'total']))->key(),
        (new QuerySpec('stat_aggregate', 4, ['field' => 'total']))->key(),
    );
}

public function test_round_trips_through_array(): void
{
    $spec = new QuerySpec('top_n', 7, ['group_by' => 'sku', 'agg' => 'count', 'n' => 10]);

    $this->assertSame($spec, QuerySpec::fromArray($spec->toArray()));
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Unit/A2ui/QuerySpecTest.php`
Expected: FAIL — `Class "App\Services\A2ui\Data\QuerySpec" not found`

- [ ] **Step 3: Implement the three classes**

`QuerySpec::key()` sorts params by key with `ksort` before hashing, so key equality is order-independent:

```php
public function key(): string
{
    $params = $this->params;
    ksort($params);

    return sprintf('%s:%d:%s', $this->name, $this->datasetId ?? 0, sha1((string) json_encode($params, JSON_THROW_ON_ERROR)));
}
```

`QuerySpec::fromArray()` returns `null` when `name` is missing or not a string, `dataset_id` is neither null nor int, or `params` is not an array.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Unit/A2ui/QuerySpecTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/A2ui/Data tests/Unit/A2ui
git commit -m "feat(a2ui): add query identity and result types"
```

### Task 2: The eleven query classes

**Files:**
- Create: `app/Services/A2ui/Data/Queries/{StatAggregate,TimeSeries,TopN,Breakdown,Freshness,PipelineStats,RunVolume,AlertsFeed,ActivityFeed,TopDatasets,AnomalyFlag}Query.php`
- Create: `app/Services/A2ui/Data/QueryRegistry.php`
- Modify: `app/Services/Dashboard/SnapshotBuilder.php` (bodies move out; keep the public method for Task 3)
- Test: `tests/Feature/A2ui/QueryRegistryTest.php`

**Interfaces:**
- Consumes: `Query`, `QuerySpec`, `QueryResult` from Task 1
- Produces: `QueryRegistry::__construct(int $organizationId)`, `QueryRegistry::make(QuerySpec $spec): ?Query`, `QueryRegistry::run(QuerySpec $spec): ?QueryResult`, `QueryRegistry::names(): array`; each query's `execute(int $organizationId, ?int $datasetId, array $params): array` returning exactly the payload shape `SnapshotBuilder` returned for that template.

- [ ] **Step 1: Write the failing test**

```php
// tests/Feature/A2ui/QueryRegistryTest.php
public function test_every_registered_query_has_a_name_and_runs(): void
{
    $org = Organization::factory()->create();
    [$connection, $dataset] = /* factory chain with one numeric column 'total' and one timestamp column 'date' */;
    DataRecord::factory()->for($dataset)->create(['data' => ['total' => 10, 'date' => '2026-01-01', 'status' => 'paid']]);

    $registry = new QueryRegistry($org->id);

    $this->assertCount(11, $registry->names());

    foreach ($registry->names() as $name) {
        $this->assertNotNull($registry->make(new QuerySpec($name, $dataset->id, [])), $name);
    }
}

public function test_run_returns_a_result_keyed_by_spec(): void
{
    // ... same fixtures ...
    $spec = new QuerySpec('stat_aggregate', $dataset->id, ['agg' => 'sum', 'field' => 'total']);
    $result = (new QueryRegistry($org->id))->run($spec);

    $this->assertSame($spec->key(), $result->key);
    $this->assertSame(10, (int) $result->payload['value']);
}

public function test_unknown_query_name_resolves_to_null(): void
{
    $this->assertNull((new QueryRegistry(1))->make(new QuerySpec('nope', null, [])));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/A2ui/QueryRegistryTest.php`
Expected: FAIL — `Class "App\Services\A2ui\Data\QueryRegistry" not found`

- [ ] **Step 3: Implement**

Move each branch of `SnapshotBuilder::buildWidget`'s `match` into its query class **body verbatim**, changing only `$widget['params']['x']` to `$params['x']` and `$widget['dataset_id']` to `$datasetId`. Payload shapes must not change — `resources/js/Components/DashboardWidgets/*.vue` depends on them until Task 20.

`QueryRegistry` holds `private const QUERIES = ['stat_aggregate' => StatAggregateQuery::class, ...]` mapping all eleven names, and `run()` returns `new QueryResult($spec->key(), $query->execute(...), now())`.

`SnapshotBuilder` keeps `SAMPLE_LIMIT`, `recordsFor`, `numericValues`, and `aggregate` as `protected` members on a `App\Services\A2ui\Data\RecordAggregator` trait that the query classes use — do not duplicate that logic eleven times.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/A2ui/QueryRegistryTest.php`
Expected: PASS

- [ ] **Step 5: Verify no payload drift**

Run: `php artisan test --compact tests/Feature/SnapshotBuilderTest.php tests/Feature/AnomalyFlagSnapshotTest.php`
Expected: PASS (these assert the existing payload shapes)

- [ ] **Step 6: Commit**

```bash
git add app/Services/A2ui app/Services/Dashboard/SnapshotBuilder.php tests/Feature/A2ui
git commit -m "feat(a2ui): move dashboard data shapes into a query registry"
```

### Task 3: Snapshots keyed by query identity

**Files:**
- Modify: `app/Services/Dashboard/SnapshotBuilder.php`
- Modify: `app/Http/Controllers/DashboardController.php:24-80`
- Test: `tests/Feature/A2ui/SnapshotQueryKeyTest.php`

**Interfaces:**
- Consumes: `QueryRegistry::run(QuerySpec)`, `QuerySpec`
- Produces: `SnapshotBuilder::specForWidget(array $widget): ?QuerySpec`, `SnapshotBuilder::keyFor(array $widget): string` (now returns the query key), `SnapshotBuilder::buildWidget(Dashboard $dashboard, array $widget): void` (unchanged signature)

- [ ] **Step 1: Write the failing test**

```php
// tests/Feature/A2ui/SnapshotQueryKeyTest.php
public function test_two_widgets_with_the_same_query_share_one_snapshot(): void
{
    // two widgets on the same dataset, same agg+field, different titles/ids
    $builder->buildWidget($dashboard, $widgetA);
    $builder->buildWidget($dashboard, $widgetB);

    $this->assertSame(SnapshotBuilder::keyFor($widgetA), SnapshotBuilder::keyFor($widgetB));
    $this->assertDatabaseCount('dashboard_snapshots', 1);
}

public function test_key_for_matches_the_query_spec_key(): void
{
    $widget = ['template' => 'stat_card', 'dataset_id' => 3, 'params' => ['agg' => 'sum', 'field' => 'total']];

    $this->assertSame(
        (new QuerySpec('stat_aggregate', 3, ['agg' => 'sum', 'field' => 'total']))->key(),
        SnapshotBuilder::keyFor($widget),
    );
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/A2ui/SnapshotQueryKeyTest.php`
Expected: FAIL — the two keys differ (`stat_card:…` vs `stat_card:…` with different ids still same today, but `keyFor` does not delegate to `QuerySpec`)

- [ ] **Step 3: Implement**

Add `private const TEMPLATE_QUERIES = ['stat_card' => 'stat_aggregate', 'line_chart' => 'time_series', 'bar_chart' => 'time_series', ...]` covering all twelve templates. `specForWidget()` returns `null` for an unknown template. `keyFor()` returns `specForWidget($widget)?->key() ?? ''`. `buildWidget()` runs the query through `QueryRegistry` and writes `data`/`computed_at` into `DashboardSnapshot::updateOrCreate` as today.

In `DashboardController::index`, replace the `keyFor` calls with `SnapshotBuilder::keyFor` (already the case) — the change is that missing snapshots are now rebuilt via the registry, which the existing loop already does through `buildWidget`. No behaviour change is expected beyond key values.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/A2ui/SnapshotQueryKeyTest.php tests/Feature/DashboardPageTest.php tests/Feature/DashboardIngestHookTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/Dashboard/SnapshotBuilder.php app/Http/Controllers/DashboardController.php tests/Feature/A2ui
git commit -m "feat(a2ui): key dashboard snapshots on query identity"
```

---

## Phase 2 — Catalog, validator, translation, generator

### Task 4: The catalog

**Files:**
- Create: `app/Services/A2ui/Catalog/ComponentSpec.php`
- Create: `app/Services/A2ui/Catalog/FunctionSpec.php`
- Create: `app/Services/A2ui/Catalog.php`
- Test: `tests/Unit/A2ui/CatalogTest.php`

**Interfaces:**
- Produces: `Catalog::VERSION` (int, starts at `1`); `Catalog::components(): array<string, ComponentSpec>`; `Catalog::has(string $component): bool`; `Catalog::functions(): array<string, FunctionSpec>`; `ComponentSpec::$name`, `$isContainer`, `$props` (`array<string, array{type: string, values?: array<int, string>, required?: bool}>`), `$binding` (`?string` query name); `FunctionSpec::$name`, `$arguments`, `$requiresUserActivation`; `Catalog::forClient(): array` (name, version, components, functions)

- [ ] **Step 1: Write the failing test**

```php
public function test_catalog_declares_the_expected_components(): void
{
    $this->assertEqualsCanonicalizing([
        'activity_feed', 'alerts_feed', 'chart', 'container', 'control',
        'freshness', 'list', 'metric', 'section', 'stats', 'table', 'text', 'unavailable',
    ], array_keys(Catalog::components()));
}

public function test_only_container_and_section_accept_children(): void
{
    foreach (Catalog::components() as $name => $spec) {
        $this->assertSame(in_array($name, ['container', 'section'], true), $spec->isContainer, $name);
    }
}

public function test_every_data_component_binds_a_registered_query(): void
{
    $registryNames = (new QueryRegistry(1))->names();

    foreach (Catalog::components() as $name => $spec) {
        if ($spec->binding !== null) {
            $this->assertContains($spec->binding, $registryNames, $name);
        }
    }
}

public function test_control_targets_only_declared_functions(): void
{
    $spec = Catalog::components()['control'];

    $this->assertArrayHasKey('function', $spec->props);
    $this->assertSame(array_keys(Catalog::functions()), $spec->props['function']['values']);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Unit/A2ui/CatalogTest.php`
Expected: FAIL — `Class "App\Services\A2ui\Catalog" not found`

- [ ] **Step 3: Implement**

Declare exactly these components. `chart` takes `kind` (`line|bar`), `title`; `table` takes `title`, `columns`; `list` takes `title`; `metric` takes `label`, `unit`; `freshness` takes `label`; `stats` takes none; `control` takes `label` and `function`; `text` takes `value`; `unavailable` takes `reason` and is system-only (`isSystemOnly` property). Bindings: `metric`→`stat_aggregate`, `chart`→`time_series`, `table`→`top_n`, `list`→`alerts_feed` (also `activity_feed`, `top_datasets` via the `source` prop enum), `freshness`→`freshness`, `stats`→`pipeline_stats`, `activity_feed`→`activity_feed`, `alerts_feed`→`alerts_feed`.

Declare exactly one function: `acknowledge_alert`, arguments `{ target: string }`, `requiresUserActivation = true`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Unit/A2ui/CatalogTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/A2ui tests/Unit/A2ui
git commit -m "feat(a2ui): declare the component catalog"
```

### Task 5: Tree node model and validator

**Files:**
- Create: `app/Services/A2ui/Node.php`
- Create: `app/Services/A2ui/Validator.php`
- Create: `app/Services/A2ui/ValidationResult.php`
- Test: `tests/Feature/A2ui/ValidatorTest.php`

**Interfaces:**
- Produces: `Node::__construct(string $id, string $component, array $props, ?QuerySpec $binding, array $children, array $meta)`, `Node::toArray(): array`, `Node::fromArray(array $data): ?self`; `Validator::validate(array $tree): ValidationResult`; `ValidationResult::tree(): ?array`, `ValidationResult::errors(): array`, `ValidationResult::isValid(): bool`

- [ ] **Step 1: Write the failing tests**

```php
// tests/Feature/A2ui/ValidatorTest.php
public function test_unknown_component_is_dropped_and_siblings_survive(): void
{
    $tree = $this->container(children: [
        $this->node('a', 'metric', ['label' => 'Total'], ['stat_aggregate', 1, ['agg' => 'sum', 'field' => 'total']]),
        $this->node('b', 'nonsense_component', [], null),
    ]);

    $result = (new Validator)->validate($tree);

    $this->assertTrue($result->isValid());
    $this->assertSame(['a'], $this->childIds($result->tree()));
}

public function test_more_than_twelve_distinct_bindings_is_rejected_per_node(): void
{
    $children = [];

    for ($i = 0; $i < 13; $i++) {
        $children[] = $this->node("n{$i}", 'metric', ['label' => "M{$i}"], ['stat_aggregate', 1, ['agg' => 'sum', 'field' => "f{$i}"]]);
    }

    $result = (new Validator)->validate($this->container(children: $children));

    $this->assertCount(12, $this->childIds($result->tree()));
}

public function test_depth_beyond_eight_drops_the_subtree(): void
{
    $tree = $this->node('root', 'container', [], null);
    $cursor = &$tree;
    for ($i = 1; $i <= 10; $i++) {
        $child = $this->node("d{$i}", 'container', [], null);
        $cursor['children'] = [$child];
        $cursor = &$cursor['children'][0];
    }

    $this->assertLessThanOrEqual(8, $this->depthOf((new Validator)->validate($tree)->tree()));
}

public function test_props_over_four_kilobytes_drop_the_node(): void
{
    $result = (new Validator)->validate($this->container(children: [
        $this->node('big', 'text', ['value' => str_repeat('x', 5000)], null),
        $this->node('ok', 'text', ['value' => 'fine'], null),
    ]));

    $this->assertSame(['ok'], $this->childIds($result->tree()));
}

public function test_undeclared_props_are_stripped_not_forwarded(): void
{
    $result = (new Validator)->validate($this->container(children: [
        $this->node('a', 'metric', ['label' => 'Total', 'onclick' => 'alert(1)'], ['stat_aggregate', 1, ['agg' => 'sum', 'field' => 'total']]),
    ]));

    $this->assertArrayNotHasKey('onclick', $result->tree()['children'][0]['props']);
}

public function test_more_than_two_hundred_nodes_is_truncated(): void
{
    $children = [];
    for ($i = 0; $i < 220; $i++) {
        $children[] = $this->node("n{$i}", 'text', ['value' => 'x'], null);
    }

    $this->assertSame(200, $this->countNodes((new Validator)->validate($this->container(children: $children))->tree()));
}

public function test_widget_with_untranslatable_params_is_reported_not_thrown(): void
{
    $result = (new Validator)->validate(['component' => 'chart', 'props' => ['kind' => 'pie']]);

    $this->assertFalse($result->isValid());
    $this->assertNotEmpty($result->errors());
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/A2ui/ValidatorTest.php`
Expected: FAIL — `Class "App\Services\A2ui\Validator" not found`

- [ ] **Step 3: Implement**

`Validator::validate` walks the tree, applies the four budgets in walk order (depth, node count, binding count, props bytes), strips props not declared on the component, and returns a `ValidationResult` holding the surviving tree plus a list of `{path, reason}` errors. It never throws on data. Rejection is per node: a rejected node takes its subtree with it.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/A2ui/ValidatorTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/A2ui tests/Feature/A2ui
git commit -m "feat(a2ui): validate component trees against the catalog"
```

### Task 6: Widget-to-node translation

**Files:**
- Create: `app/Services/A2ui/Translation/WidgetTranslator.php`
- Test: `tests/Unit/A2ui/WidgetTranslatorTest.php`

**Interfaces:**
- Produces: `WidgetTranslator::toNode(array $widget): ?array` (a validated node array), `WidgetTranslator::toTree(array $widgets): array` (a `container` node grouping by `section`, preserving input order within each section)

- [ ] **Step 1: Write the failing tests**

```php
public function test_each_of_the_twelve_templates_translates_or_returns_null(): void
{
    $translated = 0;

    foreach (WidgetTemplates::catalog() as $template) {
        $widget = $this->widgetFor($template);
        $node = WidgetTranslator::toNode($widget);

        if ($node !== null) {
            $translated++;
            $this->assertArrayHasKey('id', $node, $template);
            $this->assertArrayHasKey('component', $node, $template);
            $this->assertSame([], (new Validator)->validate($node)->errors(), $template);
        }
    }

    $this->assertSame(12, $translated);
}

public function test_to_tree_groups_by_section_and_preserves_order(): void
{
    $tree = WidgetTranslator::toTree([
        $this->widget('stat_card', 'A', section: 'overview'),
        $this->widget('stat_card', 'B', section: 'dataset:3'),
        $this->widget('stat_card', 'C', section: 'overview'),
    ]);

    $this->assertSame('container', $tree['component']);
    $this->assertCount(2, $tree['children']);
    $this->assertSame(['A', 'C'], $this->titlesUnder($tree, 0));
    $this->assertSame(['B'], $this->titlesUnder($tree, 1));
}

public function test_node_meta_carries_id_hidden_origin_and_section(): void
{
    $node = WidgetTranslator::toNode($this->widget('stat_card', 'A', hidden: true));

    $this->assertSame('A', $node['meta']['title']);
    $this->assertTrue($node['meta']['hidden']);
    $this->assertSame('generated', $node['meta']['origin']);
    $this->assertSame('overview', $node['meta']['section']);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Unit/A2ui/WidgetTranslatorTest.php`
Expected: FAIL — class not found

- [ ] **Step 3: Implement**

A frozen `private const TABLE` mapping each of the twelve templates to `[component, binding_query_name, prop_map]`. `prop_map` maps widget params to node props, e.g. `stat_card` → `component: 'metric'`, binding `stat_aggregate`, props `['label' => title, 'unit' => params.unit ?? null]`. Node id reuses the widget id; `meta` carries `title`, `hidden`, `origin`, `section`. A template with params that the query registry cannot satisfy returns `null` and records nothing.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Unit/A2ui/WidgetTranslatorTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/A2ui tests/Unit/A2ui
git commit -m "feat(a2ui): translate legacy widgets into component trees"
```

### Task 7: Layout backfill migration

**Files:**
- Create: migration via `php artisan make:migration backfill_a2ui_trees_on_dashboards --no-interaction`
- Test: `tests/Feature/A2ui/BackfillTreesMigrationTest.php`

**Interfaces:**
- Produces: every existing `dashboards` row gains `layout.tree` (from `WidgetTranslator::toTree`) and `layout.legacy_widgets` (a verbatim copy of `layout.widgets`), and `layout.catalog_version = Catalog::VERSION`. Rows whose translation produces an empty tree keep `tree = null`.

- [ ] **Step 1: Write the failing test**

```php
public function test_migration_copies_widgets_and_derives_a_tree(): void
{
    $dashboard = Dashboard::factory()->create(['layout' => ['widgets' => [$this->statCardWidget()]]]);

    (new BackfillA2uiTrees)->up();

    $dashboard->refresh();

    $this->assertSame([$this->statCardWidget()], $dashboard->layout['legacy_widgets']);
    $this->assertNotNull($dashboard->layout['tree']);
    $this->assertSame(Catalog::VERSION, $dashboard->layout['catalog_version']);
}

public function test_untranslatable_dashboard_keeps_a_null_tree(): void
{
    $dashboard = Dashboard::factory()->create(['layout' => ['widgets' => [['template' => 'retired_template']]]]);

    (new BackfillA2uiTrees)->up();

    $this->assertNull($dashboard->refresh()->layout['tree']);
    $this->assertCount(1, $dashboard->layout['legacy_widgets']);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/A2ui/BackfillTreesMigrationTest.php`
Expected: FAIL — class not found

- [ ] **Step 3: Implement**

Iterate `Dashboard::withoutGlobalScopes()->cursor()` in chunks of 100, compute the tree, and write `layout` with `legacy_widgets`, `tree`, `catalog_version`. `down()` removes those three keys. Idempotent: running twice produces the same result.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/A2ui/BackfillTreesMigrationTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add database/migrations tests/Feature/A2ui
git commit -m "feat(a2ui): backfill component trees on existing dashboards"
```

### Task 8: Generator emits trees

**Files:**
- Modify: `app/Services/Dashboard/DashboardGenerator.php`
- Test: `tests/Feature/A2ui/GeneratorTreeTest.php`

**Interfaces:**
- Consumes: `WidgetTranslator::toTree`, `Validator`, `Catalog::VERSION`
- Produces: `DashboardGenerator::generateForOrganization(int $organizationId): void` writes `layout` containing `tree`, `catalog_version`, `widgets` (legacy, still written), and `legacy_widgets` is **not** overwritten by the generator — it is only ever written by the migration and by `updateLayout`.

- [ ] **Step 1: Write the failing test**

```php
public function test_generation_writes_both_a_tree_and_legacy_widgets(): void
{
    (new DashboardGenerator)->generateForOrganization($org->id);

    $layout = Dashboard::centralFor($org->id)->layout;

    $this->assertArrayHasKey('tree', $layout);
    $this->assertArrayHasKey('widgets', $layout);
    $this->assertSame(Catalog::VERSION, $layout['catalog_version']);
    $this->assertSame([], (new Validator)->validate($layout['tree'])->errors());
}

public function test_regeneration_preserves_user_nodes(): void
{
    // generate, then replace one node's meta.origin with 'user'
    (new DashboardGenerator)->generateForOrganization($org->id);
    $this->markOriginAsUser($org->id, 0);

    (new DashboardGenerator)->generateForOrganization($org->id);

    $this->assertSame('user', $this->nodeAtOrigin($org->id, 0)['meta']['origin']);
}

public function test_regeneration_does_not_clobber_legacy_widgets(): void
{
    $dashboard = Dashboard::centralFor($org->id);
    $dashboard->forceFill(['layout' => [...$dashboard->layout, 'legacy_widgets' => [['template' => 'stat_card']]]])->save();

    (new DashboardGenerator)->generateForOrganization($org->id);

    $this->assertSame([['template' => 'stat_card']], $dashboard->refresh()->layout['legacy_widgets']);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/A2ui/GeneratorTreeTest.php`
Expected: FAIL — `layout` has no `tree` key

- [ ] **Step 3: Implement**

Replace the three `forceFill(['layout' => ['widgets' => ...]])` writes with a single private `writeLayout(Dashboard $dashboard, array $widgets): void` that sets `widgets`, `tree` (via `WidgetTranslator::toTree`, merging nodes whose `meta.origin !== 'generated'` from the previous tree), and `catalog_version`. `preservingGeneratedIds` becomes `preservingGeneratedNodes`, keyed on `component:binding→key`.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/A2ui/GeneratorTreeTest.php tests/Feature/DashboardGeneratorTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/Dashboard/DashboardGenerator.php tests/Feature/A2ui
git commit -m "feat(a2ui): generate component trees alongside legacy widgets"
```

---

## Phase 3 — Renderer

### Task 9: vitest and the data model

**Files:**
- Modify: `package.json` (add `vitest` dev dependency, `"test": "vitest run"` script)
- Create: `vitest.config.js`
- Create: `resources/js/Components/A2ui/dataModel.js`
- Test: `resources/js/Components/A2ui/__tests__/dataModel.test.js`

**Interfaces:**
- Produces: `getPointer(model, pointer): unknown`, `setPointer(model, pointer, value): void` (mutates), `applyPatch(model, patch: Record<string, unknown>): void` — patch keys are RFC 6901 JSON Pointers rooted at the data model, whose top-level keys are node ids.

- [ ] **Step 1: Install vitest and write the failing test**

```bash
npm install --save-dev vitest
```

```js
// resources/js/Components/A2ui/__tests__/dataModel.test.js
import { describe, expect, it } from 'vitest';
import { applyPatch, getPointer, setPointer } from '../dataModel.js';

describe('dataModel', () => {
    it('reads a pointer through array indices', () => {
        const model = { n1: { alerts: [{ status: 'open' }] } };
        expect(getPointer(model, '/n1/alerts/0/status')).toBe('open');
    });

    it('returns undefined for a missing pointer instead of throwing', () => {
        expect(getPointer({}, '/nope/deeper')).toBeUndefined();
    });

    it('writes a nested value', () => {
        const model = { n1: { alerts: [{ status: 'open' }] } };
        setPointer(model, '/n1/alerts/0/status', 'acknowledged');
        expect(model.n1.alerts[0].status).toBe('acknowledged');
    });

    it('applies a patch map in one call', () => {
        const model = { n1: { alerts: [{ status: 'open' }, { status: 'open' }] } };
        applyPatch(model, {
            '/n1/alerts/0/status': 'acknowledged',
            '/n1/alerts/1/status': 'acknowledged',
        });
        expect(model.n1.alerts.map((a) => a.status)).toEqual(['acknowledged', 'acknowledged']);
    });

    it('ignores a patch pointer into a missing branch rather than throwing', () => {
        const model = {};
        expect(() => applyPatch(model, { '/missing/0/title': 'x' })).not.toThrow();
    });

    it('decodes escaped pointer tokens', () => {
        const model = { n1: { 'a/b': 1, 'c~d': 2 } };
        expect(getPointer(model, '/n1/a~1b')).toBe(1);
        expect(getPointer(model, '/n1/c~0d')).toBe(2);
    });
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `npm test`
Expected: FAIL — cannot resolve `../dataModel.js`

- [ ] **Step 3: Implement `dataModel.js`**

Pure functions, no Vue imports, no DOM. `setPointer` creates intermediate objects for missing object keys but **does not** auto-create array indices — a pointer into a non-existent array index is a no-op, which is what keeps a stale action patch harmless.

- [ ] **Step 4: Run test to verify it passes**

Run: `npm test`
Expected: PASS, 6 tests

- [ ] **Step 5: Commit**

```bash
git add package.json package-lock.json vitest.config.js resources/js/Components/A2ui
git commit -m "feat(a2ui): add vitest and the JSON Pointer data model"
```

### Task 10: Surface assembler

**Files:**
- Create: `app/Services/A2ui/Surface.php`
- Create: `app/Services/A2ui/SurfaceStore.php`
- Modify: `app/Http/Controllers/DashboardController.php` (add `surface` prop)
- Test: `tests/Feature/A2ui/SurfaceStoreTest.php`

**Interfaces:**
- Produces: `Surface::__construct(string $id, array $tree, array $data, array $bindings, int $catalogVersion)`, `Surface::toArray(): array` → `{id, tree, data, bindings, catalog_version}`; `SurfaceStore::__construct(int $organizationId)`, `SurfaceStore::assemble(Dashboard $dashboard): ?Surface`

- [ ] **Step 1: Write the failing test**

```php
public function test_assemble_returns_tree_data_and_bindings(): void
{
    // dashboard with layout.tree containing two metric nodes, snapshots pre-built
    $surface = (new SurfaceStore($org->id))->assemble($dashboard);

    $this->assertSame('dashboard:'.$dashboard->id, $surface->id);
    $this->assertArrayHasKey('n1', $surface->data);
    $this->assertSame('stat_aggregate:3:'.sha1('{"agg":"sum","field":"total"}'), $surface->bindings['n1']);
}

public function test_assemble_resolves_each_distinct_query_once(): void
{
    // three nodes, two of which share a query spec
    DB::enableQueryLog();
    (new SurfaceStore($org->id))->assemble($dashboard);
    $snapshotReads = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'dashboard_snapshots'))->count();

    $this->assertSame(1, $snapshotReads);
}

public function test_assemble_returns_null_when_tree_is_null(): void
{
    $dashboard = Dashboard::factory()->create(['layout' => ['widgets' => [], 'tree' => null]]);
    $this->assertNull((new SurfaceStore($org->id))->assemble($dashboard));
}

public function test_node_bound_to_a_deleted_dataset_degrades_to_unavailable(): void
{
    // tree references dataset 999, which does not exist
    $surface = (new SurfaceStore($org->id))->assemble($dashboard);

    $this->assertSame('unavailable', $this->nodeById($surface->tree, 'n1')['component']);
    $this->assertNotSame('unavailable', $this->nodeById($surface->tree, 'n2')['component']);
}

public function test_missing_snapshot_is_computed_during_assembly(): void
{
    DashboardSnapshot::query()->delete();

    $surface = (new SurfaceStore($org->id))->assemble($dashboard);

    $this->assertNotNull($surface->data['n1']);
    $this->assertDatabaseCount('dashboard_snapshots', 1);
}
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --compact tests/Feature/A2ui/SurfaceStoreTest.php`
Expected: FAIL — class not found

- [ ] **Step 3: Implement**

`assemble()` walks the tree collecting distinct query keys via `QuerySpec::fromArray` on each node's `binding`, loads matching snapshots in **one** `whereIn`, computes any missing ones through `QueryRegistry::run`, and builds `data` keyed by node id. A node whose `dataset_id` no longer exists is replaced in place by an `unavailable` node carrying `reason: 'dataset_missing'`; its children are dropped.

Add `'surface' => $surface?->toArray()` to `DashboardController::index`'s Inertia props.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/A2ui/SurfaceStoreTest.php tests/Feature/DashboardPageTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services/A2ui app/Http/Controllers/DashboardController.php tests/Feature/A2ui
git commit -m "feat(a2ui): assemble surfaces from trees and snapshots"
```

### Task 11: The renderer

**Files:**
- Create: `resources/js/Components/A2ui/Renderer.vue`
- Create: `resources/js/Components/A2ui/SurfaceView.vue`
- Create: `resources/js/Components/A2ui/catalog/{Container,Section,Text,Metric,Chart,Table,List,Freshness,Stats,Control,Unavailable}.vue`
- Test: `resources/js/Components/A2ui/__tests__/renderer.test.js`

**Interfaces:**
- Consumes: `surface` prop shaped `{id, tree, data, bindings, catalog_version}`; `dataModel.js`
- Produces: `Renderer.vue` with props `surface` (Object, required), `editing` (Boolean, default false); emits `node-action` (`{function, target, nodeId}`) and `node-edit` (`{op, nodeId}`)

- [ ] **Step 1: Write the failing test**

```js
// resources/js/Components/A2ui/__tests__/renderer.test.js
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import SurfaceView from '../SurfaceView.vue';

const tree = {
    id: 'root', component: 'container', props: {}, binding: null, meta: {}, children: [
        { id: 'n1', component: 'text', props: { value: 'Hello' }, binding: null, meta: {}, children: [] },
        { id: 'n2', component: 'unknown_thing', props: {}, binding: null, meta: {}, children: [] },
    ],
};

describe('SurfaceView', () => {
    it('renders known nodes and silently skips unknown ones', () => {
        const wrapper = mount(SurfaceView, { props: { tree, data: {}, bindings: {} } });
        expect(wrapper.text()).toContain('Hello');
        expect(wrapper.findAll('[data-node-id]')).toHaveLength(1);
    });

    it('renders text props as inert text, never as markup', () => {
        const injected = { ...tree, children: [{ ...tree.children[0], props: { value: '<img src=x onerror="alert(1)">' } }] };
        const wrapper = mount(SurfaceView, { props: { tree: injected, data: {}, bindings: {} } });
        expect(wrapper.find('img').exists()).toBe(false);
    });

    it('renders an unavailable node with its reason', () => {
        const unavailable = { id: 'u1', component: 'unavailable', props: { reason: 'dataset_missing' }, binding: null, meta: {}, children: [] };
        const wrapper = mount(SurfaceView, { props: { tree: { ...tree, children: [unavailable] }, data: {}, bindings: {} } });
        expect(wrapper.text()).toContain('dataset_missing');
    });
});
```

Add `@vue/test-utils` and `jsdom` as vitest dev dependencies, and set `environment: 'jsdom'` with the `@vitejs/plugin-vue` plugin in `vitest.config.js`.

- [ ] **Step 2: Run test to verify it fails**

Run: `npm test`
Expected: FAIL — cannot resolve `../SurfaceView.vue`

- [ ] **Step 3: Implement**

`SurfaceView` walks the tree, keeps a `componentMap` of the eleven catalog components, and renders nothing for a component it does not know (no error, no placeholder). `Renderer.vue` wraps `SurfaceView`, owns the reactive data model seeded from `surface.data`, and applies patches through `applyPatch`. Every catalog component styles with Ledger tokens only and reuses the existing `DashboardWidgets/*.vue` presentation for `metric`, `chart`, `table`, `list`, `freshness`, `stats` by passing the resolved payload as the `data` prop — do not rewrite the chart components in this task.

- [ ] **Step 4: Run test to verify it passes**

Run: `npm test`
Expected: PASS, 6 dataModel tests + 3 renderer tests

- [ ] **Step 5: Commit**

```bash
git add resources/js package.json package-lock.json vitest.config.js
git commit -m "feat(a2ui): add the surface renderer and catalog components"
```

### Task 12: Node-level editing

**Files:**
- Create: `app/Services/A2ui/NodeOperations.php`
- Modify: `app/Http/Controllers/DashboardCurationController.php` (`updateLayout`, `destroyWidget`, `storeWidget`)
- Modify: `resources/js/Pages/Dashboard.vue`
- Test: `tests/Feature/A2ui/NodeEditingTest.php`, `resources/js/Components/A2ui/__tests__/nodeOperations.test.js`

**Interfaces:**
- Produces: `NodeOperations::remove(array $tree, string $nodeId): array`, `NodeOperations::setHidden(array $tree, string $nodeId, bool $hidden): array`, `NodeOperations::move(array $tree, string $nodeId, int $index): array`, `NodeOperations::find(array $tree, string $nodeId): ?array`. All are pure: they return a new tree and never mutate.

- [ ] **Step 1: Write the failing tests**

```php
// tests/Feature/A2ui/NodeEditingTest.php
public function test_removing_a_node_leaves_siblings_and_updates_the_tree_only(): void
{
    $this->patch(route('dashboard.layout.nodes'), ['op' => 'remove', 'node_id' => 'n2'])
        ->assertRedirect();

    $layout = Dashboard::centralFor($this->org->id)->layout;

    $this->assertNull(NodeOperations::find($layout['tree'], 'n2'));
    $this->assertNotNull(NodeOperations::find($layout['tree'], 'n1'));
    $this->assertCount(2, $layout['widgets'], 'legacy widgets stay in sync');
}

public function test_hiding_a_node_sets_meta_hidden_and_keeps_the_node(): void
{
    $this->patch(route('dashboard.layout.nodes'), ['op' => 'hidden', 'node_id' => 'n1', 'value' => true]);

    $node = NodeOperations::find(Dashboard::centralFor($this->org->id)->layout['tree'], 'n1');

    $this->assertTrue($node['meta']['hidden']);
}

public function test_moving_a_node_reorders_within_its_container(): void
{
    $this->patch(route('dashboard.layout.nodes'), ['op' => 'move', 'node_id' => 'n3', 'index' => 0]);

    $this->assertSame('n3', Dashboard::centralFor($this->org->id)->layout['tree']['children'][0]['id']);
}

public function test_unknown_operation_is_a_validation_error(): void
{
    $this->patch(route('dashboard.layout.nodes'), ['op' => 'explode', 'node_id' => 'n1'])
        ->assertSessionHasErrors('op');
}

public function test_unknown_node_id_is_a_404(): void
{
    $this->patch(route('dashboard.layout.nodes'), ['op' => 'remove', 'node_id' => 'nope'])->assertNotFound();
}
```

```js
// resources/js/Components/A2ui/__tests__/nodeOperations.test.js
it('removes a nested node without mutating the input', () => {
    const tree = container([text('a'), container([text('b')])]);
    const out = removeNode(tree, 'b');
    expect(findNode(out, 'b')).toBeNull();
    expect(findNode(tree, 'b')).not.toBeNull();
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/A2ui/NodeEditingTest.php` and `npm test`
Expected: FAIL — route `dashboard.layout.nodes` not defined; `removeNode` not exported

- [ ] **Step 3: Implement**

Add route `Route::patch('dashboard/layout/nodes', [DashboardCurationController::class, 'updateNode'])->name('dashboard.layout.nodes');` inside the auth group. The controller validates `op` against `remove|hidden|move`, validates `node_id` exists via `NodeOperations::find` (404 if not), applies the operation, mirrors the change into `layout.widgets` where a matching widget id exists, bumps `version`, and records `AuditService::record('updated', $dashboard, ...)`.

`storeWidget` additionally translates the new widget into a node with `WidgetTranslator::toNode` and appends it to the tree. `destroyWidget` also removes the node.

In `Dashboard.vue`, wire the existing hide/remove/reorder controls to `router.patch(route('dashboard.layout.nodes'))` with the three ops. The template picker keeps calling `route('dashboard.widgets.store')` unchanged.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/A2ui/NodeEditingTest.php tests/Feature/DashboardCurationTest.php` and `npm test`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app resources/js tests/Feature/A2ui
git commit -m "feat(a2ui): edit dashboards as node operations"
```

### Task 13: Flip dashboard reads to the tree

**Files:**
- Modify: `resources/js/Pages/Dashboard.vue`
- Modify: `app/Http/Controllers/DashboardController.php`
- Test: `tests/Feature/A2ui/DashboardRenderPathTest.php`

**Interfaces:**
- Consumes: `surface` prop from Task 10, `Renderer.vue` from Task 11
- Produces: `Dashboard.vue` renders `<Renderer :surface="dashboard.surface" editing>` when `dashboard.surface` is not null, else falls back to the existing widget grid.

- [ ] **Step 1: Write the failing test**

```php
public function test_dashboard_page_passes_a_surface_when_a_tree_exists(): void
{
    // dashboard with a valid tree
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('dashboard.surface.id', 'dashboard:'.$dashboard->id)
        ->has('dashboard.surface.tree')
        ->has('dashboard.surface.data'));
}

public function test_dashboard_page_passes_null_surface_for_an_untranslatable_dashboard(): void
{
    // dashboard with tree = null
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('dashboard.surface', null));
}

public function test_legacy_props_are_still_sent_while_the_fallback_exists(): void
{
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('dashboard.widgets'));
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/A2ui/DashboardRenderPathTest.php`
Expected: FAIL — `dashboard.surface` missing

- [ ] **Step 3: Implement**

Add `surface` to the `$dashboardProps` array in `DashboardController::index`. In `Dashboard.vue`, branch on `dashboard.surface`: render `Renderer` when present, the existing widget grid otherwise. Keep the legacy grid code intact — Task 20 deletes it.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/A2ui/DashboardRenderPathTest.php tests/Feature/DashboardPageTest.php tests/Feature/DashboardEmptyStateTest.php`
Expected: PASS

- [ ] **Step 5: Build assets and smoke-test**

Run: `npm run build`
Expected: build succeeds, no Vite manifest error. Load `/dashboard` and confirm widgets render.

- [ ] **Step 6: Commit**

```bash
git add resources/js/Pages/Dashboard.vue app/Http/Controllers/DashboardController.php tests/Feature/A2ui
git commit -m "feat(a2ui): render the dashboard from its surface"
```

---

## Phase 4 — Curator speaks A2UI

### Task 14: Proposals become node operations

**Files:**
- Create: `app/Services/A2ui/ProposalParser.php`
- Modify: `app/Services/Dashboard/PromptBuilder.php`
- Modify: `app/Services/Dashboard/DashboardGenerator.php` (`proposeNewWidgets`)
- Test: `tests/Feature/A2ui/ProposalParserTest.php`, update `tests/Unit/PromptBuilderTest.php`

**Interfaces:**
- Produces: `ProposalParser::parse(string $response, int $organizationId): array` returning `array<int, array{op: string, node_id: ?string, parent_id: ?string, index: ?int, node: ?array, title: ?string, rationale: string}>`; `PromptBuilder::SYSTEM_PROMPT` describing node operations against `Catalog::forClient()`

- [ ] **Step 1: Write the failing tests**

```php
public function test_insert_proposals_carry_a_validated_node(): void
{
    $entries = ProposalParser::parse($this->json([
        'proposals' => [[
            'op' => 'insert', 'parent_id' => 'root', 'index' => 0,
            'node' => ['id' => 'n9', 'component' => 'metric', 'props' => ['label' => 'Revenue'],
                       'binding' => ['name' => 'stat_aggregate', 'dataset_id' => 3, 'params' => ['agg' => 'sum', 'field' => 'total']]],
            'rationale' => 'Revenue is your top field.',
        ]],
    ]), $this->org->id);

    $this->assertCount(1, $entries);
    $this->assertSame('insert', $entries[0]['op']);
    $this->assertSame('metric', $entries[0]['node']['component']);
}

public function test_insert_with_an_unknown_component_is_dropped(): void
{
    $entries = ProposalParser::parse($this->json(['proposals' => [[
        'op' => 'insert', 'parent_id' => 'root', 'index' => 0,
        'node' => ['id' => 'n9', 'component' => 'svg_payload', 'props' => []],
        'rationale' => 'x',
    ]]]), $this->org->id);

    $this->assertSame([], $entries);
}

public function test_retitle_and_move_require_a_node_id(): void
{
    $this->assertSame([], ProposalParser::parse($this->json(['proposals' => [
        ['op' => 'retitle', 'title' => 'New', 'rationale' => 'x'],
        ['op' => 'move', 'index' => 1, 'rationale' => 'x'],
    ]]), $this->org->id));
}

public function test_binding_to_another_organizations_dataset_is_dropped(): void
{
    $otherDataset = Dataset::factory()->create();

    $entries = ProposalParser::parse($this->json(['proposals' => [[
        'op' => 'insert', 'parent_id' => 'root', 'index' => 0,
        'node' => ['id' => 'n9', 'component' => 'metric', 'props' => ['label' => 'X'],
                   'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $otherDataset->id, 'params' => []]],
        'rationale' => 'x',
    ]]]), $this->org->id);

    $this->assertSame([], $entries);
}

public function test_more_than_five_proposals_is_truncated(): void
{
    $proposals = array_fill(0, 8, ['op' => 'retitle', 'node_id' => 'n1', 'title' => 'T', 'rationale' => 'x']);

    $this->assertCount(PromptBuilder::MAX_WIDGETS, ProposalParser::parse($this->json(['proposals' => $proposals]), $this->org->id));
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/A2ui/ProposalParserTest.php`
Expected: FAIL — class not found

- [ ] **Step 3: Implement**

`ProposalParser` decodes the first `{...}` JSON object in the response (same `decodeJson` approach as `CuratorResponseParser`), validates each entry against `Catalog` and `Validator`, checks dataset ownership through organization-scoped `Dataset`, and drops invalid entries silently. Rewrite `PromptBuilder::SYSTEM_PROMPT` to describe the four ops, and inject `Catalog::forClient()` instead of `WidgetTemplates::catalog()`. Keep `MAX_WIDGETS = 5` and `INCLUDE_RECENT_PROPOSALS = 5`.

`DashboardGenerator::proposeNewWidgets` emits `insert` proposals with nodes from `WidgetTranslator::toNode`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/A2ui/ProposalParserTest.php tests/Unit/PromptBuilderTest.php tests/Feature/DashboardCurationTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app/Services tests tests/Feature/A2ui
git commit -m "feat(a2ui): curator proposes node operations"
```

### Task 15: Accept proposals as node operations

**Files:**
- Modify: `app/Jobs/AiDashboardCurator.php`
- Modify: `app/Http/Controllers/DashboardCurationController.php` (`acceptProposal`)
- Test: `tests/Feature/A2ui/ProposalApplyTest.php`

**Interfaces:**
- Consumes: `ProposalParser::parse`, `NodeOperations`
- Produces: `acceptProposal` applies `insert|remove|retitle|move` against `layout.tree`, mirrors into `layout.widgets`, and dismisses (not errors) a proposal whose target node is gone. `AiDashboardCurator::proposalKey()` keys on `component:binding_key:sha1(props)`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_accepting_an_insert_adds_the_node(): void
{
    $proposal = DashboardProposal::factory()->create([
        'dashboard_id' => $dashboard->id,
        'kind' => 'insert',
        'payload' => ['op' => 'insert', 'parent_id' => 'root', 'index' => 0, 'node' => $this->metricNode('n9')],
    ]);

    $this->post(route('dashboard.proposals.accept', $proposal))->assertRedirect();

    $this->assertNotNull(NodeOperations::find($dashboard->refresh()->layout['tree'], 'n9'));
    $this->assertSame('accepted', $proposal->refresh()->status);
}

public function test_accepting_a_proposal_whose_target_was_deleted_dismisses_it(): void
{
    $this->patch(route('dashboard.layout.nodes'), ['op' => 'remove', 'node_id' => 'n1']);

    $proposal = DashboardProposal::factory()->create([
        'dashboard_id' => $dashboard->id, 'kind' => 'retitle',
        'payload' => ['op' => 'retitle', 'node_id' => 'n1', 'title' => 'New'],
    ]);

    $this->post(route('dashboard.proposals.accept', $proposal))->assertRedirect();

    $this->assertSame('dismissed', $proposal->refresh()->status);
}

public function test_accepting_is_organization_scoped(): void
{
    $foreign = DashboardProposal::factory()->create(['organization_id' => Organization::factory()->create()->id]);

    $this->post(route('dashboard.proposals.accept', $foreign))->assertNotFound();
}

public function test_curator_does_not_duplicate_a_pending_proposal(): void
{
    // run the job twice with the same model output
    $this->assertSame(1, DashboardProposal::where('dashboard_id', $dashboard->id)->count());
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/A2ui/ProposalApplyTest.php`
Expected: FAIL — `kind` is `insert` but `acceptProposal` matches on `widget|retitle|reorder`

- [ ] **Step 3: Implement**

`acceptProposal` switches on `$proposal->payload['op']`. `insert` appends the node at `parent_id`/`index` and mirrors a widget into `layout.widgets` via the reverse of `WidgetTranslator` (a `nodeToWidget` helper for the subset of components that have a widget equivalent; other components add no widget). `remove`/`retitle`/`move` delegate to `NodeOperations`. If the target node is missing, set `status = 'dismissed'` and keep today's user-facing message.

`AiDashboardCurator` uses `ProposalParser::parse` in place of `CuratorResponseParser::parse` and stores `payload` as the op array; `proposalKey()` becomes `($payload['node']['component'] ?? $payload['op']).':'.($payload['node']['binding']['name'] ?? '').':'.sha1(json encode props)`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/A2ui/ProposalApplyTest.php tests/Feature/DashboardCurationTest.php tests/Feature/DashboardProposalKindsTest.php`
Expected: PASS

- [ ] **Step 5: Remove the superseded parser**

Delete `app/Services/Dashboard/CuratorResponseParser.php` and `tests/Unit/CuratorResponseParserTest.php`. Then run `php artisan test --compact` and confirm nothing references either.

- [ ] **Step 6: Commit**

```bash
git add app tests
git commit -m "feat(a2ui): apply proposals as node operations"
```

### Task 16: Proposal previews render as surfaces

**Files:**
- Modify: `resources/js/Pages/Dashboard.vue`
- Test: `resources/js/Components/A2ui/__tests__/preview.test.js`

**Interfaces:**
- Consumes: `Renderer.vue`, `surface` prop
- Produces: a proposal whose `payload.op === 'insert'` renders its `node` through `SurfaceView` inside the proposals panel, styled with a hairline border and no shadow.

- [ ] **Step 1: Write the failing test**

```js
it('renders an insert proposal node through the surface renderer', () => {
    const wrapper = mount(ProposalPreview, {
        props: {
            proposal: { kind: 'insert', payload: { op: 'insert', node: { id: 'n9', component: 'text', props: { value: 'Preview' }, children: [], meta: {} } } },
            data: {}, bindings: {},
        },
    });
    expect(wrapper.text()).toContain('Preview');
});

it('renders no preview for a node-op proposal that has no node', () => {
    const wrapper = mount(ProposalPreview, { props: { proposal: { kind: 'retitle', payload: { op: 'retitle', node_id: 'n1', title: 'X' } }, data: {}, bindings: {} } });
    expect(wrapper.find('[data-node-id]').exists()).toBe(false);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `npm test`
Expected: FAIL — cannot resolve `ProposalPreview`

- [ ] **Step 3: Implement**

Create `resources/js/Components/A2ui/ProposalPreview.vue` wrapping `SurfaceView` with a single-node tree. Use it in `Dashboard.vue`'s proposals list in place of the current template-name text.

- [ ] **Step 4: Run test to verify it passes**

Run: `npm test`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add resources/js
git commit -m "feat(a2ui): preview proposed nodes with the surface renderer"
```

---

## Phase 5 — Action channel

### Task 17: Action registry and `acknowledge_alert`

**Files:**
- Create: `app/Services/A2ui/Agent/Action.php`
- Create: `app/Services/A2ui/Agent/ActionRegistry.php`
- Create: `app/Services/A2ui/Agent/Actions/AcknowledgeAlert.php`
- Create: `app/Http/Controllers/A2uiActionController.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/A2ui/ActionTest.php`

**Interfaces:**
- Produces: `Action::name(): string`, `Action::handle(array $arguments, User $user): array` returning `{ok: bool, patch: array<string, mixed>, invalidated_queries: array<int, string>}`; `ActionRegistry::resolve(string $function): ?Action` (allowlist from `Catalog::functions()`); POST `dashboard/actions/{function}` named `dashboard.actions.invoke`

- [ ] **Step 1: Write the failing tests**

```php
public function test_acknowledging_an_alert_returns_a_patch_and_audits(): void
{
    $alert = Alert::factory()->create(['organization_id' => $this->org->id, 'status' => 'open']);

    $response = $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), ['target' => (string) $alert->id]);

    $response->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonStructure(['patch', 'invalidated_queries']);

    $this->assertSame('acknowledged', $alert->refresh()->status);
    $this->assertDatabaseHas('audit_logs', ['organization_id' => $this->org->id, 'action' => 'updated']);
}

public function test_cross_organization_alert_is_forbidden_and_unchanged(): void
{
    $foreign = Alert::factory()->create(['organization_id' => Organization::factory()->create()->id, 'status' => 'open']);

    $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), ['target' => (string) $foreign->id])
        ->assertForbidden();

    $this->assertSame('open', $foreign->refresh()->status);
    $this->assertDatabaseMissing('audit_logs', ['description' => 'like, %'.$foreign->id.'%']);
}

public function test_unknown_function_is_rejected_before_a_handler_exists(): void
{
    $this->postJson(route('dashboard.actions.invoke', 'delete_everything'), ['target' => '1'])->assertNotFound();
}

public function test_missing_target_is_a_validation_error(): void
{
    $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), [])
        ->assertStatus(422);
}

public function test_action_requires_authentication(): void
{
    auth()->logout();

    $this->postJson(route('dashboard.actions.invoke', 'acknowledge_alert'), ['target' => '1'])->assertUnauthorized();
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/A2ui/ActionTest.php`
Expected: FAIL — route `dashboard.actions.invoke` not defined

- [ ] **Step 3: Implement**

`ActionRegistry` builds handlers only for names present in `Catalog::functions()`; anything else returns `null` and the controller aborts 404 **before** instantiating a handler. `AcknowledgeAlert::handle` validates `target` is numeric, resolves the alert through the organization-scoped `Alert` query (global scope applies), `abort_unless($alert->organization_id === $user->organization_id, 403)`, writes `status`/`acknowledged_at`, calls `AuditService::record('updated', $alert, "Acknowledged alert {$alert->title}.")`, recomputes the affected `alerts_feed` snapshots and returns a patch keyed by node id plus the invalidated query keys.

Route goes inside the existing authenticated group, beside the dashboard routes.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/A2ui/ActionTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app routes tests/Feature/A2ui
git commit -m "feat(a2ui): add the agent action channel with acknowledge_alert"
```

### Task 18: Renderer fires actions

**Files:**
- Modify: `resources/js/Components/A2ui/Renderer.vue`
- Modify: `resources/js/Components/A2ui/catalog/Control.vue`
- Create: `resources/js/Components/A2ui/__tests__/actions.test.js`
- Test: `resources/js/Components/A2ui/__tests__/actions.test.js`

**Interfaces:**
- Consumes: `applyPatch` from Task 9, route `dashboard.actions.invoke`
- Produces: `Renderer` posts `{target}` to the action route, applies the returned `patch` in place, and shows a Sonner toast on failure. A destructive or outward-facing function (per `FunctionSpec::$requiresUserActivation`) fires only on click, never on mount.

- [ ] **Step 1: Write the failing test**

```js
it('applies the returned patch to the data model', async () => {
    global.fetch = vi.fn().mockResolvedValue({
        ok: true,
        json: async () => ({ ok: true, patch: { '/n1/alerts/0/status': 'acknowledged' }, invalidated_queries: [] }),
    });

    const wrapper = mount(Renderer, {
        props: {
            surface: {
                id: 's1',
                tree: container([control('n1', 'acknowledge_alert', 'Ack')]),
                data: { n1: { alerts: [{ status: 'open' }] } },
                bindings: { n1: 'alerts_feed:0:abc' },
                catalog_version: 1,
            },
        },
    });

    await wrapper.find('[data-control]').trigger('click');
    await flushPromises();

    expect(wrapper.vm.model.n1.alerts[0].status).toBe('acknowledged');
});

it('does not fire an action on mount', async () => {
    global.fetch = vi.fn();
    mount(Renderer, { props: { surface: { id: 's1', tree: container([control('n1', 'acknowledge_alert', 'Ack')]), data: {}, bindings: {}, catalog_version: 1 } } });
    await flushPromises();
    expect(global.fetch).not.toHaveBeenCalled();
});

it('surfaces a failed action without corrupting the model', async () => {
    global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 403, json: async () => ({ message: 'Forbidden' }) });
    // ... click ...
    expect(wrapper.vm.model.n1.alerts[0].status).toBe('open');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `npm test`
Expected: FAIL — `Control.vue` renders a button with no click handler

- [ ] **Step 3: Implement**

`Control.vue` emits `invoke` with `{function, target}` on click only. `Renderer` handles it: `fetch` with `X-XSRF-TOKEN` from the existing cookie, on `ok` apply the patch via `applyPatch`, on `!ok` toast the message and leave the model untouched.

- [ ] **Step 4: Run test to verify it passes**

Run: `npm test`
Expected: PASS

- [ ] **Step 5: Wire the alerts component**

Make `catalog/AlertsFeed.vue` render a `Control` per alert with `function="acknowledge_alert"` and `target` set to the alert id. Run `npm run build` and confirm the button acknowledges an alert in the browser.

- [ ] **Step 6: Commit**

```bash
git add resources/js
git commit -m "feat(a2ui): fire catalog actions from the renderer"
```

---

## Phase 6 — Copilot surface

### Task 19: `render_surface` tool

**Files:**
- Create: `app/Services/Ai/Tools/RenderSurfaceTool.php`
- Modify: `app/Services/Ai/ToolRegistry.php`
- Modify: `app/Services/Ai/AiService.php` (emit path)
- Modify: `app/Http/Controllers/AiController.php`
- Test: `tests/Feature/A2ui/RenderSurfaceToolTest.php`

**Interfaces:**
- Produces: tool name `render_surface`, parameters `{component: string, props: object, binding: object}`; `AiService::run(array $messages, bool $stream, ?callable $emit = null, ?callable $emitSurface = null): string`; `AiController::chat` emits `event: surface` with `{surface: {id, tree, data, bindings, catalog_version}}`

- [ ] **Step 1: Write the failing tests**

```php
public function test_render_surface_returns_a_validated_fragment(): void
{
    $result = (new RenderSurfaceTool($this->org->id))->execute([
        'component' => 'metric', 'props' => ['label' => 'Revenue'],
        'binding' => ['name' => 'stat_aggregate', 'dataset_id' => $this->dataset->id, 'params' => ['agg' => 'sum', 'field' => 'total']],
    ]);

    $this->assertSame('metric', $result['surface']['tree']['component']);
    $this->assertArrayHasKey('bindings', $result['surface']);
}

public function test_render_surface_rejects_a_component_outside_the_catalog(): void
{
    $result = (new RenderSurfaceTool($this->org->id))->execute(['component' => 'iframe', 'props' => [], 'binding' => null]);

    $this->assertArrayHasKey('error', $result);
    $this->assertArrayNotHasKey('surface', $result);
}

public function test_tool_registry_exposes_render_surface(): void
{
    $names = array_map(fn ($d) => $d['function']['name'], (new ToolRegistry)->definitions());

    $this->assertContains('render_surface', $names);
}

public function test_chat_stream_emits_a_surface_event(): void
{
    Http::fake(['*' => Http::sequence()
        ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
            'id' => 'c1', 'type' => 'function',
            'function' => ['name' => 'render_surface', 'arguments' => json_encode(['component' => 'metric', 'props' => ['label' => 'R'], 'binding' => ['name' => 'stat_aggregate', 'dataset_id' => 1, 'params' => []]])],
        ]]]]]])
        ->push(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Here it is.']]]]),
    ]);

    $response = $this->post(route('ai.chat'), ['messages' => [['role' => 'user', 'content' => 'show revenue']]]);

    $this->assertStringContainsString('event: surface', $response->streamedContent());
    $this->assertStringContainsString('event: token', $response->streamedContent());
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/A2ui/RenderSurfaceToolTest.php`
Expected: FAIL — class not found

- [ ] **Step 3: Implement**

`RenderSurfaceTool` builds a node from its arguments, runs it through `Validator`, resolves the binding's data via `QueryRegistry`, and returns `['surface' => Surface::toArray()]` or `['error' => ...]`. It never returns an unvalidated tree.

`AiService::run` gains the fourth parameter; when a tool result contains a `surface` key it calls `$emitSurface($surface)` after the tool message is appended, so the surface is emitted once per call.

`AiController::chat` passes an `$emitSurface` closure that echoes `event: surface` with the JSON payload, alongside the existing token closure.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/A2ui/RenderSurfaceToolTest.php tests/Feature/AiChatTest.php tests/Feature/AiServiceTest.php tests/Feature/AiToolRegistryTest.php`
Expected: PASS

- [ ] **Step 5: Commit**

```bash
git add app tests/Feature/A2ui
git commit -m "feat(a2ui): let the copilot render surfaces"
```

### Task 20: Chat renders surfaces

**Files:**
- Modify: `resources/js/Pages/Ai/Index.vue`
- Test: `resources/js/Components/A2ui/__tests__/chatSurface.test.js`

**Interfaces:**
- Consumes: `Renderer.vue`, the `event: surface` frame
- Produces: an assistant message carrying `surface` renders `<Renderer :surface="..." />` beneath its text; the SSE parser gains one `else if (event === 'surface')` branch feeding a `surfaces` ref.

- [ ] **Step 1: Write the failing test**

```js
it('parses a surface frame and stores it', () => {
    const { parseFrames } = require('../chatStream.js');
    const frames = parseFrames('event: surface\ndata: {"surface":{"id":"chat:1","tree":{},"data":{},"bindings":{},"catalog_version":1}}\n\n');
    expect(frames[0].event).toBe('surface');
    expect(frames[0].payload.surface.id).toBe('chat:1');
});

it('leaves token and error frames unchanged', () => {
    const frames = parseFrames('event: token\ndata: {"delta":"hi"}\n\n');
    expect(frames[0]).toEqual({ event: 'token', payload: { delta: 'hi' } });
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `npm test`
Expected: FAIL — cannot resolve `../chatStream.js`

- [ ] **Step 3: Implement**

Extract the frame parser out of `Ai/Index.vue` into `resources/js/Pages/Ai/chatStream.js` (pure, testable), keeping the existing token/error behaviour identical. Add the `surface` branch and mount `Renderer` for the latest surface in the assistant turn. Tear the surface down when a new user message is sent.

- [ ] **Step 4: Run test to verify it passes**

Run: `npm test`
Expected: PASS

- [ ] **Step 5: Build and smoke-test**

Run: `npm run build`, then ask the copilot "show revenue as a metric" and confirm a rendered card appears in the chat.

- [ ] **Step 6: Commit**

```bash
git add resources/js
git commit -m "feat(a2ui): render copilot surfaces in chat"
```

---

## Phase 7 — Retire the old path

### Task 21: Remove the legacy vocabulary

**Files:**
- Delete: `resources/js/Components/DashboardWidgets/WidgetRenderer.vue`, `app/Services/Dashboard/WidgetTemplates.php`, `tests/Unit/WidgetTemplatesTest.php`
- Modify: `resources/js/Pages/Dashboard.vue` (remove the legacy grid branch)
- Modify: `app/Http/Controllers/DashboardController.php` (remove dead props)
- Modify: `app/Http/Controllers/DashboardCurationController.php` (remove the template picker path — delete `storeWidget` and route `dashboard.widgets.store`)
- Create: `tests/Feature/A2ui/NoLegacyLayoutsTest.php`

**Interfaces:**
- Produces: no dashboard row carries a non-null `legacy_widgets`; `WidgetTemplates` no longer exists; the template picker is gone, replaced by "ask the copilot".

- [ ] **Step 1: Write the guard test**

```php
public function test_no_dashboard_retains_legacy_widgets(): void
{
    $legacy = Dashboard::withoutGlobalScopes()
        ->get()
        ->filter(fn (Dashboard $dashboard): bool => ($dashboard->layout['legacy_widgets'] ?? null) !== null);

    $this->assertCount(0, $legacy, 'Dashboards still hold legacy_widgets: '.$legacy->pluck('id')->implode(', '));
}
```

- [ ] **Step 2: Run it to see the current state**

Run: `php artisan test --compact tests/Feature/A2ui/NoLegacyLayoutsTest.php`
Expected: PASS on a dataset built by the suite; the test is the CI guard, not a one-off check.

- [ ] **Step 3: Delete the legacy path**

Remove the files and branches listed above. Remove `legacy_widgets` writes from `updateLayout`. Remove the now-dead `stats` / `runVolume` / `recentRuns` / `alerts` / `topDatasets` props from `DashboardController` (the reviewer confirmed `Dashboard.vue` no longer reads them).

- [ ] **Step 4: Run the full suite**

Run: `php artisan test --compact` and `npm test`
Expected: PASS, no reference to `WidgetTemplates` anywhere. Verify with `grep -rn "WidgetTemplates\|legacy_widgets" app resources tests`.

- [ ] **Step 5: Format and build**

Run: `vendor/bin/pint --dirty --format agent` and `npm run build`
Expected: clean.

- [ ] **Step 6: Commit**

```bash
git add -A
git commit -m "refactor(a2ui): retire the twelve-template dashboard vocabulary"
```

---

## Self-review notes

- **Spec coverage:** §8.1→Tasks 1–3; §8.2→Task 4; §8.3→Tasks 5, 7, 10; §8.4→Task 11; §8.5→Tasks 17–18; §8.6→Tasks 14–16; §8.7→Tasks 19–20; §8.8→Tasks 12, 21; §8.9→Task 8; §8.10→Tasks 14–15; §8.11→Task 10; §8.12→Tasks 5, 10; §8.13→Task 5; §8.14→Tasks 17–18; §8.15→Tasks 19–20. §6 vitest constraint→Task 9.
- **Type consistency:** `QuerySpec`/`QueryResult`/`QueryRegistry` names are stable across Tasks 1–3 and 10; `NodeOperations::find` is used by both Task 12 and Task 15; `Surface::toArray`'s `{id, tree, data, bindings, catalog_version}` shape is identical in Tasks 10, 11, 19, 20.
- **One deliberate deviation from the spec's illustration:** the §8.14 patch example shows `/pipeline/alerts/0/status`; this plan roots patch pointers at the data model, whose top level is node id, so the real pointer is `/<nodeId>/alerts/0/status`. The behaviour is the same; the plan is the authority on the shape.
