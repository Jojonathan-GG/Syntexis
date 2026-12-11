# Data Directives — Design (2026-12-11)

## Intent & Why

Datasets di Syntexis sudah menghasilkan angka (dashboard, metrik, chart), tapi
tidak pernah memberi tahu **apa yang harus dilakukan**. User meminta fitur yang
mengubah data jadi arahan bisnis konkret — misalnya "beri diskon di segmen ini",
"kurangi stok produk itu", "gencarkan marketing di sana" — dan melayani **dua
audiens sekaligus**:

- **Operator** yang hari ini memutuskan sesuatu untuk satu produk/region/segmen.
  Butuh: segmen spesifik, angka pendukung, dan status (baru / dismissed / done).
- **Manajer** yang tiap minggu menyapu ringkasan. Butuh: 3 arahan teratas, bukan
  daftar panjang.

Keduanya berasal dari satu perhitungan yang sama; hanya presentasinya berbeda.

Permintaan tambahan: **agen harus memakai A2UI untuk memvisualisasikan datanya**,
jadi bukti (evidence) di balik tiap arahan dirender lewat katalog A2UI yang sudah
ada (`SurfaceView`, `QueryRegistry`), bukan teks mentah atau chart sekali pakai.

## Goals

- Menghasilkan arahan per dataset dari data yang benar-benar di-ingest, dengan
  angka yang bisa ditelusuri (bukan karangan model).
- Tiap arahan membawa: aksi (`discount`/`inventory`/`marketing`/`pricing`/
  `risk`/`focus`), prioritas, segmen, bukti angka, ukuran sampel, dan satu
  fragmen A2UI yang bisa dirender.
- Dua tampilan: kartu arahan di halaman dataset (operator, dengan lifecycle) dan
  strip "hari ini" + weekly digest (manajer).
- Copilot bisa menjawab "apa yang harus kami lakukan?" dengan surface A2UI berisi
  arahan dan datanya, memakai jalur surface yang sudah ada (`AiToolResult`).
- Tetap berfungsi tanpa AI key: analisis deterministik selalu jalan, AI hanya
  memperhalus kalimat. Kalau AI gagal/kena cap, arahan tetap muncul dengan copy
  template.

## Non-goals

- Tidak menulis balik ke sistem sumber (tidak ada auto-disount, auto-reorder).
- Tidak mempartisi/mengganti dashboard atau katalog A2UI; memakai apa adanya.
- Tidak menyimpan riwayat versi arahan (hanya kondisi terkini + status).
- Tidak ada panggilan LLM saat render halaman.

## Anti-goals

- Jangan pernah menampilkan angka yang tidak dihitung analyzer. AI hanya boleh
  menulis ulang kalimat.
- Jangan menampilkan arahan tanpa bukti dan ukuran sampel.
- Jangan mengarang arahan saat kolom tidak dikenali (dataset `{id, amount,
  status}` tidak boleh menghasilkan "kurangi stok"). Empty state harus jujur.
- Jangan membangkitkan kembali arahan yang sudah `dismissed`/`done`.
- Jangan memakai key/nilai kolom yang tidak ada di schema dataset.

## Constraints

- Laravel + Inertia + Vue 3 + Tailwind, PHP 8.5. Tanpa dependency baru.
- Semua model org-owned memakai `BelongsToOrganization` (global scope + stamp).
- `QuerySpec` kini menormalkan parameter lewat `QueryContract`; parameter baru
  wajib dideklarasikan di sana (ada test yang menjaga registry ↔ contract).
- Query agregat membaca sampel 1000 record terbaru (`RecordAggregator`), jadi
  arahan menyebut ukuran sampel, bukan total dataset.
- AI lewat `AiProviderResolver` (BYOK → managed + cap harian), dicatat di
  `AiUsageLog` (`kind = 'directives'`).

## Approaches

1. **A (dipilih) — Directive engine deterministik, AI hanya phrasing.**
   `ColumnProfiler` mendeteksi peran kolom (measure/time/dimension), lalu
   sekumpulan check tetap menghitung arahan dari baris teragregasi. AI (opsional)
   menulis ulang judul/ringkasan; angka tetap milik analyzer.
   Trade-off: harus mendefinisikan check set + deteksi peran kolom, jadi pada
   data asing hasilnya sedikit tapi bisa dipertanggungjawabkan.
2. **B — model menghasilkan arahan langsung dari profil + sampel baris.**
   Kode jauh lebih sedikit, prosa terbaik. Trade-off: angka tidak terverifikasi,
   butuh provider aktif, hasil antar-run berubah, lifecycle tetap harus dibangun.
3. **C — arahan sebagai proposal curator (`DashboardProposal`) → node A2UI.**
   Satu permukaan AI saja, tapi arahan jadi milik dashboard, bukan data; tidak
   memberi daftar per segmen untuk operator dan tidak memberi ringkasan mingguan.

A juga menjawab permintaan A2UI dengan cara yang konsisten: **fragmen A2UI
disimpan sebagai tree + binding, datanya di-resolve sekali saat generation dan
disimpan bersama arahan** — pola yang sama dengan dashboard
(`dashboard_snapshots`), bukan screenshot hasil render dan bukan agregasi saat
page load.

## How it gets built (keputusan)

### Penyimpanan

Migrasi `directives`: `organization_id`, `dataset_id`, `key` (sha1
`dataset|check|segment`), `check` (nama check), `action` (enum kata kerja),
`priority` (high/medium/low), `title`, `summary` (kalimat jadi), `segment`
(opsional, mis. `region=EMEA`), `evidence` (json angka), `sample_size`,
`surface` (json fragmen A2UI), `surface_data` (json data hasil resolve),
`status` (`new`/`dismissed`/`done`), `source` (`rules`/`ai`), `computed_at`,
`ai_phrased_at`, timestamps. Unique `(dataset_id, key)`.
Model `Directive` + factory, `BelongsToOrganization`, `dataset()` relasi.

Regenerate bersifat upsert per `key`: baris `new` di-update, baris
`dismissed`/`done` dipertahankan statusnya dan **angkanya dibekukan** (itu
catatan keputusan yang sudah diambil, diberi label "as of <tanggal>"), dan
baris `new` yang check-nya tidak lagi terpicu dihapus agar daftar tetap jujur.

### Analyzer

`App\Services\Directives` (mengikuti pola `App\Services\Dashboard`):

- `ColumnRoles` — deteksi peran dari `ColumnProfiler`: measure (`revenue`,
  `profit`, `cost`, `discount`, `quantity` via nama + tipe + kardinalitas),
  dimensi (string kardinalitas 2–25), kolom waktu (timestamp_like / tipe date),
  kolom status (enum kecil dengan nilai seperti canceled/refunded/failed).
  Dimensi diberi peringkat (nama bisnis dulu: product/region/channel/category/
  segment, lalu kardinalitas 2–12, lalu cakupan non-null); check hanya berjalan
  pada **maksimal 2 dimensi teratas** per dataset. Kalau tidak ada measure atau
  dimensi, analyzer mengembalikan `[]`.
- `DirectiveAnalyzer` — satu sampel 1000 record terbaru per dataset (sampel yang
  sama dengan `RecordAggregator`), agregat segmen dihitung di PHP. Check v1
  (ambang di `config/directives.php`):
  1. **Margin gap per segmen** → `pricing`: margin segmen ≤ rata-rata − X pts
     (sampel ≥ N).
  2. **Diskon tidak membayar** → `discount`: band diskon tinggi punya margin/
     profit lebih rendah dari band rendah untuk segmen yang sama.
  3. **Margin tinggi, volume rendah** → `marketing`: margin segmen di atas
     rata-rata tapi pangsa volume rendah.
  4. **Konsentrasi pendapatan** → `risk`: satu segmen > 50% pendapatan.
  5. **Volume/pendapatan turun** → `marketing`/`inventory`: periode terakhir
     turun > 20% dibanding periode sebelumnya (butuh kolom waktu).
  6. **Stok lambat** → `inventory` (proxy jujur: unit terjual per produk turun
     sementara margin tipis; tidak ada kolom stok di skema).
  7. **Mix status buruk** → `risk`: porsi status negatif di atas ambang.
  Prioritas = kombinasi besaran efek + ukuran sampel. **Maksimal 5 arahan per
  dataset dan maksimal 2 arahan per check**, sisanya dibuang sebelum phrasing
  dan sebelum surface dibangun.
- `DirectivePhraser` — satu panggilan `runForJson` untuk maksimal 5 arahan,
  meminta `{items: [{key, title, summary}]}`. Guard: hanya key milik run ini,
  panjang teks dibatasi, dan **setiap angka di teks wajib cocok dengan angka di
  evidence** (lihat aturan angka di bawah); item yang gagal guard dibuang,
  sisanya memakai template. Gagal/kosong → semua template. Dicatat di
  `AiUsageLog` (`kind = 'directives'`).
  Throttle: phrasing hanya dijalankan bila (a) set title/summary rule-generated
  berubah sejak run terakhir dataset itu, dan (b) terakhir di-phrase > 24 jam
  lalu, dan (c) pada managed AI sisa kuota harian > 5 (sisakan untuk copilot).
  Kondisi gagal → template, tanpa panggilan.

**Aturan angka untuk guard**: ambil semua token numerik di teks
(`\d+(?:[.,]\d+)?%?`), normalisasi (buang pemisah ribuan, `%` → nilai/100),
lalu token itu sah bila sama dengan salah satu angka di `evidence` dalam
relatif toleransi 0.1% pada skala apa pun (nilai, nilai×100, nilai/100).
Formatter angka yang sama dipakai kartu dan template copy, jadi teks dan
surface tidak pernah berbeda pembulatan.

### Evidence A2UI

`DirectiveSurfaceBuilder` menyusun fragmen per arahan dari katalog yang ada,
divalidasi `Validator`, disimpan di `directives.surface`, dan **datanya
di-resolve sekali saat generation lalu disimpan di `directives.surface_data`** —
sama seperti `dashboard_snapshots`: page load tidak pernah mengagregasi
`data_records` sendiri (aturan yang sudah dipakai dashboard).

```
section "EMEA"                  (title = segmen)
  metric  "Revenue total"       binding stat_aggregate {field: revenue_usd, agg: sum}
  chart   "Revenue over time"   binding time_series {x: date, y: revenue_usd, agg: sum}
  table   "Profit by region"    binding breakdown {field: region, value: net_profit_usd, agg: sum}
```

Semua node memakai **populasi yang sama** dengan analyzer: query tanpa filter
atas sampel 1000 record yang sama, dan angka segmen di kartu berasal dari baris
segmen pada `breakdown` yang sama. Tidak ada filter per segmen di v1 (menghindari
jendela sampel berbeda: 1000 baris EMEA ≠ 1000 baris dataset). Angka segmen yang
tidak bisa dilihat langsung di surface ditulis di `evidence` dan di teks kartu.

Agar tabel bisa menampilkan measure (bukan hanya hitungan record),
`breakdown` diperluas: `field` (grup) + `value` (measure opsional) + `agg`,
seperti `top_n`. Parameter baru dideklarasikan di `QueryContract` (termasuk
alias `group_by` → `field`, `value` → measure) dan dijaga test kontrak.
Surface divalidasi ulang saat render; fragmen rusak → node `unavailable`.

### Permukaan UI

- **Halaman dataset** (`Datasets/Show.vue`): kartu "Directives" di atas tabs.
  Tiap arahan: badge aksi, judul, ringkasan, segmen, angka bukti + ukuran
  sampel, tombol `evidence` (buka `SurfaceView` inline dari `surface_data`),
  `Dismiss`, `Done`. Hanya `new` yang tampil di daftar utama; `dismissed`/`done`
  ada di bagian terlipat berisi jumlah + "as of" tanggal. Empty state jujur:
  "Belum ada arahan — kolom yang dikenali belum cukup".
- **Insights** (`Insights/Index.vue`): strip "Directives today" berisi 3 teratas
  organisasi, tautan ke dataset.
- **Weekly digest** (notifikasi `WeeklyDigest` + markdown mail): 3 teratas per
  organisasi sebagai teks bernomor (email tidak merender A2UI).
- **Copilot**: tool baru `get_directives` (`dataset_id` opsional, `limit` default
  3, maks 5) yang mengembalikan surface berisi section per arahan + data dari
  `surface_data` (bindings kosong karena data sudah ter-resolve, jadi tidak
  menabrak `Validator::MAX_BINDINGS`) **plus payload ringkas** berisi
  key/judul/aksi/segmen/angka/sampel untuk dibaca model. Jalur: `AiToolResult`
  diperluas dengan payload opsional (`withSurface($surface, $payload)`),
  `toArray()` mengembalikan `result` lebih dulu daripada `surface` agar payload
  ringkas selamat dari pemotongan 4000 karakter di `AiService::toolResultContent`.
  `render_surface` tetap berperilaku sama (tanpa payload).

### Endpoint & route

- `DirectiveController@index` tidak berdiri sendiri; data dikirim sebagai prop
  dari `DatasetController@show` dan `InsightController@index` lewat
  `DirectiveRepository` (query org + dataset + status).
- `PATCH /directives/{directive}` → `DirectiveController@update` (`status` =
  `new|dismissed|done`), org-scoped lewat global scope (`BelongsToOrganization`),
  `AuditService::record`, redirect back. Arahan milik organisasi lain tidak
  ditemukan (404), bukan 403, karena scope tenancy sudah menyaringnya.
- Tool copilot terdaftar di `ToolRegistry` (read-only).

### Pemicu

- Setelah ingest sukses di `RunPipeline` (dekat pemanggilan
  `DashboardGenerator`): dispatch job `GenerateDirectives(datasetId,
  organizationId)` (queued, `tries = 2`, gagal tidak menggagalkan pipeline).
- Command `directives:generate {--dataset=} {--organization=}` untuk backfill /
  jadwal harian; memakai job yang sama secara sinkron per dataset.

### Testing

- Unit: deteksi peran kolom + peringkat dimensi, tiap check (fixture baris
  kecil), ambang, cap 5 + keragaman check, dedupe + preservasi status/angka beku,
  guard angka phraser (menerima `55.2%` untuk `0.552`, menolak angka asing),
  throttle phrasing, surface lolos `Validator`, `AiToolResult` payload opsional.
- Feature: prop halaman dataset & insights (termasuk bagian terlipat), `PATCH`
  status (termasuk org lain → 403), `get_directives` mengembalikan surface +
  payload ringkas, weekly digest memuat arahan, `breakdown` dengan
  `value`/`agg` dan alias-nya, `QueryContract` mendeklarasikan parameter baru.
- Frontend: komponen kartu direktif + evidence expand (vitest, mengikuti
  `Components/A2ui/__tests__`).

## Yang diserahkan ke builder

Ambang pasti tiap check, urutan/prioritas check, template copy Indonesia/Inggris
(mengikuti bahasa UI yang ada), detail visual kartu, dan pemilihan ikon.
