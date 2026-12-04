# Connection File Upload — Design

Date: 2026-12-04
Branch: `v0.1`
Scope: file upload for the existing `csv_upload` connector only. No new connector types, no ingestion behaviour changes.

## 1. Intent

The `csv_upload` connector currently asks the user to type a "Storage path" and nothing verifies the file exists, parses, or has usable columns. That is the one connector type where the platform can do the work for the user: they drop a CSV, we store it, parse it, and show them the schema before they wire a pipeline to it.

Success: on Connections → Create with "CSV / Excel Upload" selected, the user drags a file onto a dropzone, sees `orders.csv · 412 rows · id, sku, total`, submits, and the resulting connection ingests from that file. On Edit they can replace or remove it.

## 2. Goals, non-goals, anti-goals

### Goals
- Drag-and-drop plus click-to-browse plus keyboard activation, in Create and Edit.
- Upload is immediate (on drop/select), returns parsed metadata, and is previewed before submit.
- Files are tenant-isolated and unreachable by path traversal.
- Clear rejection for oversized, empty, binary, or header-less files.
- Orphaned uploads are cleaned up automatically.

### Non-goals
- No Excel/xlsx parsing (the catalog label says "CSV / Excel" but only CSV is supported today; this change keeps that and the label is corrected).
- No chunked/resumable uploads, no progress bar for large files (10 MB cap makes it moot).
- No multi-file or multi-sheet support.
- No preview of row *values* (columns and count only).
- No change to `CsvFileConnector`'s extraction logic or to pipeline behaviour.

### Anti-goals — failure if
- A file uploaded by org A is readable by org B.
- A stored path can be manipulated into reading outside the org's upload directory.
- A dropped file leaves the connection in a state that throws at pipeline run time with no earlier warning.
- Uploading is required: an existing connection with a path set outside the dropzone must keep working.

## 3. Constraints found in the existing code

1. `ConnectorCatalog` defines `csv_upload` with one field: `path` (text, placeholder `uploads/orders.csv`).
2. `CsvFileConnector::resolvePath()` accepts an absolute OS path, else resolves relative to `Storage::disk('local')` → `storage/app/private` (verified: `config/filesystems.php` `local.root = storage_path('app/private')`).
3. `Connection.config` is a JSON column; `path` already lives there and pipelines read `source.path ?? config.path`.
4. `StoreConnectionRequest` validates only `name`, `type`, `status`, `config`, `config.endpoint` — no file rules.
5. `ConnectionController` has `store`/`update` only; there is no upload endpoint yet.
6. `PlanService::assertCanAdd('connections')` gates creation (commit `b7e95b1` era); uploads must not bypass it — an upload alone does not create a connection.
7. Retention/cleanup precedent: `billing:reconcile` and `notifications:digest` are scheduled in `routes/console.php`.
8. The Connections form is `Connections/Create.vue` / `Edit.vue`, using registry `Input`, `Label`, `Select`, `Card` and the Ledger token layer.

## 4. Approaches considered

### A. Upload as part of the Create request (`forceFormData`)
One request; nothing to clean up. **Traded away:** no schema preview until after the connection exists, so the feature cannot deliver the "infer schema automatically" promise the catalog makes. **Ruled out** by the user's choice of B.

### B. Immediate upload with parsed preview, path carried on submit ✅ chosen
Dropping a file POSTs it to a dedicated endpoint; the server validates, stores under the org's directory, parses the header, and returns `{ path, name, rows, columns, size }`. Submit carries only the path. Costs an orphan-cleanup mechanism in exchange for a real preview.

### C. Client-side parsing only (PapaParse in the browser), no upload endpoint
No server round trip, instant preview. **Ruled out:** the browser cannot write the file where the ingestion job reads it, so the file still has to be uploaded — it would mean two mechanisms doing one job, and client-parsed metadata would be untrusted anyway.

## 5. Decisions

| # | Decision | Reason |
|---|---|---|
| a | Storage location: `organizations/{organization_id}/uploads/{random}.csv` on the `local` disk (`storage/app/private`) | Tenant isolation by directory; the random name prevents guessing and neutralises traversal via the stored value |
| b | Original filename kept in `config.original_name` (display only), never used for the stored path | Users see their own filename; the filesystem never sees user input |
| c | Dedicated endpoint `POST connections/uploads` (auth, no admin requirement) returning JSON metadata | Keeps upload separate from connection creation so previews are possible (approach B) |
| d | Accept `.csv` and `.txt`; max 10 MB (`10240` KB); require a parseable header row with ≥1 named column and ≥1 data row | Anything else cannot produce a dataset |
| e | Header-only CSV is rejected with a specific message ("no data rows") rather than silently accepted | A connection that ingests zero rows is a trap |
| f | Delete endpoint `DELETE connections/uploads` for "Remove", deleting only files inside the caller's own org directory | Prevents using Remove as an arbitrary-file-delete primitive |
| g | Orphan cleanup: scheduled daily command `uploads:prune` deletes files under any org `uploads/` directory older than 24h that no `connections.config.path` references | Bounded disk growth; 24h gives a user time to finish a slow form |
| h | `csv_upload`'s catalog field for `path` becomes `type: 'file'` so the form renders a dropzone for it; the connector's path handling is untouched | One rendering change, no ingestion risk; raw paths still work for cron-dropped files |
| i | Label corrected from "CSV / Excel Upload" to "CSV Upload" | It never parsed Excel; better a smaller honest claim |
| j | No new npm dependency; the dropzone is a small local component using native drag events | Avoids pulling a file-upload library for one control |

## 6. Dependencies

**None added.** Laravel's `UploadedFile`, `Storage`, and validation rules cover the server side; the client uses native `dragover`/`drop`/`input[type=file]`.

## 7. Design

### 7.1 Upload endpoint

`POST /connections/uploads` (name `connections.uploads.store`), `auth` middleware, multipart body with `file`.

Behaviour:
1. Validate `file`: required, file, `mimes:csv,txt`, `max:10240`.
2. Store via `$request->file('file')->store("organizations/{$orgId}/uploads", 'local')` — hashed name by default from `store()`.
3. Parse with `League\Csv`-free plain `fgetcsv` (same technique as `CsvFileConnector`): read header, count data rows (streaming, up to the whole file), collect column names.
4. Reject when there is no header, no columns, or no data rows (delete the stored file first, return 422 with the reason).
5. Return `{ path, original_name, rows, columns, size }`.

Failures return 422 with a single human message; the client shows it under the dropzone.

### 7.2 Delete endpoint

`DELETE /connections/uploads` (name `connections.uploads.destroy`), body `{ path }`.

Guards, in order: the path must start with `organizations/{currentOrgId}/uploads/`; `Storage::disk('local')->exists($path)`; then delete. Anything else returns 204 without deleting (no information leak about other orgs' files). Used by "Remove" in Edit.

### 7.3 Form component (`FileDropzone.vue`)

Props: `modelValue` (the stored path or `''`), `initial` (for Edit: `{ path, original_name, rows }` when already set).

Local state machine: `idle → uploading → ready | error`.

- **Idle:** dashed-border panel, "Drop a CSV here or browse", hidden `input[type=file]`, panel is a `<button>` so keyboard Enter/Space opens the picker, `aria-describedby` points at the constraints line.
- **Drag:** `dragover` adds an accent border (no layout shift); `dragleave`/`drop` clear it. Drop handler takes `event.dataTransfer.files[0]`.
- **Uploading:** spinner + "Reading file…"; the dropzone refuses further drops while in flight.
- **Ready:** file chip — name, `rows.toLocaleString()` rows, size, and the column list as `text-[11px]` chips (first 8 then "+N more"). Buttons: Replace (reopens picker), Remove (calls delete, resets to idle).
- **Error:** destructive-tinted panel with the server message and a Retry affordance.
- `modelValue` is emitted as the stored `path` on success and `''` on remove, so the existing `form.config.path` binding works unchanged.

Accessibility: visible focus ring via the token layer, drop target is not the only affordance, errors announced via `role="alert"`.

### 7.4 Wiring into the forms

- `Connections/Create.vue` and `Edit.vue`: when the selected connector's field has `type === 'file'`, render `FileDropzone` instead of `Input`; keep the same `form.config[field.key]` binding.
- Submit already sends `config` as JSON; no `forceFormData` needed since the file went up in its own request.
- Edit shows `initial` from `connection.config.original_name` / `path`; rows are re-derived lazily (not stored) — showing the name and path is enough until replaced.

### 7.5 Catalog change

`csv_upload.fields[0]` becomes `['key' => 'path', 'label' => 'Data file', 'type' => 'file']`; label of the connector becomes "CSV Upload".

### 7.6 Cleanup command

`uploads:prune` — for every `organizations/*/uploads/` directory: list files older than 24h, collect the set of paths referenced by any `connections.config->path`, delete the rest, report a count. Scheduled daily at 04:00 in `routes/console.php`.

### 7.7 Testing

- Upload happy path: stores under the caller's org directory, returns columns/rows matching the fixture, `config.path` round-trips into a created connection.
- Upload rejects: oversized file, `.exe`, empty file, header-only CSV, headerless CSV.
- Tenant isolation: org A cannot delete org B's path (204, file intact), and cannot read it via any endpoint.
- Traversal: a `path` of `../../.env` (and an absolute path) is refused by the delete endpoint.
- Prune: an unreferenced upload older than 24h is deleted; a referenced one is kept; a fresh unreferenced one is kept.
- Form contract: `csv_upload` field renders as `type: 'file'` in the catalog props (server-side assertion of the prop shape).

## 8. Risks

- **Disk growth** if prune regresses — mitigated by the prune test and a daily schedule.
- **Large-file parse cost** on the upload request — capped at 10 MB; parsing is streaming, not row-by-row model work.
- **`store()` hashing changes the filename** — mitigated by keeping `original_name` for display; nothing depends on the stored basename.
- **Existing connections with a raw `path`** keep working: the dropzone is only a rendering of that field, and Edit shows the current path even when it is not under `uploads/` (Remove is disabled for such paths rather than failing).

## 9. Left to the builder

- Exact copy for the dropzone states and error messages.
- Whether the column chips truncate at 8 or another number.
- The spinner implementation (CSS only, no dependency).
- Whether Create shows a skeleton while the upload metadata resolves (not required).
- Prune command's output verbosity.

## 10. Rulings on the builder's questions

Settled by the author; recorded here so the plan can be written straight from it.

**1. Submit-time trust boundary for `config.path` — in scope, org-prefix rule.**
The builder is right that without this the isolation claim is false. `StoreConnectionRequest` gains a rule for `csv_upload` connections: `config.path`, when present and non-empty, must either be empty, or be one of
  - a path inside `organizations/{current org id}/uploads/` (the upload case), or
  - a path that the submitted connection already had (preserved on edit, so legacy raw-path connections keep working), or
  - an absolute OS path **only** when the platform explicitly permits it (default: not permitted).
Anything else fails validation with "That file does not belong to this workspace." The absolute-path branch is disabled because `CsvFileConnector` accepting arbitrary OS paths is the traversal hole; cron-dropped files can still be placed under the org's uploads directory. `pipeline.config.source.path` gets the same treatment: it must share the connection's org-uploads prefix (or be empty). This narrows "raw paths keep working" to "paths inside your own workspace", which is the honest version of the guarantee — recorded as a deliberate behavioural change, not a regression.

**2. Prune references — connection config AND pipeline source paths.**
`uploads:prune` collects referenced paths from both `connections.config->path` and every `pipelines.config->source->path`, walking the JSON in PHP (sqlite-friendly). Otherwise a pipeline pinning `source.path` loses its file.

**3. Remove/Replace on Edit — deferred to Save.**
The dropzone never deletes on Edit. Remove clears `form.config.path` (and `original_name`) and marks the file as pending-deletion; `update` performs the delete after a successful save, so cancelling leaves the connection and its file intact. On Create, Remove simply clears the field (the orphan is reclaimed by prune). The delete endpoint therefore serves the "pending" and Create-orphan cases only, and never has to reason about live references.

**4. `original_name` persistence — the dropzone emits a metadata object.**
`modelValue` stays the `path` string for binding simplicity, and the component additionally emits `update:meta` with `{ path, original_name, rows, columns, size }` or `null`. Create/Edit bind both: `form.config.path` and `form.config.original_name`. `StoreConnectionRequest` allows `config.original_name` (`nullable|string|max:255`). The existing `watch(() => form.type)` reset clears both keys. (Server-side allow-listing of `original_name` is display-only; it never participates in path resolution.)

**5. Edit row count — not required.**
No third endpoint. Edit's `initial` shows `{ path, original_name }` only; rows and columns appear after a Replace. The spec's earlier `rows` in `initial` is dropped from the contract. (Re-inspecting an existing path is a code path with its own isolation surface for no user benefit here.)

**6. Throttling — in scope, cheap.**
`connections/uploads` and its delete sibling get `throttle:20,1` per user alongside `auth`. One middleware line and one test asserting a 429 after the limit; recorded because unbounded 10 MB uploads are a trivial disk-exhaustion vector even with a 24h prune.

### Revised anti-goal wording

Anti-goal 2 becomes: "A stored path can be manipulated into reading outside the workspace's upload directory — including at submit time, not only via the upload endpoint." Anti-goals 1 and 3 are unchanged. Constraint 3's "raw paths still work" is narrowed by ruling 1 to workspace-internal paths.
