# Connection File Upload Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give the `csv_upload` connector a real drag-and-drop file input that uploads immediately, validates and parses the file, previews its schema, and stores it safely inside the workspace.

**Architecture:** A dedicated upload endpoint stores the file under `organizations/{org}/uploads/` on the private disk and returns parsed metadata; a dropzone component previews it and emits both path and metadata into the existing `config` payload. Path trust is enforced at submit time, not only at upload, and a scheduled prune reclaims orphaned files.

**Tech Stack:** Laravel 13, `UploadedFile`/`Storage`, Inertia v2 + Vue 3.5, native drag events (no new dependency), PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-04-connection-file-upload-design.md` — read §10 (rulings) with §7; the rulings override §7 where they differ.

## Global Constraints

- **No new dependency** — no composer or npm additions. Drag/drop is native, parsing is `fgetcsv`.
- Uploads live at `organizations/{organization_id}/uploads/{hashed}.csv` on the `local` disk (`storage/app/private`), never elsewhere.
- Accept `.csv`/`.txt`, max `10240` KB, require a header row with ≥1 named column and ≥1 data row.
- **Trust boundary at submit (ruling 1):** `config.path` for `csv_upload` must be empty, inside `organizations/{current org}/uploads/`, or unchanged from what the record already had. Absolute OS paths are rejected. `pipeline.config.source.path` follows the same rule.
- **Remove on Edit is deferred (ruling 3):** never delete on click; clear the field and delete after a successful save.
- **`original_name` is display-only (ruling 4):** allowed through validation, never used to resolve a path.
- **No row count on Edit (ruling 5):** Edit shows name + path; rows appear after Replace.
- **Throttle (ruling 6):** `throttle:20,1` on both upload endpoints.
- Prune counts references from connections **and** pipeline `source.path` (ruling 2).
- Connector label becomes "CSV Upload"; its `path` field becomes `type: 'file'`. `CsvFileConnector` logic is not modified.
- GATE-A: `npm.cmd run build` → `✓ built in`. GATE-B: `php artisan test --compact` → all green (92 baseline + new). GATE-C: `php vendor/bin/pint --dirty --format agent` when PHP changed.
- Every commit ends with `Co-authored-by: CommandCodeBot <noreply@commandcode.ai>` via HEREDOC.
- PHP: prepend `C:\Users\Dino\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe` to PATH; use `npm.cmd`; never run GATE-A and GATE-B concurrently.

## Review Focus

1. **Org A submitting org B's upload path directly to `POST /connections`** — must fail validation, not silently connect. Pinned by Task 2 Step 1.
2. **A file only referenced by a pipeline's `source.path`** — prune must not delete it. Pinned by Task 3 Step 1.
3. **Clicking Remove on Edit then Cancel** — the saved connection must still point at an existing file. Pinned by Task 4 Step 1.
4. **A CSV whose header parses but has zero data rows** — must be rejected at upload with a specific message. Pinned by Task 1 Step 1.
5. **A 25th upload in a minute** — must 429 rather than stream bytes. Pinned by Task 1 Step 1 (throttle assertion).

---

### Task 1: Upload and delete endpoints

**Files:**
- Create: `app/Http/Controllers/ConnectionUploadController.php`, `app/Services/Ingestion/CsvInspector.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/ConnectionUploadTest.php`

**Interfaces:**
- Produces: `POST connections/uploads` (name `connections.uploads.store`, `auth` + `throttle:20,1`) → JSON `{ path: string, original_name: string, rows: int, columns: string[], size: int }`; `DELETE connections/uploads` (name `connections.uploads.destroy`, same middleware) with body `{ path }` → 204 on deletion, 204 on any refused path (no information leak). `CsvInspector::inspect(string $absolutePath): array` → `['rows' => int, 'columns' => string[]]`, throwing `IngestionException` when the file has no header, no named columns, or no data rows.
- Consumes: `Storage::disk('local')`, `Organization::currentId()`.

- [ ] **Step 1: Write failing tests** in `tests/Feature/ConnectionUploadTest.php` (`RefreshDatabase`, `Storage::fake('local')`): (a) uploading a 3-row CSV with header `id,sku,total` returns 200 with `rows: 3`, `columns: ['id','sku','total']`, a path starting `organizations/{org}/uploads/`, and the file exists on the fake disk; (b) a header-only CSV returns 422 with a message containing "no data rows"; (c) a file without a header (single row) returns 422; (d) a `.exe` upload returns 422; (e) an 11 MB file returns 422; (f) DELETE with the returned path → 204 and the file is gone; (g) DELETE with `../../.env` → 204 but no file deleted and no exception; (h) DELETE with another org's `organizations/{other}/uploads/x.csv` → 204 and that file still exists; (i) the 21st request in the window returns 429.
- [ ] **Step 2: Run.** `php artisan test --filter=ConnectionUploadTest`. Expected: FAIL (route/controller missing).
- [ ] **Step 3: Implement.** `ConnectionUploadController@store`: validate `file` (`required|file|mimes:csv,txt|max:10240`), `store("organizations/{$orgId}/uploads", 'local')`, run `CsvInspector::inspect(Storage::disk('local')->path($stored))`, and on inspection failure delete the stored file and return 422 with the reason. `destroy`: guard order — `str_starts_with($path, "organizations/{$orgId}/uploads/")`, then `Storage::disk('local')->exists($path)`; delete only when both hold; always 204. `CsvInspector` streams with `fgetcsv`, strips a BOM from the first header cell, trims names, drops empty names, and throws `IngestionException` with the exact messages the tests assert.
- [ ] **Step 4: Run.** Expected: PASS. GATE-B, GATE-C.
- [ ] **Step 5: Commit** `Add connection file upload endpoints`.

### Task 2: Submit-time path trust

**Files:**
- Modify: `app/Http/Requests/StoreConnectionRequest.php`, `app/Http/Requests/StorePipelineRequest.php`
- Test: `tests/Feature/ConnectionPathTrustTest.php`

**Interfaces:**
- Consumes: Task 1's org-prefix convention.
- Produces: `csv_upload` connections reject a `config.path` outside the org's uploads directory unless it matches the persisted value; `pipeline.config.source.path` obeys the same prefix rule.

- [ ] **Step 1: Write failing tests**: (a) `POST /connections` as org A with `config.path = organizations/{B}/uploads/x.csv` → 422 with an error on `config.path`, no connection created; (b) with `organizations/{A}/uploads/real.csv` (file present) → 302 and the connection is created; (c) with `C:\Windows\win.ini` → 422; (d) editing an existing connection that already has a legacy path outside uploads, leaving `config.path` untouched → 302 (grandfathered); (e) `POST /pipelines` with `source.path` pointing at another org → 422.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** In `StoreConnectionRequest::rules()` add `config.path` (`nullable|string|max:1000`) plus a `withValidator`/`after` closure implementing ruling 1 (empty, or org-prefixed, or equal to `$this->route('connection')?->config['path']`); add `config.original_name` (`nullable|string|max:255`). In `StorePipelineRequest`, add the same prefix check for `source.path`, resolved against the selected connection's org. Messages: "That file does not belong to this workspace."
- [ ] **Step 4: Run.** Expected: PASS. GATE-B (the existing `IngestionTest`/`PlanLimitTest` fixtures must still pass — adjust only if they use out-of-prefix paths), GATE-C.
- [ ] **Step 5: Commit** `Enforce workspace-owned file paths at submit`.

### Task 3: Prune command

**Files:**
- Create: `app/Console/Commands/PruneUploads.php`, `routes/console.php` (schedule)
- Test: `tests/Feature/PruneUploadsTest.php`

**Interfaces:**
- Consumes: `connections.config->path`, `pipelines.config->source->path`.
- Produces: `uploads:prune` deleting unreferenced files older than 24h under any `organizations/*/uploads/` directory; reports the count.

- [ ] **Step 1: Write failing tests** (`Storage::fake('local')`): (a) an unreferenced file with `touch`ed 25h-old mtime is deleted; (b) a file referenced by `connections.config.path` survives; (c) a file referenced only by `pipelines.config.source.path` survives; (d) a fresh unreferenced file survives.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** per Interfaces, walking pipeline `config` JSON in PHP, comparing stored paths to the referenced set, and using `Storage::disk('local')->lastModified()`. Schedule `->dailyAt('04:00')` in `routes/console.php`.
- [ ] **Step 4: Run.** Expected: PASS. GATE-B, GATE-C.
- [ ] **Step 5: Commit** `Prune orphaned connection uploads`.

### Task 4: Deferred removal on save

**Files:**
- Modify: `app/Http/Controllers/ConnectionController.php` (`update`)
- Test: `tests/Feature/ConnectionUploadRemovalTest.php`

**Interfaces:**
- Consumes: Task 1's delete endpoint; the `uploads/{hash}` path shape.
- Produces: on `update`, when the previously stored `config.path` differed from the submitted one and started with the org uploads prefix, that old file is deleted **after** the update succeeds; an unchanged path is untouched; a legacy out-of-prefix path is never deleted.

- [ ] **Step 1: Write failing tests**: (a) update with a new path deletes the old file and keeps the new one; (b) update leaving the path unchanged deletes nothing; (c) a cancelled edit (no request) leaves the file — modelled by asserting the file still exists after a GET of the edit page; (d) a legacy absolute path is not deleted when replaced.
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** in `update`: capture `$previousPath` before `$connection->update($data)`, and after success delete `$previousPath` when it differs from the new value and passes the org-prefix guard.
- [ ] **Step 4: Run.** Expected: PASS. GATE-B, GATE-C.
- [ ] **Step 5: Commit** `Delete a replaced upload only after a successful save`.

### Task 5: Dropzone component

**Files:**
- Create: `resources/js/Components/Ui/FileDropzone.vue`
- Test: GATE-A (no JS runner exists; behaviour is asserted server-side in Task 6)

**Interfaces:**
- Consumes: `POST connections/uploads`, `DELETE connections/uploads` (Task 1).
- Produces: props `modelValue: String`, `meta: Object|null`, `accept: String = '.csv,.txt'`, `maxKb: Number = 10240`, `initial: Object|null`; emits `update:modelValue` (the stored path or `''`) and `update:meta` (`{ path, original_name, rows, columns, size }` or `null`).

- [ ] **Step 1: Build the component.** State machine `idle|uploading|ready|error`. Idle: `<button>` drop panel with dashed border, hidden `input[type=file]`, `aria-describedby` pointing at the `accept`/size hint, `dragover`/`dragleave`/`drop` handlers, Enter/Space opens the picker. Uploading: disabled state + "Reading file…". Ready: filename chip, `rows.toLocaleString()` rows, size, up to 8 column chips then "+N more", Replace and Remove buttons. Error: `role="alert"` destructive panel with the server message and Retry. Send the file with `fetch` to `route('connections.uploads.store')` using the `XSRF-TOKEN` cookie value as `X-XSRF-TOKEN` (the app has no axios and no CSRF meta tag), and `FormData`. Remove emits `''`/`null`; on Edit it does **not** call the delete endpoint (ruling 3).
- [ ] **Step 2: Verify.** GATE-A. Manual: drop, browse, keyboard, oversized-file error, remove.
- [ ] **Step 3: Commit** `Add the FileDropzone component`.

### Task 6: Wire the forms and fix the catalog

**Files:**
- Modify: `app/Services/ConnectorCatalog.php`, `resources/js/Pages/Connections/Create.vue`, `Edit.vue`
- Test: `tests/Feature/ConnectorCatalogTest.php`

**Interfaces:**
- Consumes: Task 5's component and contract.
- Produces: catalog `csv_upload` label "CSV Upload" with `fields[0] = ['key' => 'path', 'label' => 'Data file', 'type' => 'file']`; Create/Edit render `FileDropzone` for `type === 'file'` fields, binding `form.config.path` to `modelValue` and `form.config.original_name` to `meta.original_name`; Edit passes `initial` from the persisted config.

- [ ] **Step 1: Write the failing test** `ConnectorCatalogTest`: the catalog props for `csv_upload` have `label === 'CSV Upload'` and `fields[0].type === 'file'` (asserted through a `GET /connections/create` Inertia response).
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement** the catalog change and the two form wirings; clear both `path` and `original_name` in the existing `watch(() => form.type)` reset.
- [ ] **Step 4: Run.** GATE-A, GATE-B. Manual: Create with a real CSV → preview shows columns → submit → connection saves and a pipeline run reads the file.
- [ ] **Step 5: Commit** `Render csv_upload as a dropzone in the connection forms`.

---

## Self-review notes

- **Spec coverage:** §7.1→T1, §7.2→T1, §7.3→T5, §7.4→T6, §7.5→T6, §7.6→T3, §7.7→tests across T1–T6; rulings 1–6 → T2, T3, T4, T6, T6 (no third endpoint), T1 respectively.
- **Behavioural change flagged:** ruling 1 rejects absolute OS paths that used to work; that is deliberate and is called out in the spec's revised constraint 3.
- **No JS test runner** is installed or approved, so the component's behaviour is verified by build plus manual checks; every server-side contract it depends on is covered by PHPUnit.
- **Manual browser checks** (drag/drop, keyboard, 375px) remain owed in this environment — recorded in the ledger, not faked.
