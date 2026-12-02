# Syntexis UI Overhaul — Design

Date: 2026-12-02
Branch: `v0.1`
Scope: front end only. No controller, model, migration, or route changes.

## 1. Intent

Replace the current visual layer with **shadcn-vue on Tailwind v4**, expressed in a
custom palette called **Ledger**, across every page of the app. The auth screens get a
separate, deliberately more expressive treatment built from Uiverse snippets.

**Why:** the interface reads as a default Tailwind admin template — indigo accent, slate
greys, `rounded-xl` cards, and near-identical micro-label typography on every surface. It
is clean but generic, and generic now reads as dated. The goal is an interface with a
point of view that a user would recognise as Syntexis rather than as a starter kit.

**Assumption about audience (mine, never stated by you — correct it if wrong):** Syntexis
is a multi-tenant EAI console that a small team opens all day. It is judged both by whether
it is pleasant to live in and by whether it looks credible in a demo. That implies: working
surfaces stay dense and quiet; the first-impression surfaces (login, register) are allowed
to perform.

## 2. Goals, non-goals, anti-goals

### Goals
- One design system, not two. Every page derives colour, spacing, radius and type from a
  single token layer.
- Functional primitives (menus, dialogs, command palette, selects, tooltips) become
  keyboard-accessible and screen-reader-correct, which most current hand-rolled ones are not.
- Dark mode survives and is derived from the same tokens, not bolted on.
- The overhaul must be verifiable: `npm run build` green and the existing PHPUnit suite
  green at every phase boundary.

### Non-goals
- No new features, no changes to what any page shows. Data, props and routes stay identical.
- No backend or Blade work. `resources/views` stays as-is except where the theme
  no-flash script needs to move into the root template (§7.5).
- No mobile-native redesign. Existing breakpoints are respected; nothing is worse on
  a phone than it is today.
- No charting library migration (§7.8).

### Anti-goals — this is a failure if
- The auth screens and the app look like two different products with no family resemblance.
- Every surface still uses the same `text-xs uppercase tracking-wide` micro-label that made
  the old UI feel monotone.
- Rust brand colour and danger red are indistinguishable in a status column (§8.1).
- Uiverse CSS leaks globally and overrides shadcn primitives.
- The build breaks and gets "fixed" by dropping dark mode or deleting tests.

## 3. Constraints found in the existing code

These shape the plan and were not assumed.

1. **Two design systems coexist.** App pages use `.sx-*` classes plus 8 components under
   `Components/Ui/`. Auth (5 pages) and Profile (3 partials) use Laravel Breeze originals —
   `PrimaryButton`, `TextInput`, `InputLabel`, `InputError`, `Modal`, `Dropdown`. An overhaul
   has to unify, not reskin both.
2. **Dead code is present.** `Welcome.vue` (364 lines) is stock Laravel Breeze pointing at
   `laravel.com` assets — no controller renders it, no route reaches it. `AuthenticatedLayout.vue`
   (186 lines) is imported by nothing. Every route is either `guest` or `auth`:
   **there are no public screens**, so "Uiverse for public screens" means the six auth pages
   and `GuestLayout`.
3. **Tailwind is mid-migration.** `tailwindcss@3.4.19` runs through PostCSS via
   `postcss.config.js`. `@tailwindcss/vite@4.3.5` is installed but **absent from
   `vite.config.js` plugins**, so it currently does nothing. `tailwind.config.js` sets
   `darkMode: 'class'` and Inter/JetBrains Mono families.
4. **The token layer is decorative.** `app.css` defines `--sx-bg`, `--sx-surface`,
   `--sx-border`, `--sx-text`, `--sx-muted`, `--sx-brand`, but components hard-code
   `slate-*`/`indigo-*` utilities instead of reading them. Editing the vars changes almost
   nothing — which is precisely why the palette has felt stuck.
5. **Path alias is already wired.** `vite.config.js` and `jsconfig.json` both map
   `@/* → resources/js/*`, which `shadcn-vue init` requires. No setup work needed.
6. **Icons are hand-rolled.** `Components/Ui/Icon.vue` maps ~50 names to inline SVG path
   strings. Callers pass `:size` and sometimes `:stroke`. Any replacement must keep that API
   or every call site changes.
7. **Theme application causes a flash.** `AppShell.vue` restores the stored theme in
   `onMounted`, so a dark-mode user sees the light theme paint first.
8. **Test suite is a usable guardrail.** 11 test files. Only 4 Inertia assertions exist
   (auth/profile), and they check props, not markup — a CSS-level overhaul should not break
   them, which makes them a genuine regression net rather than a source of churn.
9. **Project rule:** dependencies must not change without approval. §6 lists every add and
   remove explicitly for that reason.

## 4. Approaches considered

### A. shadcn-vue on Tailwind v3.4 (stay put)
Install shadcn-vue's v3 preset, keep PostCSS and `tailwind.config.js`.
**Trades:** zero build risk and no config churn. But the current registry targets v4's
`@theme` model, so theming lands in the older `tailwindcss-animate` CSS-variable shape and
the project keeps a dead v4 dependency installed. Cheapest now, and it defers the same
migration with worse tooling.
**Ruled out:** you chose v4, and the dependency is already sitting in `package.json`.

### B. Tailwind v4 + shadcn-vue backbone, Uiverse accents throughout
Migrate, then scatter Uiverse animated components across app surfaces.
**Trades:** fastest route to "visibly not stale". But each snippet carries its own unversioned
CSS, inconsistent focus/a11y behaviour, and a look that fights a token system. On dense
data tables it would degrade legibility and make theming unsolvable.
**Ruled out:** rejected on the merits by you — accents confined to auth instead.

### C. Tailwind v4 + shadcn-vue backbone, custom token palette, Uiverse quarantined to auth ✅ **chosen**
Migrate to v4, install shadcn-vue primitives, define the Ledger palette as the single token
source, and confine Uiverse to `GuestLayout` + the six auth pages behind a CSS namespace.
**Trades:** most upfront work — a major CSS-framework migration plus a full-page sweep.
In exchange: one owned component source, real theming, accessible primitives, and a
distinctive look without uncontrolled CSS.
**Chosen.** It is the only option that fixes the root cause (§3.4 — the token layer being
ignored) rather than restyling symptoms.

## 5. Decisions

### Made by you, in conversation
| # | Decision |
|---|---|
| 1 | Use shadcn (shadcn-vue) as the component system |
| 2 | Upgrade Tailwind to v4 |
| 3 | Full sweep — all 27 pages, delete the Breeze layer |
| 4 | Uiverse for the auth screens (reinterpreted as: auth only; no public screens exist) |
| 5 | Visual direction **B — Ledger**: warm paper, ink-black buttons, oversized mono numerals, one signal hue |
| 6 | Auth treatment **3 — Full showpiece**: glass card, mesh glow, gradient button |

### Made by me, reversible, listed so you can reject any of them
| # | Call | Reason |
|---|---|---|
| a | Light is the default theme; dark ships from the same tokens, inverted | Ledger is light-first. Dark stays first-class, not a second design. |
| b | Signal hue is rust `#D6462F` | Matches the approved mockup. |
| c | Danger red is separated to `#B3261E` | Rust and a red-orange failure state are too close to coexist in a status column (§8.1). |
| d | `lucide-vue-next` replaces `Components/Ui/Icon.vue` | Every shadcn-vue example uses Lucide; hand-maintaining 50 SVG paths against it is ongoing tax. Wrapped to preserve the `name`/`:size` API (§7.2). |
| e | `Sparkline.vue` and `BarChart.vue` stay hand-rolled SVG, restyled | Installing visx charts (`@unovis/*`) for two small charts is a heavy transitive dependency for no visual gain. |
| f | Row height ~44px, table body 13px | Current `py-3.5` plus 14px is airy in a way that reads as filler; tighter density reads as an instrument. |
| g | Radius drops from 12px to 6px on cards and inputs | Large radius is a hallmark of the generic look being replaced. Pills stay 99px. |
| h | `@tailwindcss/forms` removed, shadcn `Checkbox` used everywhere | The forms plugin and shadcn inputs fight each other. |
| i | `sonner` replaces `Flash.vue` | Matches the approved direction and gives stacked, dismissible toasts. |
| j | `.superpowers/` added to `.gitignore` | Keeps brainstorm mockups out of the repo. Done already. |

## 6. Dependency changes — requires approval

### Add
| Package | Purpose |
|---|---|
| `reka-ui` | Headless primitives every shadcn-vue component imports. Non-optional. |
| `class-variance-authority` | Component variants (button sizes, badge tones) |
| `clsx` + `tailwind-merge` | The `cn()` helper shadcn-vue generates |
| `tw-animate-css` | Animations for dialog/dropdown/sheet under Tailwind v4 |
| `lucide-vue-next` | Icon set (§5d) |
| `@vueuse/core` | `useVModel`, click-outside and focus helpers used by registry components |
| `sonner-vue` | Toasts (§5i) |

### Remove / change
| Package | Change |
|---|---|
| `tailwindcss` | `3.4.19` → v4 (satisfies the already-installed `@tailwindcss/vite@4.3.5`) |
| `@tailwindcss/forms` | Removed (§5h) |
| `autoprefixer` | Removed — v4 prefixes via Lightning CSS |
| `postcss` | Likely unused once the Vite plugin owns the pipeline; remove only if nothing else reads `postcss.config.js` |
| `tailwindcss-animate` | Do not add — superseded by `tw-animate-css` under v4 |

Exact versions come from `npm install` at build time rather than being pinned in this
document. Nothing else in `package.json` changes; `@inertiajs/vue3@^2`, `vue@3.5.45` and
`vite@^8` are compatible with all of the above.

## 7. Design

### 7.1 Ledger tokens

The single source of truth. Every component reads these; **no page may use a raw Tailwind
colour utility** (`text-slate-500`, `bg-indigo-600`) for themeable chrome. That rule is what
prevents §3.4 from recurring.

**Light (default)**

| Token | Value | Use |
|---|---|---|
| `--background` | `#FAFAF8` | App canvas — warm paper, not pure white |
| `--foreground` | `#14161A` | Primary text — ink |
| `--card` | `#FFFFFF` | Surfaces |
| `--card-foreground` | `#14161A` | |
| `--popover` | `#FFFFFF` | Menus, dialogs |
| `--muted` | `#F2F1EE` | Secondary fills |
| `--muted-foreground` | `#8A8781` | Supporting text |
| `--border` | `#E3E1DC` | Hairlines — warm grey, not blue-grey |
| `--input` | `#E3E1DC` | Field borders |
| `--primary` | `#14161A` | Ink buttons |
| `--primary-foreground` | `#FAFAF8` | |
| `--secondary` | `#F2F1EE` | |
| `--accent` | `#D6462F` | **Signal hue** — links, active nav, focus ring, eyebrows |
| `--accent-foreground` | `#FFFFFF` | |
| `--ring` | `#D6462F` | |
| `--success` | `#1F8A5B` | Run succeeded, healthy |
| `--warning` | `#C98A18` | Drift, degraded |
| `--destructive` | `#B3261E` | Failure, delete (§5c) |

**Dark** — same roles, inverted ink. `--background #101013`, `--card #17171B`,
`--border #2A2A31`, `--foreground #F2F1EE`, `--muted-foreground #8A8781`,
`--primary #F2F1EE` with `--primary-foreground #14161A`, `--accent #E9694F`.
Semantic hues lighten for contrast: `--success #3ECF8E`, `--warning #E9A93C`,
`--destructive #E05252`.

### 7.2 Typography

Keep the existing Inter + JetBrains Mono Google Fonts import — the direction was approved
with those faces. Add `font-feature-settings` for tabular numerals on all numeric output.

Established hierarchy, replacing today's one-speed labelling:

| Role | Spec |
|---|---|
| Page title | 22–24px, weight 800, `letter-spacing: -0.03em` |
| Section title | 14px, weight 700, `-0.015em` |
| Eyebrow | 10px, weight 700, `0.16em` tracking, `--accent` — **sparingly**, once per page |
| Body | 14px |
| Table body | 13px |
| Micro-label | 11px, `--muted-foreground` — replaces the old uppercase default |
| Metric value | 24–30px `JetBrains Mono`, weight 700, `-0.04em` |

The current UI applies uppercase tracked micro-labels to nearly everything. Restricting that
style to genuine eyebrows is a large part of why B will read as different.

### 7.3 Shape and density

- Card radius 6px, input radius 6px, chips 4px, pills/badges 99px.
- **Hairline borders, no drop shadows** on data surfaces. Shadows reserved for overlays only
  (dialogs, dropdowns, popovers). `shadow-sm` on cards is the old look and goes.
- Cards get one editorial signature from the mockup: a 2px `--primary` top rule on
  metric cards only, nowhere else.
- Table rows ~44px, first column semibold ink, numerics right-aligned in mono.
- One spacing scale: 4 / 8 / 12 / 16 / 24 / 32. Existing arbitrary values (`p-3.5`,
  `py-2.5`, `gap-3.5`, `mb-1.5`) normalise to it.

### 7.4 Tailwind v4 migration

1. `vite.config.js` — add `import tailwindcss from '@tailwindcss/vite'` and append
   `tailwindcss()` to `plugins`.
2. `resources/css/app.css` — replace `@tailwind base/components/utilities` with
   `@import "tailwindcss";`, add
   `@custom-variant dark (&:where(.dark, .dark *));` to preserve class-based dark mode, then
   declare the `:root` / `.dark` token blocks and an `@theme inline` block mapping shadcn's
   colour names onto them.
3. Delete `tailwind.config.js`. v4 auto-detects sources — no `content` array. Font families
   move into `@theme` as `--font-sans` / `--font-mono`; `darkMode: 'class'` is now the
   `@custom-variant` line above.
4. Delete `postcss.config.js` and the `autoprefixer`/`@tailwindcss/forms`/`postcss` devDeps.
5. **Verify before proceeding:** `npm run build` succeeds and the unmodified UI still renders.
   This is the riskiest phase and it is deliberately isolated so a failure has one cause.

### 7.5 Dark-mode no-flash fix

Move theme restoration out of `onMounted` into an inline script in the root Blade template
(before first paint), reading `localStorage` and setting the `dark` class synchronously.
Also mirror the choice to a cookie so server-rendered pages match. Small, and it fixes a
defect §3.7 that v4 alone does not address.

### 7.6 shadcn-vue setup

`npx shadcn-vue@latest init` — base colour **neutral** (Ledger's hue comes from the token
override, not from the preset), CSS variables **yes**, alias `@` (already correct). It writes
`components.json`, `resources/js/lib/utils.js` with `cn()`, and generates components into
`resources/js/Components/Ui/` — matching the existing directory convention rather than
introducing a parallel `components/` tree.

Verify after init that the CLI emitted v4-compatible components (`@theme inline`,
`tw-animate-css`) rather than the v3 shape; if it does not, pin to the v4 registry style
before installing the rest.

### 7.7 Component inventory

Install from the registry:

`button` `card` `input` `label` `select` `badge` `table` `dialog` `dropdown-menu` `tooltip`
`avatar` `separator` `skeleton` `alert` `switch` `checkbox` `tabs` `popover` `command`
`pagination` `sheet` `breadcrumb` `scroll-area` `sonner`

Where each current piece goes:

| Current | Becomes |
|---|---|
| `.sx-card` / `.sx-card-pad` | `Card` |
| `.sx-btn-primary/secondary/danger` | `Button` variants (`default` / `outline` / `destructive`) |
| `.sx-input` | `Input`, `Select`, `Textarea` |
| `.sx-label` | `Label` |
| `.sx-table` / `.sx-th` / `.sx-td` | `Table`, `TableHead`, `TableCell` |
| `.sx-link` | `Button variant="link"` or `text-accent` |
| `Ui/Badge.vue` | `Badge` + tone variants mapped to the semantic hues |
| `Ui/Pagination.vue` | `Pagination` |
| `Ui/EmptyState.vue` | `EmptyState` — keep, restyle (no registry equivalent) |
| `Ui/PageHeader.vue` | `PageHeader` — keep, restyle to §7.2 hierarchy |
| `Ui/StatCard.vue` | `StatCard` — keep, rebuild on `Card` (§7.3 top rule, §7.2 metric type) |
| `Ui/Sparkline.vue`, `Ui/BarChart.vue` | keep, recolour to tokens (§5e) |
| `Ui/Flash.vue` | `sonner` toasts |
| `Ui/Icon.vue` | `lucide-vue-next` behind a thin wrapper (§5d) |
| Command palette in `AppShell.vue` | `Command` (`cmdk`) dialog — gains real filtering and arrow-key navigation |
| User menu in `AppShell.vue` (raw `v-if` div) | `DropdownMenu` — closes on outside click and Escape, which it currently does not |
| Breeze `PrimaryButton`, `SecondaryButton`, `DangerButton`, `TextInput`, `InputLabel`, `InputError`, `Checkbox`, `Modal`, `Dropdown`, `DropdownLink`, `NavLink`, `ResponsiveNavLink` | registry equivalents, then deleted |
| `ApplicationLogo.vue` | replaced with a mark built on the new token set |

### 7.8 Charts stay custom

`BarChart.vue` and `Sparkline.vue` are hand-rolled SVG and are already correct. Keep them;
swap hard-coded hex for token references so they respond to dark mode. No visx dependency.

### 7.9 App shell

`AppShell.vue` is rewritten against the new primitives — sidebar, workspace switcher,
breadcrumb, search trigger, theme toggle, alert badge, user dropdown, command palette, main
region — with all behaviour preserved: `isActive` route matching, `⌘K` binding, `openAlertCount`
badge, Ziggy href resolution, `localStorage` theme key. **No prop or route contract changes.**

### 7.10 Auth — full showpiece (quarantine rule)

`GuestLayout.vue` becomes the showpiece: dark mesh-gradient canvas with animated glow, glass
`backdrop-blur` card, gradient sign-in button, and a live-stat side panel. Uiverse is used
here for the genuinely decorative parts — animated gradient border, glowing field focus,
shimmer/magnetic button.

**Namespace rule, and it is not negotiable:** Uiverse CSS is hand-written and global by
default. Every vendored snippet goes inside a dedicated stylesheet scoped under
`[data-uiverse]` (or an equivalent `.uv-*` class prefix) and loaded only by auth components,
never from `app.css`. A snippet that cannot be scoped is not used. Applied carelessly this is
the single most likely way the overhaul breaks the app (§2, anti-goal).

Coherence with Ledger is maintained by carrying over three things unchanged: the rust accent,
the Inter/JetBrains pairing, and the oversized mono numerals on the stat panel. The register
shifts; the family stays.

The six auth pages (`Login`, `Register`, `ForgotPassword`, `ResetPassword`,
`ConfirmPassword`, `VerifyEmail`) and the three `Profile` partials lose their Breeze markup
and gain the new primitives. Auth pages keep the showpiece frame; Profile pages live in the
**app** shell and use Ledger quietly.

## 8. Risks

### 8.1 Rust accent vs danger red — the main visual risk
`#D6462F` (brand) and a failure state are adjacent hues. Mitigation: move danger to the deeper
`#B3261E`, and differentiate by treatment, not just hue — status is always a tinted badge with
a leading dot, brand is always text or a solid button. **Must be reviewed on the Connections
and Insights index tables, where failures appear most often.** If still ambiguous, the honest
fallback is a non-red brand hue; that is a §5b override and needs your say-so.

### 8.2 Tailwind v4 breaking changes
Default colour palette, removed `@apply`-of-custom-class paths, and the `dark:` variant all
change behaviour. Mitigated by §7.4's isolated verification phase. 49 Vue files contain
utilities that may shift; expect a cleanup pass rather than a rewrite, since pages are being
rewritten anyway.

### 8.3 shadcn-vue registry assumptions
The CLI's output for a Vue + Vite + Inertia project is what this plan assumes. If `init`
offers a v3-style default, the wrong preset would install silently. Mitigated by the explicit
check in §7.6 before bulk-installing components.

### 8.4 Uiverse quality variance
Snippets are community-authored: focus rings, contrast and motion-reduction are frequently
absent. Mitigation: prefer the most-used snippets, add `prefers-reduced-motion` guards, verify
contrast on the glass card against the mesh background, and apply the §7.10 quarantine.

### 8.5 Inertia + reka-ui interaction
`Command` and `DropdownMenu` portal to `body`, which interacts with Inertia's `preserveState`
and page transitions. Mitigated by testing the palette and row actions across a full
`router.visit` cycle during phase 3 rather than trusting a static render.

### 8.6 Scale
27 pages touched in one sweep risks a long, hard-to-review diff. Mitigated by the phase order
in §10, each ending green, and by committing per phase rather than at the end.

## 9. Verification

After every phase:

1. `npm run build` — must succeed with no Vite manifest errors.
2. `php artisan test` — all 11 files green.
3. `vendor/bin/pint --dirty --format agent` — only if PHP files were touched (expected:
   only the root template in §7.5).
4. Manual pass on `/`, `/connections`, `/pipelines/create`, `/login` in **both** themes at
   desktop and mobile widths, checking: command palette opens with `⌘K` and closes on
   Escape; row-action dropdown closes on outside click; no horizontal scroll at 375px;
   tab order through the login form; focus visible on every interactive element.
5. Side-by-side check of §8.1 against real failure rows.

No new test files are required — this is presentational. Existing tests guard the
server contract; if a test asserts on Breeze markup that disappears, the test is updated to
the new markup rather than deleted.

## 10. Build order

Each phase ends green and is committed separately.

0. Baseline — confirm `npm run build` and `php artisan test` pass before touching anything.
1. Tailwind v4 migration (§7.4) + dark-mode no-flash fix (§7.5). Existing UI intact.
2. shadcn-vue init (§7.6), Ledger tokens (§7.1), typography and shape layer (§7.2–7.3).
3. App shell + shared primitives (§7.7–7.9), including command palette and toasts.
4. App pages: `Dashboard`, `Connections` (4), `Datasets` (2), `Pipelines` (4),
   `Insights`, `Admin` — the `.sx-*` layer is now unused and deleted.
5. Auth showpiece: `GuestLayout` + 6 auth pages with vendored Uiverse (§7.10);
   `Profile` pages moved onto app primitives.
6. Deletions and cleanup: dead Breeze components, `Welcome.vue`, `AuthenticatedLayout.vue`,
   `.sx-*` classes; remove unused devDeps; final verification pass.

## 11. Left to the builder

- Exact Uiverse snippets for each auth element, chosen at implementation time against the
  §7.10 rules.
- Naming of variant props on rebuilt `StatCard`/`Badge`/`EmptyState`, following the sibling
  conventions already in `Components/Ui/`.
- Whether `Pipelines/Show`'s flow diagram keeps its current horizontal-step layout or moves
  to `Tabs` — whichever reads better once built.
- Loading states: `Skeleton` shapes per page, matched to each panel's real layout.
- Minor spacing and optical-alignment judgement calls while pages are rebuilt.
- Commit messages and whether phases 4–5 split further.
