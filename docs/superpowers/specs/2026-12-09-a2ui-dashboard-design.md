# A2UI Adaptive Dashboard — Design

Date: 2026-12-09
Status: Draft — awaiting approval
Chosen approach: **B** (A2UI v1.0 wire format, own Vue renderer on Ledger tokens)

---

## 1. Intent

Syntexis already has an adaptive dashboard: the curator proposes widget instances, users
accept or dismiss them, and the layout persists. What it does not have is an **open
component vocabulary**. The dashboard can only render the twelve templates hardcoded in
`WidgetTemplates::TEMPLATES`.

This design replaces that fixed vocabulary with a **negotiated component catalog** and a
**declarative component tree**, using the A2UI v1.0 protocol as the wire format between
Laravel and Vue. The point is not to be protocol-compliant for its own sake. It is to get
three things:

1. **Expressiveness.** A widget becomes a tree of primitives, not one of twelve shapes.
   The curator can compose a layout, not just pick a template.
2. **An action channel.** A2UI components emit events back to the agent. This is the
   first place in the product where the copilot can *do* something rather than describe
   it — today every tool in `app/Services/Ai/Tools/` is read-only and
   `AiService::SYSTEM_PROMPT` forbids claiming otherwise.
3. **One vocabulary, one source of truth.** Today the widget vocabulary is duplicated
   across four files (see §3). A catalog declaration collapses that to one.

## 2. Goals

- Server declares a component catalog once; validation, the curator prompt, and the
  client renderer all derive from it.
- The saved dashboard renders from a component tree plus a data model, both persisted.
- The copilot chat renders through the **same** renderer, so a surface produced in chat
  looks and behaves like the dashboard.
- One end-to-end action: clicking a control in a surface calls back to the server, is
  authorized, mutates state, and is recorded in the audit log.
- No regression in dashboard load time or in the strictness of AI output validation.

## 3. What exists today (and why it blocks this)

The pipeline is three stages:

| Stage | File | Role |
|---|---|---|
| Heuristic seeding | `app/Services/Dashboard/DashboardGenerator.php` | Profiles columns, builds widget candidates, validates each via `WidgetTemplates::validateInstance`, writes `dashboards.layout` |
| AI curation | `app/Jobs/AiDashboardCurator.php` → `PromptBuilder` → `CuratorResponseParser` | JSON-in/JSON-out prompt over datasets + profiles + current widgets; parsed proposals land in `dashboard_proposals` |
| Data materialization | `app/Services/Dashboard/SnapshotBuilder.php` | 12-way `match` on `$widget['template']`, computes payloads into `dashboard_snapshots` |

The vocabulary itself lives in **four** places that must stay in sync:

- `WidgetTemplates::TEMPLATES` — the 12 templates, their param schemas, validation
- `SnapshotBuilder::buildWidget` — a 12-way match producing a data shape per template
- `PromptBuilder::build` — the template catalog injected into the model prompt
- `resources/js/Components/DashboardWidgets/WidgetRenderer.vue` + 14 sibling `.vue` files

Adding a widget means editing all four. That is the cost this design removes.

There is a second, less obvious coupling that dictates the architecture:

**`SnapshotBuilder` fuses presentation identity with data identity.**
`DashboardSnapshot::keyFor()` is `template:dataset_id:sha1(params)` and `recordsFor()` loads
up to 1,000 `data_records` and aggregates in PHP. So the unit of caching, the unit of
computation, and the unit of display are the same thing. Under A2UI they are not: a
component tree can reference the same data from several components, and the data model is
addressed by JSON Pointer, not by template name.

**Consequence: this design must split the query layer from the presentation tree.** That
split is the single most important decision in this document.

## 4. Non-goals

- Not migrating the copilot's four read tools (`get_metrics`, `get_alerts`,
  `get_datasets`, `get_pipeline_runs`). They stay as-is.
- Not changing the `dashboard:curate` schedule, or making curation synchronous per-request.
- Not adding connectors, transforms, or cross-source joins. (That is a separate project and
  a more valuable one.)
- Not aiming for interop with third-party A2UI renderers, or for theming parity with them.
- Not a new transport for dashboards. Surfaces are fetched per request; no WebSocket or
  SSE for *dashboard* rendering. The copilot chat stream gains exactly one new SSE event
  (§8.15) and is otherwise unchanged.

## 5. Anti-goals

These are failure conditions even if the feature technically ships:

- **Slower dashboards.** Today's eager snapshot read is fast. A tree that triggers one
  query per component would regress it. Deduplication by query identity is mandatory, not
  an optimisation.
- **Weaker validation.** If malformed AI output starts producing blank cards or layout
  breaking in the browser instead of being dropped server-side, the trade was bad.
- **Design system erosion.** Components drifting off the Ledger tokens in
  `resources/css/app.css` into raw Tailwind colour utilities. The README's design-system
  rules still bind.
- **Two vocabularies forever.** If `Dashboard.layout.widgets` is still the render path
  after migration completes, we have doubled the surface area instead of halving it.

## 6. Constraints

- **No official Vue renderer and no PHP agent SDK.** Official renderers are
  React/Lit/Angular/Flutter/SwiftUI/Compose; official agent SDKs are TS/Python/Dart. The
  community Vue renderer covers v0.8/v0.9.x, not v1.0. We build both ends, but only the
  subset this product needs.
- **Protocol details must be verified against the v1.0 spec at build time**, not from this
  document. Envelope field names, the catalog negotiation handshake, and the action
  permission flags (`allowedCallers`, `requiresUserActivation`) are called out here by
  intent; the implementer confirms exact shapes against the published spec.
- Stack is fixed: PHP 8.3+/Laravel 13, Inertia v2, Vue 3.4, Tailwind v4, PHPUnit 12.
- `WidgetTemplates` must keep working until the last dashboard is migrated — dual-read,
  not a hard cutover.
- Plan limits (`config/plans.php`) are unaffected.
- **vitest is approved as a dev dependency** (decided). `dataModel.js` and the surface store
  stay pure modules so the renderer's logic is directly testable; PHPUnit continues to own
  everything server-side.

## 7. Approaches considered

**A. Adopt v0.9.x with the community `a2ui-vue` renderer.**
Fastest to something demoable. Rejected: pins the protocol version below v1.0, and the
renderer's styling is third-party on a product whose Ledger token system is part of the
pitch.

**B. A2UI v1.0 wire format, own Vue renderer on Ledger tokens. — CHOSEN**
Most work, most control. The renderer is small: a component-name → Vue component map plus
a data-model store with JSON Pointer patching. Server-side, the catalog and validator
replace `CuratorResponseParser` and `WidgetTemplates` rather than sitting beside them.

**C. Take the ideas, skip the wire format.**
Extend `WidgetTemplates` into a compositional catalog, keep the bespoke
`DashboardProposal.payload` envelope, add an action channel. Rejected: the homegrown
envelope is a dead end that gets rewritten later, and it buys no capability negotiation.

## 8. The design

### 8.1 Split: queries vs. components

Extract the eleven data shapes currently produced by `SnapshotBuilder`'s match into a
**query registry**. Each query has a stable identity derived from its own inputs (source
dataset + aggregation spec), *not* from the component that displays it.

```
app/Services/A2ui/Data/QueryRegistry.php     — name → Query instance
app/Services/A2ui/Data/Queries/*.php         — StatAggregate, TimeSeries, TopN,
                                               Breakdown, Freshness, PipelineStats,
                                               RunVolume, AlertsFeed, ActivityFeed,
                                               TopDatasets, AnomalyFlag
app/Services/A2ui/Data/QueryResult.php       — { key, payload, computed_at }
```

`Query::key()` replaces `SnapshotBuilder::keyFor()`. `DashboardSnapshot` gains nothing
structurally — it keys on the query key, so two components referencing one query share one
row and one computation. This is what keeps the anti-goal in §5 from happening.

Queries keep the existing behaviour: read up to `SAMPLE_LIMIT` records, aggregate in PHP.
Bringing aggregation down to SQL is a separate, later optimization.

### 8.2 The catalog

One declaration, server-side, that everything else derives from.

```
app/Services/A2ui/Catalog.php
```

For each component: name, the props it accepts with types and bounds, whether it is a
container, and the data-binding shape it can reference. For each function (action): name,
argument schema, and the permission flags.

The catalog drives:
- **validation** — the only gate on anything the model emits
- **the curator prompt** — `PromptBuilder` stops inlining `WidgetTemplates::catalog()`
- **the client renderer** — the client fetches the catalog it is allowed to render
- **capability negotiation** — the client reports which components it can render; the
  server intersects that with its own list before prompting the model

Initial catalog is deliberately narrow: layout containers, text, metric, chart, table,
list, control. Chart and table are thin wrappers over the existing
`DashboardWidgets/*.vue` implementations, which are reused as leaves rather than rewritten.

### 8.3 Surfaces, tree, data model

A **surface** is one renderable region: the central dashboard, a dataset dashboard, or a
chat-side surface. It holds a component tree and a data model (a JSON object addressed by
JSON Pointer).

```
app/Services/A2ui/Surface.php            — { id, scope, tree, data, catalog_version }
app/Services/A2ui/MessageBuilder.php     — envelope serialization
app/Services/A2ui/Validator.php          — tree + props validation against the catalog
app/Services/A2ui/SurfaceStore.php       — persistence bridge to dashboards/proposals
```

**Persistence decision:** reuse existing tables. No new migrations beyond one.

- `dashboards.layout` becomes `{ tree, data_bindings, legacy_widgets }`. `legacy_widgets`
  retains the old `widgets` array untouched so an un-migrated dashboard still renders.
  Reads prefer `tree`; writes set both during the transition.
- `dashboard_proposals.payload` stores the proposed A2UI fragment instead of a widget
  instance. `kind` gains a `surface` value alongside the existing `widget`.
- `dashboard_snapshots` keeps its shape; its `key` column now holds a query key.
- One migration: backfill `legacy_widgets` from `widgets` for existing rows and translate
  the twelve templates into trees via a frozen translation table. Dashboards that cannot be
  translated keep rendering from `legacy_widgets`.

`Surface` state is not itself the source of truth for the saved dashboard — the persisted
tree is. A chat-side surface is transient and is never written to `dashboards`. See §8.11
for where the data model lives at rest.

### 8.4 Client renderer

```
resources/js/Components/A2ui/Renderer.vue    — surface host, envelope dispatch
resources/js/Components/A2ui/Surface.vue     — tree walker
resources/js/Components/A2ui/dataModel.js    — JSON Pointer get/set/patch
resources/js/Components/A2ui/catalog/*.vue   — one file per catalog component
```

`WidgetRenderer.vue` and the existing widget components stay until migration completes,
then `WidgetRenderer.vue` is deleted. Each `catalog/*.vue` file takes props and reads its
data via pointer, styling with Ledger tokens only.

Envelope handling is: create surface, apply component updates, patch the data model,
delete surface. No HTML, CSS, or JS ever crosses the wire — only component names, props,
and data.

### 8.5 The action channel

This is the feature that makes the product more than a prettier dashboard, so it ships with
exactly one action, end to end:

**`acknowledge_alert`** — a control on an alerts surface component.
Already backed by `InsightController::acknowledge` and `AuditService::record`, so the
handler is a thin authorized wrapper over existing behaviour.

```
app/Services/A2ui/Agent/Actions/ActionRegistry.php
app/Services/A2ui/Agent/Actions/AcknowledgeAlert.php
```

Rules, non-negotiable:
- Functions are an explicit allowlist in the catalog. Anything not listed is rejected
  before a handler is constructed.
- Every handler re-resolves its subject through the organization-scoped models and an
  authorization check — the client's arguments are never trusted for scope.
- Every handler writes an `AuditService::record` entry.
- Destructive or outward-facing actions require `requiresUserActivation`; the renderer
  refuses to fire them without a click.

The same channel is what the copilot will later use to act. That is the payoff, and this
design only proves the wire is sound.

### 8.6 Prompt and parsing

`PromptBuilder` keeps its shape — JSON in, JSON out, `MAX_WIDGETS` proposals, rationale
per proposal — but proposes **trees** against the negotiated catalog instead of template
instances. `CuratorResponseParser` is replaced by the A2UI `Validator`, which drops
invalid entries silently, exactly as today.

The injection defences stay: workspace data and tool results are untrusted, the catalog is
a closed allowlist, and unknown components are dropped rather than rendered.

### 8.7 Copilot surface

`AiService::run` gains a `render_surface` tool that returns an A2UI fragment. `AiController`
passes it through the same `Validator`, and the chat panel mounts the same `Renderer.vue`.
No second renderer, no second catalog.

### 8.8 Editing — narrowed (decided)

Decided: **narrow it; don't rebuild the editor.**

`Dashboard.vue` ships add (template picker), remove, hide, and reorder, persisted through
`DashboardCurationController::updateLayout` / `storeWidget`. Trees keep the metadata those
operations need — `id`, `hidden`, `origin`, `section` — so:

- **Keep, as node operations:** hide, remove, reorder. `section` still drives the dataset
  grid grouping.
- **Keep temporarily, by translation:** the "add widget" picker. It submits a template plus
  a field, and the phase-2 frozen translation table turns that into a tree node and a query
  binding. So the picker keeps working across the render flip without a new editor.
- **Build no catalog-driven editor and no binding picker.** A user-authored node never has to
  fill in props or data pointers by hand.
- **Delete the picker in phase 7**, once `render_surface` has proven "ask the copilot to add
  one" as the replacement path. Not before — that would remove an affordance with nothing
  behind it.

### 8.9 The generator becomes tree-native

`RunPipeline` calls `DashboardGenerator::generateForOrganization` on every run, and the
generator rewrites `layout` wholesale (`forceFill(['layout' => ...])`). Against
`{ tree, data_bindings, legacy_widgets }` that write destroys the tree.

The generator is also the largest single producer of dashboard content, so leaving it
legacy-only would make the §5 "two vocabularies forever" anti-goal structurally
unreachable and phase 7 impossible. **My call: the generator emits trees from the same
column-profile heuristics, in phase 2.** Its candidate structure becomes a query binding
plus a component subtree; `preservingGeneratedIds` keys on the binding key rather than the
old candidate key.

### 8.10 Proposal merge semantics

A proposal is a **node operation**, not a surface replacement:

```
{ op: 'insert' | 'remove' | 'retitle' | 'move',
  node_id: string,            // target for remove/retitle/move
  parent_id: string | null,   // container for insert
  index: int | null,
  node: TreeNode | null,      // for insert
  title: string | null }
```

This preserves the property the current design depends on: accepting a proposal never
conflicts with a user edit made since the proposal was created, because it touches one
node. The `retitle`/`reorder` actions keep direct equivalents; `target_title` string
matching is replaced by `node_id`. `AiDashboardCurator::proposalKey()` dedupes on
`component:query_key:sha1(props)` instead of `template:dataset:sha1(params)`.

### 8.11 Where the data model lives at rest

**Resolved values never go into `dashboards.layout`.** `layout` stores the tree and the
bindings (pointer → query key). `dashboard_snapshots` keeps holding resolved payloads,
keyed by query.

A `Surface` is therefore **assembled at render time**: walk the tree, collect distinct
query keys, load those snapshots in one `whereIn`, assemble the data model, hand it to the
client. `SurfaceStore` is a read-side assembler, not a writer. This keeps `layout` small
and keeps the existing one-query snapshot load.

### 8.12 Catalog versioning and fallback

`Validator` gates at **both write time and read time**. When a stored tree references a
component the current catalog no longer has:

- the node and its subtree are replaced by a single `Unavailable` catalog component that
  renders the fact plainly, and one warning is logged per surface per request;
- the rest of the surface renders normally;
- a breaking catalog change ships with a data migration, and that migration is part of the
  cost of making the change — not a follow-up.

A stale tab posting a component name the server no longer accepts gets a validation error,
not a silent drop.

### 8.13 Rejection unit and budgets

**Rejection is per node.** An invalid node and its subtree are dropped; siblings survive.
The surface never disappears and never renders blank cells. This supersedes the whole-entry
drop in `CuratorResponseParser`.

Budgets, enforced in `Validator`, sized to bound the §5 performance anti-goal:

| Budget | Limit |
|---|---|
| Nodes per surface | 200 |
| Tree depth | 8 |
| Distinct query bindings per surface | 12 |
| Serialized props, per node | 4 KB |

Twelve distinct bindings is deliberate: each one can cost a 1,000-row sample. A tree that
resolves to the same number of queries as today's dashboard is the point; more is a
regression dressed as expressiveness.

### 8.14 What an action returns

The action endpoint returns the **recomputed data-model patch**, not `back()`:

```
{ ok: true,
  patch: { "/pipeline/alerts/0/status": "acknowledged", ... },
  invalidated_queries: ["alerts_feed:0:..."] }
```

The renderer applies the patch in place. The affected snapshot row is recomputed
synchronously and the returned patch is derived from it, so the row does not look stale.
Chat-side surfaces need no page visit, and no Inertia visit discards their state.

### 8.15 Chat transport for surfaces

`AiService::run` streams only content deltas today and `toolResultContent()` truncates tool
output at 4,000 characters, so a surface cannot ride inside the message text without
weakening the validator's guarantee.

**My call: a new SSE event emitted from inside the tool loop.**

- `AiService::run` gains an emit path for surfaces, alongside the existing token emit.
- `AiController::chat` forwards it as `event: surface` with the validated fragment plus its
  binding keys — **not** the resolved data, which the renderer fetches from snapshots on
  mount by the same path as the dashboard (§8.11). This is why the 4,000-character tool
  truncation does not matter.
- `Ai/Index.vue`'s SSE parser gains one handler that mounts a surface.

The fragment is validator-checked server-side before it is emitted, so untrusted prose
never becomes rendered UI.

## 9. Phases

Each phase leaves the product working with `php artisan test --compact` green.

1. **Extract the query layer.** Move the eleven data shapes out of `SnapshotBuilder` into
   `Data/Queries/*`, rekey `DashboardSnapshot` on query identity. No protocol work. This
   phase alone is worth shipping — it deduplicates computation.
2. **Catalog, validator, translation, and the generator.** Catalog declaration; tree
   validation with the §8.13 budgets; the frozen translation table for the twelve
   templates; the layout-level grouping/ordering translation; the §8.12 versioning policy;
   and `DashboardGenerator` emitting trees (§8.9). Dashboards still render via
   `legacy_widgets`; the tree is persisted but invisible.
3. **Renderer.** `Renderer.vue` + catalog components, behind the existing dashboard route.
   Flip reads to prefer `tree`, keep `legacy_widgets` as fallback. Hide/remove/reorder become
   node operations; the template picker survives by translating to a tree node (§8.8).
   **Definition of done:** vitest in `package.json`, `dataModel.js` and the surface store
   covered by it, and `npm test` wired into the same CI step as `php artisan test`.
4. **Curator speaks A2UI.** `PromptBuilder` proposes node operations; the validator replaces
   `CuratorResponseParser`; `acceptProposal` applies the §8.10 merge semantics; proposals
   render as previews through the new renderer.
5. **Action channel.** `acknowledge_alert` end to end, with authorization, audit, the
   user-activation guard, and the §8.14 response contract.
6. **Copilot surface.** `render_surface` tool, `event: surface` in the stream (§8.15),
   shared renderer in chat.
7. **Retire the old path.** Delete `WidgetRenderer.vue`, `TEMPLATES`, the
   `legacy_widgets` reads, and the template picker (§8.8). Exit criterion, not a hand-wave: no
   row in `dashboards` carries a non-null `legacy_widgets`, and a check that asserts it runs in
   CI. Also remove the dead `stats` / `runVolume` / `recentRuns` / `alerts` props from
   `DashboardController`.

## 10. What's left to the builder

- Exact A2UI v1.0 envelope shapes and the negotiation handshake — read the spec.
- How the catalog is delivered to the client (Inertia shared prop vs. endpoint) — either
  is fine; prefer the shared prop since the shell already carries shared data.
- Which concrete primitive set goes in the initial catalog beyond the list in §8.2.
- Styling details for each catalog component, within the Ledger tokens.
- How tree translation handles a widget whose params the query layer cannot satisfy — my
  call as writer: fall back to `legacy_widgets` for that dashboard and log one warning.
- How a chat-side surface is scoped and torn down.

## 11. Calls made during the builder check

Recorded so they can be checked while reading, not re-litigated as questions:

| # | Gap | Call |
|---|---|---|
| 2 | Generator overwrites `layout` wholesale | Generator becomes tree-native in phase 2 (§8.9) |
| 3 | Chat surface has no transport | New `event: surface`; fragment only, data fetched by binding key (§8.15) |
| 4 | Proposal apply semantics undefined | Node operations, conflict-free by construction (§8.10) |
| 5 | Where the data model lives | Bindings in `layout`, values in `dashboard_snapshots`, surface assembled at read (§8.11) |
| 6 | Tree vs. catalog drift | Validator gates read and write; `Unavailable` node, not a blank card (§8.12) |
| 7 | Rejection unit and size | Per node, with four explicit budgets (§8.13) |
| 9 | Action response contract | Returns a data-model patch plus invalidated query keys (§8.14) |
| 1 | Editing scope | Narrowed — no catalog editor, no binding picker, picker translates then goes in phase 7 (§8.8) |
| 8 | Renderer test story | vitest approved; `dataModel.js` and the store stay pure (§6) |

All nine gaps closed. Approved on the basis of these answers.
