# Collapsible Sidebar Plan

Spec: `docs/superpowers/specs/2026-12-05-collapsible-sidebar-design.md`

## Context

`resources/js/Layouts/AppShell.vue` renders a fixed `w-64` desktop sidebar,
mobile Sheet drawer, and `lg:pl-64` main offset. We add a collapsible
desktop-only state persisted to localStorage. No backend changes.

## Global Constraints

- TDD where feasible: no JS test runner is configured in this project
  (`package.json` has only `vite`), so verification is `npm run build`
  plus the manual checklist below. No tests exist for AppShell today.
- Do not touch the mobile Sheet branch.
- Icon additions go through `Icon.vue`'s map.
- Run `vendor/bin/pint --dirty --format agent` only if PHP files change (none planned).

## Task 1: Icon additions + collapsed state logic

**Steps**

1. In `resources/js/Components/Ui/Icon.vue`: import `ChevronLeft` from
   `@lucide/vue` and add `key: 'chevron-left'` to the icons map
   (alphabetically before `'chevron-right'`).
2. In `AppShell.vue` `<script setup>`:
   - `const sidebarCollapsed = ref(false);`
   - `const SIDEBAR_STORAGE_KEY = 'syntexis-sidebar-collapsed';`
   - In `onMounted`: `sidebarCollapsed.value = localStorage.getItem(SIDEBAR_STORAGE_KEY) === 'true';`
   - `watch(sidebarCollapsed, (v) => localStorage.setItem(SIDEBAR_STORAGE_KEY, v ? 'true' : 'false'));`

**Expected**

- `npm run build` succeeds.

## Task 2: Collapsed sidebar template + content offset

**Steps**

1. Desktop `<aside>`: bind `:class` so width is `w-16` when collapsed,
   `w-64` when expanded; keep `hidden lg:flex` and `transition-[width] duration-200`.
2. Brand row: center the logo when collapsed.
3. Org card: when collapsed, render just the initial square centered; hide
   name/plan/chevron with `v-if="!sidebarCollapsed"` (or conditional classes).
4. Nav links: wrap each in `Tooltip`/`TooltipTrigger as-child` and add a
   `TooltipContent` with the label, shown only when collapsed (use
   `:disabled="!sidebarCollapsed"` on Tooltip if supported, else render
   TooltipContent only when collapsed). Center icons; hide the label span
   and the alerts badge badge when collapsed (badge hidden — tooltip shows
   "Insights" only; acceptable per spec: no alert count on rail).
5. Footer user link: avatar centered; hide name/role/settings icon when collapsed.
6. Toggle button: small icon `Button variant="ghost" size="icon"` in the
   brand row, right-aligned when expanded, below/next to logo when
   collapsed; icon is `chevron-left` when expanded, `chevron-right` when
   collapsed; `aria-label` "Collapse sidebar"/"Expand sidebar";
   `@click="sidebarCollapsed = !sidebarCollapsed"`.
7. Main wrapper: `:class="sidebarCollapsed ? 'lg:pl-16' : 'lg:pl-64'"`.

**Expected**

- `npm run build` succeeds with no Vite errors.
- Manual check: toggle collapses to icon rail; tooltips appear on hover
  over collapsed items; reload keeps the state; mobile drawer unaffected.

## Task 3: Commit

1. `git add` the three changed files + spec + plan.
2. Commit: `Add collapsible desktop sidebar with localStorage persistence`.

**Expected**

- `git log -1` shows the commit; `git status` clean.
