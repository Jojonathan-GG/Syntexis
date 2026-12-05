# Collapsible Sidebar — Short Design

## Intent

On desktop (lg+), the AppShell sidebar can collapse to a slim icon-only rail.
The state persists in `localStorage`, so each browser keeps its preference.
Mobile keeps the existing Sheet drawer untouched.

## Goals

- Toggle button in the sidebar header (chevrons pointing in the collapse direction).
- Collapsed: 4rem-wide rail showing icons only (brand, org, nav, user); full labels hidden.
- Tooltips on hover for collapsed nav items (tooltips already exist in AppShell).
- Expanded/collapsed state saved to `localStorage` (`syntexis-sidebar-collapsed`), restored on mount.
- Main content area shifts with the sidebar (`lg:pl-64` → `lg:pl-16`).
- Smooth width transition.

## Non-goals

- No mobile changes — the Sheet drawer stays as is.
- No server persistence, no per-user setting, no memory in tests.
- No new keyboard shortcut (click-only toggle).

## Constraints

- Vue 3 `<script setup>`, Tailwind v4 utility classes, existing `Icon`, `Tooltip`, `Avatar` primitives — no new dependencies.
- Dark mode must keep working (classes already token-based).
- Active nav state, alert badge, and command palette behavior unchanged.
- Follow existing conventions in `resources/js/Layouts/AppShell.vue`.

## Approach (chosen)

Local `ref` in AppShell, initialized to `false`, hydrated from `localStorage`
in `onMounted` (SSR-safe: `localStorage` only touched in the browser). A
`watch` writes each change back. Icon: `chevron-left` / `chevron-right`
added to `Icon.vue`'s map (lucide's `PanelLeftClose`/`PanelLeftOpen` skipped —
`chevron-left` is the only missing import and keeps the map consistent with
the existing `chevron-down`/`chevron-right` pattern).

Rejected: a composable (`useSidebarState`) — one consumer, over-engineering;
CSS-only `checkbox`/`:target` hack — no persistence and brittle; Pinia —
no store exists in this app.

## What's left to the builder

- Exact collapsed styling of the org card, user row, alert badge, and tooltips.
- The precise Tailwind class choices (width, `justify-center`, truncation).
