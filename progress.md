# Syntexis UI Overhaul — Progress

Handoff note. Plan: `docs/superpowers/plans/2026-12-02-ui-overhaul.md`.
Spec: `docs/superpowers/specs/2026-12-02-ui-overhaul-design.md`.
Branch: `v0.1`. Last updated: 2026-12-02.

## Environment setup (do this first on the new machine)

The repo needs PHP >= 8.4.1 (Laravel 13 / Symfony 8 in `composer.lock`). A working
PHP 8.4.28 was installed via winget at:

```
C:\Users\<user>\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe
```

A minimal `php.ini` was created in that folder enabling: openssl, mbstring, fileinfo,
curl, gd, intl, sodium, zip, exif, pdo_mysql, mysqli, pdo_pgsql, pgsql, pdo_sqlite,
sqlite3. `composer install` and `php artisan test` were run with that PHP on PATH.

`.env` was created from `.env.example` and `php artisan key:generate` was run (`.env`
is gitignored). `node_modules` and `vendor/` are installed but NOT committed.

PowerShell blocks `npm.ps1`; use `npm.cmd` instead. `php` is not on PATH by default —
prepend the PHP 8.4 folder to `$env:Path` for each shell.

## Gates (run at every task boundary)

- GATE-A: `npm.cmd run build` — expect `✓ built in`, no unresolved imports.
- GATE-B: `php artisan test --compact` — currently **53 tests / 193 assertions, all green**.
- GATE-C: `php vendor/bin/pint --dirty --format agent` — only when PHP files changed.
- Do NOT run GATE-A and GATE-B in parallel: the build wipes `public/build` and the
  tests need the Vite manifest, causing a spurious 500.

## Completed tasks (committed)

- Task 1 `cc87f14` Migrate Tailwind 3.4 to v4 via the Vite plugin
- Task 2 `3243cd0` Add shadcn-vue primitives and the Ledger token layer
- Task 3 `7a803ba` Restore dark theme before first paint
- Task 4 `2801a37` Rebuild shared presentational components on Ledger tokens
- Task 5 `5475581` Rebuild AppShell on shadcn-vue primitives
- Task 6 `c7a44ba` Convert Dashboard, Insights and Admin to Ledger
- Task 7 `341a25f` Convert Connections pages to Ledger

## In progress — Task 8 (Datasets + Pipelines)

Done: `Datasets/Index.vue` rewritten (Table + inline text pagination + EmptyState).
NOT yet done in Task 8:
- `Datasets/Show.vue` (still uses old `.sx-*` + `<Badge label tone>` API)
- `Pipelines/Index.vue`, `Pipelines/Create.vue`, `Pipelines/Show.vue`, `Pipelines/Edit.vue`
Then run GATE-A + GATE-B and commit Task 8 with message
`Convert Datasets and Pipelines pages to Ledger` + the required trailer.

## Remaining tasks

- Task 9: Auth showpiece — create `resources/css/uiverse.css` (scoped `[data-uiverse]`),
  rewrite `GuestLayout.vue` + 6 `Pages/Auth/*`. Quarantine rule is non-negotiable.
- Task 10: Profile pages (`Edit.vue` + 3 partials) off Breeze components.
- Task 11: Deletions (Breeze set, `Welcome.vue`, `AuthenticatedLayout.vue`, `.sx-*`
  block in `app.css`) + final verification.

## Key decisions / deviations from plan (important)

- `sonner-vue` does not exist on npm; installed **`vue-sonner`** instead (what the
  shadcn-vue `sonner` registry component imports).
- shadcn-vue CLI (2.9.0) generates components importing from **`@lucide/vue`** and a
  bare **`cn`**. Added a `cn` resolve alias -> `resources/js/lib/utils.js` in
  `vite.config.js` and `jsconfig.json`. Installed `@lucide/vue` (1.86.0) and removed
  the deprecated `lucide-vue-next`. `Icon.vue` imports from `@lucide/vue`.
- Registry components live under `resources/js/Components/Ui/<name>/` with `index.js`
  barrels. Import like `import { Button } from '@/Components/Ui/button'`.
- `Badge`/`Pagination` legacy files were deleted in Task 2; pages now use registry
  `Badge` (variant + custom tone classes, leading dot span) and inline text pagination
  built from Laravel `links` (replaces the old `v-html` paginator).
- `.kilo/` was added to `.gitignore` (embedded superpowers repo must not be committed).
- StatCard/metric icon tints use `color-mix(in srgb, <color> 12%, transparent)` so
  token/variable colors work (the old `${color}14` hex-alpha trick does not).

## Manual checks still owed (no headless browser available)

- Review Focus 4 (Task 5): command palette, dropdowns, focus return across
  `router.visit`; Escape/outside-click; 375px no horizontal scroll.
- Task 6/7/8 visual passes in both themes at 375px.
- Task 9 Review Focus 5 (uiverse import scope + no leak into app).