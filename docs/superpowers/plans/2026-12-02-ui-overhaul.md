# Syntexis UI Overhaul Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the entire Syntexis front-end visual layer with shadcn-vue on Tailwind v4, expressed in the Ledger palette, across all 27 pages, with a quarantined Uiverse showpiece on the six auth screens.

**Architecture:** One token layer in `resources/css/app.css` is the single source of colour, radius, type and density. shadcn-vue registry components are the only interactive primitives; four custom presentational components survive (StatCard, PageHeader, EmptyState, charts). Uiverse CSS is namespaced and never imported from `app.css`, so the expressive auth treatment cannot leak into the app. Work is strictly sequential: pipeline → tokens → shell → pages → auth → cleanup, because every later task imports what the earlier one fixed.

**Tech Stack:** Laravel 12, Inertia v2 (`@inertiajs/vue3`), Vue 3.5, Tailwind CSS v4 via `@tailwindcss/vite@4.3.5`, shadcn-vue, reka-ui, lucide-vue-next, sonner-vue, Vite 8, PHPUnit, Pint.

**Spec:** `docs/superpowers/specs/2026-12-02-ui-overhaul-design.md` — executors read both documents.

## Global Constraints

Values below are copied from the spec. Every task's requirements implicitly include this section.

- **Approved dependency adds:** `reka-ui`, `class-variance-authority`, `clsx`, `tailwind-merge`, `tw-animate-css`, `lucide-vue-next`, `@vueuse/core`, `sonner-vue`. **Approved removals:** `tailwindcss` 3→4, `@tailwindcss/forms`, `autoprefixer`, `postcss` (only if `postcss.config.js` has no other consumer). Do not add `tailwindcss-animate` or any charting library.
- **Light tokens (default):** `--background #FAFAF8`, `--foreground #14161A`, `--card #FFFFFF`, `--card-foreground #14161A`, `--popover #FFFFFF`, `--muted #F2F1EE`, `--muted-foreground #8A8781`, `--border #E3E1DC`, `--input #E3E1DC`, `--primary #14161A`, `--primary-foreground #FAFAF8`, `--secondary #F2F1EE`, `--accent #D6462F`, `--accent-foreground #FFFFFF`, `--ring #D6462F`, `--success #1F8A5B`, `--warning #C98A18`, `--destructive #B3261E`.
- **Dark tokens:** `--background #101013`, `--card #17171B`, `--border #2A2A31`, `--foreground #F2F1EE`, `--muted-foreground #8A8781`, `--primary #F2F1EE`, `--primary-foreground #14161A`, `--accent #E9694F`, `--success #3ECF8E`, `--warning #E9A93C`, `--destructive #E05252`. Dark is class-based via `@custom-variant dark (&:where(.dark, .dark *));`.
- `--accent` (`#D6462F`) and `--destructive` (`#B3261E`) must never be the same value. Status is always a tinted badge with a leading dot; brand is always text or a solid button.
- **No raw Tailwind colour utilities** (`text-slate-500`, `bg-indigo-600`, etc.) for themeable chrome on any rewritten page.
- **Shape:** card/input radius 6px, chips 4px, pills 99px. Hairline borders, no drop shadows on data surfaces; shadows only on overlays. 2px `--primary` top rule on metric cards only.
- **Spacing scale:** 4 / 8 / 12 / 16 / 24 / 32. Normalise `p-3.5`, `py-2.5`, `gap-3.5`, `mb-1.5`.
- **Type:** Inter + JetBrains Mono (already imported), tabular numerals on all numeric output. Page title 22–24px/800/-0.03em, section 14px/700/-0.015em, eyebrow 10px/700/0.16em in `--accent` (once per page), body 14px, table 13px, micro-label 11px `--muted-foreground`, metric 24–30px mono/700/-0.04em. Table rows ~44px.
- **No new features.** Page props, route names, `form` field names, controller behaviour, and Inertia page component paths are unchanged. All `⌘K`, theme, alert-badge and Ziggy behaviour in `AppShell.vue` is preserved.
- **Uiverse quarantine:** vendor snippets into `resources/css/uiverse.css` scoped under `[data-uiverse]`, imported only by auth components, never from `app.css`. Guard all motion with `prefers-reduced-motion`. A snippet that cannot be scoped is not used.
- **Alias:** `@/* → resources/js/*` (already in `vite.config.js` and `jsconfig.json`). shadcn-vue `components.json` must use it, and registry output must land under `resources/js/Components/Ui/` to match the existing convention.
- **Temporary state is expected:** `.sx-*` classes remain as a token-backed compatibility layer from Task 2 until Task 11 deletes them. Pages not yet rewritten stay functional. `npm run build` must still be green at every task boundary.
- **GATE-A:** `npm run build` — expect `✓ built in`, no Vite manifest errors, no unresolved import errors.
- **GATE-B:** `php artisan test` — expect all 11 test files green, 0 failures.
- **GATE-C:** `vendor/bin/pint --dirty --format agent` — run only when PHP files were touched; expect no reformat needed or Pint reports fixes applied.
- **Commit convention:** every commit message ends with `Co-authored-by: CommandCodeBot <noreply@commandcode.ai>` and is passed via HEREDOC (`git commit -F - <<'EOF' … EOF`). Each task's final step is its own commit.

## Review Focus

These five conditions are implied by the spec but exercised by no existing test. Each is pinned below to the owning task's steps.

1. **Fresh organisation with zero connections, pipelines, runs, datasets and alerts.** Dashboard and every index must render its `EmptyState` with no `undefined`, `NaN`, or divide-by-zero in `BarChart`/`Sparkline`. Pinned by Task 4 Step 1 (`tests/Feature/DashboardEmptyStateTest.php`) and Task 6 Step 1 (per-page empty-state assertions).
2. **A dark-mode user navigating to any route.** No light-theme paint before first render. Pinned by Task 3 Step 1 (`tests/Feature/RootTemplateTest.php`).
3. **A failed pipeline run in a status column next to brand-coloured links.** Failure must read as status, not as brand. Pinned by Task 2 Step 4 (token-value assertion) and Task 7 Step 3 (visual check on Connections and Insights tables).
4. **Escape, outside-click, and focus return on portalled overlays** (command palette, user dropdown, row-action dropdown) across an Inertia `router.visit` cycle. Pinned by Task 5 Step 5.
5. **Visiting `/login` then navigating into the app.** The auth-only Uiverse stylesheet must not change any app surface. Pinned by Task 9 Step 5 (import-scope assertion + cross-page visual check).

## File Structure

| Path | Responsibility |
|---|---|
| `vite.config.js` | Register `@tailwindcss/vite`; retain `@` alias and Vue/Laravel plugins |
| `resources/css/app.css` | **Only** global stylesheet: v4 import, dark variant, all Ledger tokens, typography base, temporary `.sx-*` compatibility layer |
| `resources/css/uiverse.css` | Auth-only vendored snippets, everything under `[data-uiverse]` |
| `components.json`, `resources/js/lib/utils.js` | shadcn-vue config and `cn()` |
| `resources/js/Components/Ui/*` | Registry primitives + four preserved custom components |
| `resources/js/Components/Ui/Icon.vue` | Lucide wrapper preserving the existing `name`/`size`/`stroke` API |
| `resources/js/Layouts/AppShell.vue` | App chrome, command palette, user menu, toasts, theme toggle |
| `resources/js/Layouts/GuestLayout.vue` | Auth showpiece frame (mesh, glass card, live-stat panel) |
| `resources/views/app.blade.php` | Pre-paint theme script; remove stale Figtree font link |
| `resources/js/app.js` | Inertia bootstrap; progress colour → `--accent` |
| `tests/Feature/RootTemplateTest.php`, `tests/Feature/DashboardEmptyStateTest.php` | The two new regression guards |

**Deleted by Task 11:** `tailwind.config.js`, `postcss.config.js`, `resources/js/Pages/Welcome.vue`, `resources/js/Layouts/AuthenticatedLayout.vue`, and the Breeze set `ApplicationLogo.vue`, `PrimaryButton.vue`, `SecondaryButton.vue`, `DangerButton.vue`, `TextInput.vue`, `InputLabel.vue`, `InputError.vue`, `Checkbox.vue`, `Modal.vue`, `Dropdown.vue`, `DropdownLink.vue`, `NavLink.vue`, `ResponsiveNavLink.vue`. (`Ui/Flash.vue` goes in Task 5; `Ui/Badge.vue` and `Ui/Pagination.vue` go in Task 2 or 4.)

---

### Task 1: Tailwind v4 pipeline migration

**Files:**
- Modify: `vite.config.js`
- Modify: `resources/css/app.css` (syntax conversion only; keep existing `.sx-*` class bodies and `:root`/`.dark` values)
- Delete: `tailwind.config.js`, `postcss.config.js`
- Modify: `package.json`

**Interfaces:**
- Consumes: existing `@tailwindcss/vite@4.3.5` in devDependencies, `darkMode: 'class'` and Inter/JetBrains font families from `tailwind.config.js`.
- Produces: a working v4 CSS pipeline where `@import "tailwindcss"` compiles, `@custom-variant dark (&:where(.dark, .dark *));` preserves `.dark`, `--font-sans`/`--font-mono` live in `@theme`, and `npm run build` emits a manifest. **No token values change in this task.**

- [ ] **Step 1: Baseline.** Run GATE-A and GATE-B. Record both results in the task output; if either fails, stop — the plan does not proceed on a red baseline.
- [ ] **Step 2: Register the v4 Vite plugin.** Add `import tailwindcss from '@tailwindcss/vite'` and append `tailwindcss()` to `plugins` in `vite.config.js`. Do not remove the `laravel()` or `vue()` plugins or the `@` alias.
- [ ] **Step 3: Convert `app.css` to v4 syntax.** Replace the three `@tailwind` directives with `@import "tailwindcss";`; add the `@custom-variant dark` line; add `@theme { --font-sans: "Inter", …; --font-mono: "JetBrains Mono", …; }`. Keep every existing `.sx-*` rule and the `:root`/`.dark` blocks byte-for-byte otherwise.
- [ ] **Step 4: Remove v3 build files.** Delete `tailwind.config.js` and `postcss.config.js`; remove `autoprefixer`, `postcss`, `@tailwindcss/forms` and `tailwindcss@3` from `package.json`, adding `tailwindcss@^4` so it matches `@tailwindcss/vite@4.3.5`. Run `npm install`.
- [ ] **Step 5: Verify.** Run GATE-A. Expected: build succeeds, and the emitted CSS in `public/build/assets/*.css` contains `.dark` rules and the Inter font family. Note: bare `<input type="checkbox">` will look unstyled now — expected until Task 4.
- [ ] **Step 6: Verify server contract.** Run GATE-B. Expected: all 11 files green.
- [ ] **Step 7: Commit** with message `Migrate Tailwind 3.4 to v4 via the Vite plugin` and the required trailer.

### Task 2: shadcn-vue init and Ledger tokens

**Files:**
- Create: `components.json`, `resources/js/lib/utils.js`
- Modify: `package.json`, `resources/css/app.css`
- Create: registry components under `resources/js/Components/Ui/`

**Interfaces:**
- Consumes: the v4 pipeline from Task 1; the approved dependency list in Global Constraints.
- Produces: `cn(...classes)` from `@/lib/utils`; `components.json` with `aliases.components = "@/Components/Ui"` and `aliases.utils = "@/lib/utils"`, `style` set to the Tailwind-v4-compatible registry style, `tailwind.css = "resources/css/app.css"`, `tailwind.baseColor = "neutral"`, `typescript = false`. **Record the exact generated import paths in this task's output** — Tasks 4–10 import from them.

- [ ] **Step 1: Install approved dependencies.** `npm install reka-ui class-variance-authority clsx tailwind-merge tw-animate-css lucide-vue-next @vueuse/core sonner-vue`. Confirm no other dependency changed.
- [ ] **Step 2: Initialise shadcn-vue.** Run `npx shadcn-vue@latest init --no-interaction` with the config in Interfaces. Verify the generated components emit v4 syntax (`@theme inline`, `tw-animate-css`) and not the v3 `tailwindcss-animate` shape. If the CLI offers v3 defaults, pin the v4 registry style before continuing.
- [ ] **Step 3: Write the Ledger token layer.** In `app.css`, replace the old `:root`/`.dark` blocks with the exact light and dark values in Global Constraints; add `@theme inline` mapping shadcn colour names (`--color-background`, `--color-foreground`, `--color-card`, `--color-primary`, `--color-accent`, `--color-destructive`, `--color-border`, `--color-input`, `--color-ring`, `--color-muted`, `--color-muted-foreground`, `--radius-sm`, `--radius-md`) onto those vars. Restyle the temporary `.sx-*` compatibility classes to read tokens instead of `slate-*`/`indigo-*` utilities.
- [ ] **Step 4: Assert the accent/danger separation.** Check the built CSS contains `--accent:#D6462F` and `--destructive:#B3261E` as distinct values (Review Focus 3). Expected: two different hex values present.
- [ ] **Step 5: Install registry components.** `button card input label select badge table dialog dropdown-menu tooltip avatar separator skeleton alert switch checkbox tabs popover command pagination sheet breadcrumb scroll-area sonner` via the CLI. Verify all files land under `resources/js/Components/Ui/`. Before installing `badge` and `pagination`, check whether the CLI would write to the existing `Components/Ui/Badge.vue` / `Pagination.vue`; if so, remove those two legacy files first and repoint their current import sites to the generated paths in this same step. **Do not delete `Flash.vue` here** — `AppShell.vue` still imports it until Task 5.
- [ ] **Step 6: Verify.** Run GATE-A then GATE-B. Expected: both green; the app still renders acceptably via the `.sx-*` compatibility layer.
- [ ] **Step 7: Commit** with message `Add shadcn-vue primitives and the Ledger token layer` and the required trailer.

### Task 3: Pre-paint theme restoration (TDD)

**Files:**
- Create: `tests/Feature/RootTemplateTest.php`
- Modify: `resources/views/app.blade.php`
- Modify: `resources/js/app.js`

**Interfaces:**
- Consumes: `localStorage` key `syntexis-theme` (values `dark` / `light`) already used by `AppShell.vue`; the new `--accent` token.
- Produces: a synchronous inline `<script>` in `<head>` that sets `document.documentElement.classList.toggle('dark', …)` before first paint, and mirrors the value to a cookie so server-rendered pages agree.

- [ ] **Step 1: Write the failing test.** In `tests/Feature/RootTemplateTest.php` add `test_root_template_restores_theme_before_first_paint()`: `$this->get('/login')->assertOk()->assertSee('syntexis-theme', false)` and assert the inline script appears before `@inertia`'s rendered markup. Also add `test_root_template_does_not_load_figtree()`: `assertDontSee('fonts.bunny.net', false)`.
- [ ] **Step 2: Run it to verify it fails.** Run: `php artisan test --filter=RootTemplateTest`. Expected: FAIL — `syntexis-theme` absent, Figtree link present.
- [ ] **Step 3: Implement.** Insert the inline theme script immediately after `<meta name="viewport">` in `app.blade.php`, remove the `fonts.bunny.net` preconnect/stylesheet lines (fonts are already loaded by `app.css`), and change `progress.color` in `app.js` from `#4B5563` to `#D6462F`.
- [ ] **Step 4: Run the test to verify it passes.** Run: `php artisan test --filter=RootTemplateTest`. Expected: PASS (Review Focus 2).
- [ ] **Step 5: Verify.** GATE-A, GATE-B, GATE-C. Expected: all green, Pint clean.
- [ ] **Step 6: Commit** with message `Restore dark theme before first paint` and the required trailer.

### Task 4: Shared presentational components

**Files:**
- Modify: `resources/js/Components/Ui/Icon.vue`, `StatCard.vue`, `PageHeader.vue`, `EmptyState.vue`, `Sparkline.vue`, `BarChart.vue`
- Delete: `resources/js/Components/Ui/Pagination.vue`, `Badge.vue` (replaced by Task 2 registry components; if Task 2 already removed them, only the import-site updates remain)
- Create: `tests/Feature/DashboardEmptyStateTest.php`

**Interfaces:**
- `Icon.vue` props **unchanged**: `name: String`, `size: [Number,String] = 18`, `stroke: [Number,String] = 1.8`. Map the existing kebab-case names to Lucide PascalCase (e.g. `chevron-down → ChevronDown`, `arrow-up → ArrowUp`, `check → Check`, `activity → Activity`, `layers → Layers`, `bolt → Zap`, `api → Braces`). All ~50 existing names must resolve; any name with no direct Lucide equivalent gets an explicit alias in the map.
- `StatCard.vue` props **unchanged**: `label, value, change, icon, color, series`. Rebuild on `Card`; apply the 2px `--primary` top rule and the 24–30px mono metric type.
- `PageHeader.vue` props/slot **unchanged**: `title` (required), `subtitle`, `eyebrow`, named slot `actions`. Eyebrow once per page, 10px/700/0.16em in `--accent`; title 22–24px/800/-0.03em.
- `EmptyState.vue` props/slot **unchanged**: `icon = 'layers'`, `title`, `description`, default slot.
- `Sparkline.vue` / `BarChart.vue` props unchanged; replace hard-coded hex with `var(--accent)` / semantic token references.
- Produces: `Badge` and `Pagination` imports from the Task 2 registry paths. `Flash.vue` deliberately survives this task because `AppShell.vue` still imports it; Task 5 removes both.

- [ ] **Step 1: Write the failing empty-state test.** `tests/Feature/DashboardEmptyStateTest.php`: create a user via `User::factory()`, `actingAs($user)->get('/')` and assert status 200 plus Inertia props `recentRuns === []`, `alerts === []`, `topDatasets === []` using `AssertableInertia`. Expected initially: FAIL if any controller returns `null` for an empty collection; if it already passes, keep it as the regression guard and note that in the task output (Review Focus 1).
- [ ] **Step 2: Replace the icon implementation.** Rewrite `Icon.vue` as a Lucide wrapper with the exact prop contract and the full name map. Grep every `<Icon name="…">` in `resources/js` and confirm every name resolves.
- [ ] **Step 3: Restyle the four preserved components and the two charts** per Interfaces, using only tokens and the spacing scale.
- [ ] **Step 4: Delete the two superseded components** and update their import sites to the Task 2 registry paths. Replace `Pagination.vue`'s `v-html="link.label"` with text interpolation before removing it, so paginator labels are never injected as HTML. Leave `Flash.vue` and its `AppShell.vue` import untouched — Task 5 owns that swap.
- [ ] **Step 5: Verify.** Run: `php artisan test --filter=DashboardEmptyStateTest`. Then GATE-A and GATE-B. Expected: all green.
- [ ] **Step 6: Commit** with message `Rebuild shared presentational components on Ledger tokens` and the required trailer.

### Task 5: AppShell rewrite

**Files:**
- Modify: `resources/js/Layouts/AppShell.vue`
- Delete: `resources/js/Components/Ui/Flash.vue`

**Interfaces:**
- Consumes: `Button`, `Command`, `CommandDialog`, `CommandInput`, `CommandItem`, `DropdownMenu*`, `Sheet*`, `Avatar`, `Badge`, `Breadcrumb*`, `Tooltip*`, `ScrollArea`, `Separator`, `Toaster`/`toast()`; `Icon` from Task 4; Ledger tokens.
- Produces: `<AppShell>` default slot, unchanged. Preserves exactly: `navigation`/`auth.organization`/`auth.user`/`openAlertCount`/`ziggy.routes` props from `usePage()`; `hrefFor(item)`, `isActive(item)`, `currentNav`, `paletteItems`, `openPalette()`, `selectPaletteItem(item)`, `toggleTheme()`, `handleKeydown(event)`; `⌘K`/`Ctrl+K` binding; `Escape` closing palette and user menu; `localStorage` key `syntexis-theme`; alert badge on `insights.index`.

- [ ] **Step 1: Replace the ad-hoc overlays with primitives.** Swap the command palette's raw `v-if` div for `CommandDialog` + `CommandInput` + `CommandItem`, the user menu div for `DropdownMenu`, the mobile sidebar for `Sheet`, the raw user chips for `Avatar`, the breadcrumb for `Breadcrumb`, and icon-only buttons for `Tooltip` wrappers. Keep the function names and signatures in Interfaces intact.
- [ ] **Step 2: Mount `Toaster`** at the layout root and route `page.props.flash.success` / `flash.error` into `toast.success()` / `toast.error()` via a `watch` with the same 5-second lifetime semantics as `Flash.vue`. Remove the `Flash` import from `AppShell.vue` and delete `resources/js/Components/Ui/Flash.vue` in this same step, so no unresolved import is left behind.
- [ ] **Step 3: Restyle the shell** — sidebar `--card` on `--background`, hairline `--border`, ink active-nav treatment, `--accent` eyebrow/focus ring, 6px radii; no shadows on the sidebar or header.
- [ ] **Step 4: Verify.** GATE-A and GATE-B.
- [ ] **Step 5: Exercise Review Focus 4 by hand.** In a browser at desktop and 375px: open the palette with `⌘K`, press `Escape` (closes), open the user dropdown and click outside (closes), select a palette item then repeat (overlays still work after `router.visit`), open a row-action dropdown on `/connections` and press `Escape`. Also confirm focus returns to the triggering button and no horizontal scroll at 375px. Record each result; fix anything that fails before committing.
- [ ] **Step 6: Commit** with message `Rebuild AppShell on shadcn-vue primitives` and the required trailer.

### Task 6: Dashboard, Insights and Admin

**Files:**
- Modify: `resources/js/Pages/Dashboard.vue`, `resources/js/Pages/Insights/Index.vue`, `resources/js/Pages/Admin/Index.vue`

**Interfaces:**
- Consumes: `Card`, `Table`, `TableHead`, `TableCell`, `Badge`, `Button`, `Skeleton`, `Alert`, `Separator`; `StatCard`, `PageHeader`, `EmptyState`, `BarChart`, `Sparkline`, `Icon` from Task 4; `AppShell` from Task 5.
- Produces: unchanged page props (`stats`, `metrics`, `runVolume`, `recentRuns`, `recentActivity`, `alerts`, `topDatasets` on Dashboard; whatever `Insights/Index.vue` and `Admin/Index.vue` currently declare — read each file before editing and keep the prop names identical).

- [ ] **Step 1: Extend empty-state assertions** to the Insights and Admin pages in `tests/Feature/DashboardEmptyStateTest.php` (a fresh user must get 200 with empty alert/log arrays). Run: `php artisan test --filter=DashboardEmptyStateTest`. Expected: PASS.
- [ ] **Step 2: Rewrite Dashboard** against the primitives. Replace every `sx-card`, `sx-card-pad`, `sx-table`, `sx-th`, `sx-td`, `sx-row-hover`, `sx-btn-primary`, `sx-link` with the Task 2 equivalents. Keep `formatNumber`, `formatCompact`, `relativeTime`, `runTone`, `metricColors`, `metricIcons`, `primaryMetrics`, `headlineMetrics`, `greeting` behaviour unchanged. Give all four `StatCard`s the new mono metric type.
- [ ] **Step 3: Rewrite Insights and Admin** the same way, preserving their existing prop names, computed values and action routes.
- [ ] **Step 4: Add `Skeleton` states** for the four stat cards, the activity chart, and the alerts panel, matched to each panel's real height.
- [ ] **Step 5: Verify.** GATE-A, GATE-B. Then check `/` in light and dark at 375px: no horizontal scroll, numeric columns right-aligned in mono, `EmptyState` visible for a fresh org.
- [ ] **Step 6: Commit** with message `Convert Dashboard, Insights and Admin to Ledger` and the required trailer.

### Task 7: Connections pages

**Files:**
- Modify: `resources/js/Pages/Connections/Index.vue`, `Create.vue`, `Show.vue`, `Edit.vue`

**Interfaces:**
- Consumes: `Input`, `Label`, `Select`, `Checkbox`, `Switch`, `Table`, `Badge`, `Button`, `DropdownMenu`, `Dialog`, `Alert`, `EmptyState`, `PageHeader`, `Icon`; `AppShell`.
- Produces: unchanged props on each page (`connections`, `catalog` on Index; read the other three before editing). `destroyConnection(connection)` keeps `window.confirm` and `router.delete(route('connections.destroy', connection.id), { preserveScroll: true })`. `test` / `edit` / `delete` row actions keep their routes.

- [ ] **Step 1: Rewrite `Index.vue`** — token-backed `Table`, `Badge` tones mapped to `--success`/`--warning`/`--destructive`, `Input` for search, `Select` for the status filter, `DropdownMenu` for row actions. Keep `filtered`, `definitionFor(type)`, `relativeTime(value)`, `destroyConnection(connection)` behaviour identical.
- [ ] **Step 2: Rewrite `Create.vue`, `Show.vue`, `Edit.vue`** — registry `Input`/`Select`/`Label`/`Checkbox`/`Switch`, inline `form.errors.*` messages in `--destructive`, `Dialog` for any destructive confirm, `Alert` for connection-test results. Preserve every `useForm` field name and `route()` target.
- [ ] **Step 3: Exercise Review Focus 3.** With a failed/inactive connection visible, view `/connections` and `/insights` in both themes and confirm the failure badge is not confusable with the rust brand accent. If it is, deepen `--destructive` further **without** changing `--accent`; record the final value.
- [ ] **Step 4: Verify.** GATE-A, GATE-B. Check `/connections/create` tab order and visible focus rings.
- [ ] **Step 5: Commit** with message `Convert Connections pages to Ledger` and the required trailer.

### Task 8: Datasets and Pipelines pages

**Files:**
- Modify: `resources/js/Pages/Datasets/Index.vue`, `Show.vue`; `resources/js/Pages/Pipelines/Index.vue`, `Create.vue`, `Show.vue`, `Edit.vue`

**Interfaces:**
- Consumes: the Task 2 primitives plus `Tabs`, `Pagination`, `Switch` (pipeline `toggle`), `Popover`, `Separator`, `Skeleton`; `BarChart`/`Sparkline`/`EmptyState`/`PageHeader`/`Icon`.
- Produces: unchanged props on all six pages, including `Create.vue`'s `connections`, `datasets`, `sourceFields` and the exact `useForm` shape: `name`, `connection_id`, `dataset_id`, `schedule`, `status`, `rows`, `mapping_mode`, `source`, `mapping`. `addMappingRow()`, `removeMappingRow(index)`, `submit()` and the `watch` on `connectionType` keep their behaviour.
- `Pipelines/Show.vue`'s flow diagram keeps the current horizontal-step layout or moves to `Tabs` — builder's call, pinned in this task's output.

- [ ] **Step 1: Rewrite the two Datasets pages** — `Table` for the record grids, `Pagination` from `links`, mono right-aligned numerics, `EmptyState` on zero rows.
- [ ] **Step 2: Rewrite `Pipelines/Create.vue`** — replace `.sx-input`/`.sx-label` with `Input`/`Select`/`Label`, keep the conditional `availableSourceFields` block and the custom mapping-row editor with its add/remove buttons, restyle the four-step Extract→Validate→Map→Load flow, keep `submit()`'s `Object.fromEntries` mapping untouched.
- [ ] **Step 3: Rewrite `Pipelines/Index.vue`, `Show.vue`, `Edit.vue`** — `Switch` for the toggle route, `Badge` for run status, `Tabs` if the Show flow was moved, `Skeleton` for run history. Preserve `route('pipelines.run', …)` and `route('pipelines.toggle', …)` POSTs.
- [ ] **Step 4: Verify.** GATE-A, GATE-B. Exercise `⌘K` from `/pipelines/create` and confirm palette navigation still works from a form with unsaved state.
- [ ] **Step 5: Commit** with message `Convert Datasets and Pipelines pages to Ledger` and the required trailer.

### Task 9: Auth showpiece (Uiverse, quarantined)

**Files:**
- Create: `resources/css/uiverse.css`
- Modify: `resources/js/Layouts/GuestLayout.vue`, `resources/js/Pages/Auth/Login.vue`, `Register.vue`, `ForgotPassword.vue`, `ResetPassword.vue`, `ConfirmPassword.vue`, `VerifyEmail.vue`

**Interfaces:**
- Consumes: Task 2 `Input`, `Label`, `Button`, `Checkbox`, `Card`, `Alert`; `toast()`; `Icon` from Task 4; the Ledger `--accent #D6462F`, Inter/JetBrains Mono and the oversized mono numeral type.
- Produces: `GuestLayout.vue` default slot unchanged. `data-uiverse` attribute on the showpiece root. `uiverse.css` imported **only** by auth components. All six auth pages keep their existing `useForm` field names, `route()` targets and `form.errors.*` display.

- [ ] **Step 1: Write and scope the stylesheet.** Create `resources/css/uiverse.css` with the mesh-gradient canvas, animated glow, glass `backdrop-blur` card, glowing input focus and gradient button. Every selector must be prefixed `[data-uiverse]`; wrap all animation/transition rules in `@media (prefers-reduced-motion: no-preference)`. Verify contrast of body text on the glass card.
- [ ] **Step 2: Rewrite `GuestLayout.vue`** with the showpiece root carrying `data-uiverse`, the dark mesh canvas, the glass card, and the live-stat side panel (oversized mono numeral, `--accent` rule). Keep the mobile logo fallback from the current file.
- [ ] **Step 3: Rewrite the six auth pages** onto the primitives, preserving every form field, error message, link and `route()` target. Register/Reset/Confirm pages gain the extra fields the current files already have.
- [ ] **Step 4: Verify.** GATE-A, GATE-B (the four auth Inertia assertions must stay green). Check `/login` at 375px: no overflow, tab order reaches every field, focus visible on all controls, reduced-motion emulation disables the glow animation.
- [ ] **Step 5: Exercise Review Focus 5.** Confirm `uiverse.css` is imported only from `GuestLayout.vue` and the six `Pages/Auth/*` files (no import in `app.css`, `AppShell.vue` or any app page). In a browser, load `/login`, then navigate into `/` and confirm no mesh gradient, glass card or glow appears on any app surface. Record both results; fix before committing.
- [ ] **Step 6: Commit** with message `Add quarantined Uiverse showpiece to auth screens` and the required trailer.

### Task 10: Profile pages

**Files:**
- Modify: `resources/js/Pages/Profile/Edit.vue`, `Partials/UpdateProfileInformationForm.vue`, `Partials/UpdatePasswordForm.vue`, `Partials/DeleteUserForm.vue`

**Interfaces:**
- Consumes: Task 2 `Input`, `Label`, `Button`, `Card`, `Dialog`, `Alert`; `AppShell` from Task 5 (Profile uses the **app** shell and Ledger quietly, not the showpiece).
- Produces: unchanged props (`mustVerifyEmail`, `status` on `Edit.vue`; read each partial before editing), unchanged `route()` targets (`profile.update`, `profile.destroy`, `password.update`, `verification.send`), unchanged `useForm` field names.

- [ ] **Step 1: Rewrite `Edit.vue`** with `Card`/`Separator` sections and `PageHeader`; confirm it still uses `AppShell`.
- [ ] **Step 2: Rewrite the three partials** — replace every Breeze `PrimaryButton`/`SecondaryButton`/`DangerButton`/`TextInput`/`InputLabel`/`InputError`/`Modal` with registry equivalents. `DeleteUserForm`'s confirmation modal becomes `Dialog`. Preserve all `form.errors.*` display and the `verification.send` link.
- [ ] **Step 3: Verify.** GATE-A, GATE-B (the `ProfileTest` and four auth Inertia assertions are the guards here).
- [ ] **Step 4: Commit** with message `Move Profile pages off Breeze components` and the required trailer.

### Task 11: Deletions and final verification

**Files:**
- Delete: every file in the File Structure deletion list
- Modify: `resources/css/app.css` (remove the `.sx-*` compatibility layer), `package.json` (confirm no unused deps)

**Interfaces:**
- Consumes: all ten prior tasks; no page references `.sx-*`, no component imports a Breeze file, no auth page is outside `GuestLayout`.
- Produces: a repository with one design system, one stylesheet entry point plus the auth-scoped one, and no dead Vue components.

- [ ] **Step 1: Prove the compatibility layer is unused.** Search `resources/js` for `sx-`; expected: zero matches outside `app.css`. If any remain, fix them before deleting.
- [ ] **Step 2: Prove dead files are unreferenced.** Search `resources/js` for each file in the deletion list; expected: zero import matches. `Welcome.vue` and `AuthenticatedLayout.vue` are confirmed unreferenced by the spec — re-verify before removing.
- [ ] **Step 3: Delete the files and the `.sx-*` block** from `app.css`. Confirm `npm ls` shows no unused approved dependency still requiring removal.
- [ ] **Step 4: Full verification.** GATE-A, GATE-B, GATE-C.
- [ ] **Step 5: Final manual pass (spec §9).** `/`, `/connections`, `/pipelines/create`, `/login` in **both** themes at desktop and 375px: `⌘K` opens/closes, row-action dropdown closes on outside click, no horizontal scroll, visible focus on every interactive element, no mesh/glow on app pages, failure badges distinct from the brand accent (Review Focus 3). Record every result.
- [ ] **Step 6: Confirm Review Focus 1 and 2 once more** with a fresh org in dark mode: empty states render, no console errors, no light flash.
- [ ] **Step 7: Commit** with message `Remove Breeze remnants and the sx compatibility layer` and the required trailer.

---

## Self-review notes

- **Spec coverage:** §7.4 → Task 1; §7.1 and §7.6 → Task 2; §7.5 (no-flash) → Task 3; §7.2, §7.3, §7.7 incl. the Flash/Pagination/Badge rows, and §7.8 → Tasks 4–5; §7.9 → Task 5; all app pages → Tasks 6–8; §7.10 → Task 9; Profile → Task 10; §10 phase 6 → Task 11. §8 risks are pinned in Tasks 1, 2, 3, 5, 7 and 9.
- **One plan, not several:** the spec is a single front-end subsystem with hard sequential dependencies (tokens → primitives → shell → pages). Splitting would duplicate the interface contracts and invite drift.
- **Test strategy:** no JS test runner is installed or approved, so each task's test cycle is GATE-A (`npm run build`) plus GATE-B (the existing PHPUnit contract). The two genuinely behavioural changes — pre-paint theme restoration and empty-state prop contracts — get real PHPUnit tests written test-first. Visual/interaction conditions are pinned as explicit browser checks with recorded results, not as prose.
- **Type consistency:** `Icon`, `StatCard`, `PageHeader`, `EmptyState`, `Sparkline`, `BarChart` keep their existing prop names across Tasks 4–10; `AppShell` keeps its slot and function names; every `useForm` shape is restated in the task that owns it.
- **Proportion:** code bodies appear only where the spec fixes exact copy (the token values and the v4 config lines). Everything else is a file, a signature, a prop contract, or a verification command.
