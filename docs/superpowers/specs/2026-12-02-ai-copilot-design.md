# AI Copilot — Design (2026-12-02)

## Intent & Why
Syntexis punya banyak data workspace (Connections, Pipelines, Datasets, Metrics,
Alerts, Pipeline Runs) tapi pengguna harus membaca halaman satu per satu untuk
memahaminya. AI Copilot memberi satu tempat untuk **bertanya** (chat),
**memahami** (analysis), dan **menggali** data lewat **tools** read-only. API key
AI dimasukkan sendiri oleh pengguna di **settingan app** (halaman Admin), bukan
di `.env` — supaya tiap workspace mengelola kuncinya sendiri.

## Goals
- Chat streaming dengan AI yang bisa memanggil tool read-only untuk mengambil
  data workspace (function calling).
- Analisis satu-tembakan: merangkum metrik, tren run, dan alert jadi narasi.
- Konfigurasi AI (provider/base URL/model/API key/enable) di halaman Admin,
  hanya untuk admin, dengan tombol **Test connection**.
- API key dienkripsi saat disimpan dan **tidak pernah** dikirim ke frontend.
- Tanpa dependency Composer/JS baru — pakai `Http` facade Laravel bawaan.

## Non-goals
- Tidak membuat/mengubah data (tools read-only saja).
- Tidak menyimpan riwayat percakapan di DB v1 (transkrip disimpan di klien,
  dikirim ulang tiap request).
- Tidak memakai SDK vendor spesifik; hanya protokol OpenAI-compatible.
- Tidak fine-tuning/training.

## Anti-goals
- Jangan pernah mengekspos `api_key` ke payload Inertia/frontend.
- Jangan pernah memberi AI kemampuan menulis/menghapus data.
- Jangan menaruh key di kolom `organizations.settings` (kolom itu di-share ke
  frontend via `HandleInertiaRequests`).

## Constraints
- Laravel 13, PHP 8.3+, Inertia + Vue 3, Tailwind. Ikuti pola controller/
  request/model yang sudah ada.
- `Organization.settings` di-share penuh ke klien → key harus di tempat lain.
- Halaman Admin saat ini tidak dibatasi peran; simpan setting AI harus dibatasi
  ke `role === 'admin'`.

## Approaches
1. **A (dipilih) — OpenAI-compatible + tool-calling + streaming.** `AiService`
   membaca config dari tabel `ai_settings` (org-scoped), memanggil endpoint
   `/chat/completions` dengan `stream=true` dan `tools`. Loop: jika ada
   `tool_calls`, jalankan tool lokal (query DB read-only), kirim hasil, lanjut;
   sampai model memberi jawaban akhir. Trade-off: paling lengkap & fleksibel
   (OpenAI, OpenRouter, Groq, Ollama lokal, dll), sedikit lebih banyak kode.
2. **B — Chat ringan tanpa tool.** Snapshot konteks sebagai system prompt, tanpa
   function calling. Lebih cepat, tapi AI tak bisa menggali data sendiri —
   kurang memenuhi "tools".
3. **C — Agentic penuh (queue + persistensi + banyak tool).** Paling robust,
   tapi overkill dan paling lama.

## How it gets built (keputusan)
### Penyimpanan konfigurasi
- Migrasi baru `ai_settings`: `organization_id`, `provider`, `base_url`,
  `model`, `api_key` (text, terenkripsi), `is_enabled` (bool), timestamps.
- Model `AiSetting` dengan cast `'api_key' => 'encrypted'`, relasi
  `BelongsToOrganization`. `current()` untuk org aktif.
- Karena `encrypted` cast, nilai di DB aman; payload Inertia tidak menyertakan
  model ini.

### Backend
- `app/Services/Ai/AiService.php` — klien OpenAI-compatible via `Http`:
  `chat(array $messages, bool $stream)` + loop tool-calling; `analyze()`;
  `testConnection()`. Melempar `AiException` bila belum dikonfigurasi.
- `app/Services/Ai/ToolRegistry.php` + tool read-only (skema JSON + execute):
  `get_metrics`, `get_alerts`, `get_datasets`, `get_pipeline_runs`.
  Semua di-scope ke `Organization::currentId()`.
- `app/Http/Controllers/AiController.php`:
  - `update(Request)` — validasi & simpan `AiSetting` (admin-only).
  - `test()` — cek koneksi (admin-only).
  - `chat(Request)` — SSE stream jawaban.
  - `analyze(Request)` — JSON hasil analisis.
- Request: `UpdateAiSettingsRequest`, `AiChatRequest` (validasi transkrip).
- Routes di `web.php` dalam grup `auth,verified`; `ai.*`.
- Nav: tambah item **AI Copilot** (`ai.index`, icon `sparkles`) di
  `HandleInertiaRequests::navigation()`; tambah icon `sparkles` di `Icon.vue`.

### Frontend
- `resources/js/Pages/Ai/Index.vue` — layout chat (daftar pesan + input),
  baca stream via `fetch` + `ReadableStream`, tombol **Analyze** memanggil
  `ai.analyze` dan menampilkan panel narasi. State "belum dikonfigurasi" →
  tautan ke Admin.
- `Admin/Index.vue` — kartu **AI configuration**: provider, base URL, model,
  API key (password), toggle enable, tombol **Test connection**; hanya admin.

### Streaming
- `chat` mengembalikan `StreamedResponse` `text/event-stream`. Loop tool-call
  memakai `stream=true`, akumulasi delta `tool_calls`, eksekusi tool saat selesai,
  lalu lanjut stream berikutnya; konten akhir di-emit sebagai event `token`,
  ditutup `done`.

## Left to builder
- Nama & jumlah tool boleh ditambah bila perlu (tetap read-only).
- Detail UI/UX chat (avatar, timestamp, markdown) mengikuti komponen `Ui/*`
  yang ada.
- Bila streaming dengan tool terlalu rapuh di provider tertentu, fallback ke
  non-stream untuk langkah tool dan stream hanya jawaban akhir — tetap tanpa
  mengubah kontrak endpoint.

## Testing
- Feature: simpan setting (admin-only, key terenkripsi & tak bocor ke payload),
  test connection (`Http::fake`), chat tanpa key → diarahkan/ error,
  chat dengan `Http::fake` mengembalikan jawaban, eksekusi tool read-only.
- Jalankan `php artisan test --compact` + `vendor/bin/pint --dirty --format agent`.