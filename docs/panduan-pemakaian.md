# Panduan Syntexis — dari nol sampai dashboard

Dokumen ini menjelaskan **apa itu Syntexis**, **untuk apa**, dan **cara memakainya dari awal sampai akhir**. Ditulis untuk orang yang baru pertama kali membuka aplikasinya.

> Demo lokal yang sedang berjalan: <http://127.0.0.1:8000>
> Login demo: `admin@syntexis.test` / `password` (workspace **Northwind Industries**).

---

## 1. Apa itu Syntexis?

Syntexis adalah **console integrasi data (EAI)**: tempat kamu menyambungkan sistem-sistem perusahaan (database, API, file CSV, SaaS), mengambil datanya lewat **pipeline**, lalu mengubahnya menjadi **dataset kanonik**, **dashboard adaptif**, **insight**, dan **alert** — dibantu **AI Copilot**.

Satu kalimat:

> **"Insights, not dashboards."**
> Kamu tidak perlu membuka dashboard lalu menebak-nebak artinya. Syntexis yang menyusun data, mencari anomali, dan memberi tahu apa yang penting.

### Masalah yang dipecahkan

Biasanya data perusahaan tersebar di banyak sistem: penjualan di Stripe, pelanggan di Salesforce, order di PostgreSQL, file dari partner via SFTP. Untuk melihat gambaran utuh, orang harus menarik data manual, mencocokkan nama kolom, lalu membangun dashboard. Syntexis mengotomatiskan rantai itu:

```
Sumber data          Ambil & normalkan        Simpan            Jadi insight
-----------          -----------------        ------            ------------
PostgreSQL  ─┐
MySQL        │
REST API     ├──▶  Connection  ──▶  Pipeline  ──▶  Dataset  ──▶  Dashboard
CSV upload   │        │                │             │            Insights
SFTP/SaaS   ─┘        │                │             │            Alerts
                    "dari mana"     "kapan &     "data bersih     AI Copilot
                                     bagaimana"   yang seragam"
```

### Yang bukan Syntexis

- Bukan alat BI untuk membuat chart manual dari nol (dashboard-nya **di-generate dan diusulkan**, bukan digambar tangan).
- Bukan penyimpanan utama data operasional. Syntexis menyalin data ke **canonical dataset** miliknya.
- Bukan pengganti aplikasi sumber (Stripe, Salesforce, dsb). Dia membaca dari sana.

---

## 2. Istilah penting (glossary)

| Istilah | Artinya |
|---|---|
| **Workspace / Organization** | Ruang kerja milik satu perusahaan. Semua data (koneksi, pipeline, dataset, insight) terikat ke sini. Satu user = satu workspace saat mendaftar. |
| **Connection** | Definisi "dari mana data diambil": host database, URL API, file CSV, dsb. |
| **Dataset** | Kumpulan **record kanonik** hasil ingest, punya schema (daftar kolom) dan jumlah record. |
| **Pipeline** | Resep pengambilan data: connection mana, tabel/endpoint/file mana, berapa baris, jadwalnya, dan mapping kolom. |
| **Run** | Satu eksekusi pipeline. Punya status (`success`/`failed`/`running`), jumlah baris, durasi, dan error. |
| **Dashboard** | Tampilan ringkasan yang **di-generate** dari data. Bisa dikonfirmasi, diedit, dan diatur ulang. |
| **Insight / Metric** | Angka dan tren yang dihitung dari data (mis. total amount, records ingested). |
| **Alert** | Peringatan anomali atau masalah (mis. schema drift, token kedaluwarsa) yang bisa di-acknowledge. |
| **AI Copilot** | Asisten chat yang menjawab pertanyaan tentang workspace memakai tool **read-only**. |
| **Plan** | Paket langganan yang membatasi jumlah connection, pipeline, record, dan run per bulan. |

---

## 3. Peta aplikasi

Setelah login, sidebar berisi:

| Menu | Isi |
|---|---|
| **Overview** | Dashboard adaptif: widget hasil generate, status pipeline, alert, aktivitas terbaru. |
| **Connections** | Daftar sumber data; tambah/edit/hapus; tombol test koneksi. |
| **Pipelines** | Daftar pipeline; buat/edit; jalankan; pause/resume; riwayat run. |
| **Datasets** | Data kanonik: jumlah record, schema, preview baris terbaru. |
| **Insights** | Metrics dan daftar alert beserta aksi acknowledge. |
| **AI Copilot** | Chat, analisis sekali jalan, usage, dan digest. |
| **Avatar (kanan atas)** | Profile, Appearance, Notifications, Sessions, Billing, Admin. |

Fitur kecil yang berguna: tombol **Search or jump to… ⌘K** untuk lompat cepat antar halaman.

---

## 4. Tutorial dari awal sampai akhir

### Langkah 0 — Jalankan aplikasinya

Di mesin pengembangan:

```bash
composer run dev
```

Itu menjalankan PHP server, Vite, dan queue listener sekaligus. Buka <http://localhost:8000>.

Kalau menjalankan manual, **tiga hal** harus hidup:

1. `php artisan serve` (aplikasi web)
2. `npm run dev` atau `npm run build` (aset frontend)
3. `php artisan queue:work` (pemroses run pipeline — penting!)

> `QUEUE_CONNECTION=database` di proyek ini. Tanpa queue worker, klik **Run now** akan terlihat "queued" tapi tidak pernah selesai.

### Langkah 1 — Daftar atau masuk

- **Daftar:** isi Name, Email, Password, Confirm Password → **Create account**. Workspace otomatis dibuat dengan nama `"<Nama>'s Workspace"`, plan `free`, dan kamu menjadi admin. Verifikasi email tidak diwajibkan di build ini.
- **Masuk:** halaman **Sign in**.
- Untuk demo ini, gunakan akun yang sudah ada: `admin@syntexis.test` / `password`.

### Langkah 2 — Kenali dashboard kosong

Saat workspace masih kosong, Overview menampilkan ajakan **"Your dashboard starts with your data"** dengan dua tombol: **Add a connection** dan **View pipelines**. Ini normal: dashboard baru bisa di-generate setelah ada data.

> **Tur bawaan:** begitu login pertama kali, panduan langkah-demi-langkah muncul otomatis (panah kursor + sorotan + penjelasan). Kamu bisa mengulanginya kapan saja lewat tombol **Panduan** di kanan bawah, atau dengan membuka halaman apa pun dengan `?tour=1`.

### Langkah 3 — Tambah Connection (sumber data)

**Cara termudah: CSV Upload.**

1. Buka **Connections → New connection**.
2. Isi **Display name**, mis. `Orders Desember`.
3. Pilih **Connector type = CSV Upload**.
4. Pada field **Data file**, unggah `demo-data/orders.csv` (maks 10 MB, delimiter default `,`). File langsung diunggah dan diperiksa; app menampilkan jumlah baris dan kolom yang terdeteksi.
5. **Create connection**.

**Alternatif koneksi lain** (isi field yang muncul):

| Tipe | Field yang diminta |
|---|---|
| REST / JSON API | Endpoint URL, Bearer token (opsional) |
| PostgreSQL | Host, Database, Username |
| MySQL | Host, Database |
| CSV Upload | File CSV |
| SFTP | Host, Remote path |
| Webhook | Signing secret |
| Salesforce | Instance URL |
| Stripe | Secret key |

Setelah tersimpan, connection muncul di daftar beserta tipe, jumlah dataset, jumlah pipeline, dan status.

> **Test connection:** tombol test saat ini hanya menandai koneksi `active` dan memperbarui `last_tested_at` — belum melakukan handshake nyata ke sistem sumber. Anggap ini checklist operasional, bukan uji kredensial.

### Langkah 4 — Buat Pipeline

1. Buka **Pipelines → New pipeline**.
2. Isi:
   - **Pipeline name** — mis. `Orders Desember Import`.
   - **Source connection** — pilih connection yang tadi.
   - **Destination dataset** — biarkan **Auto-create from pipeline** (dataset dibuat otomatis saat run pertama), atau pilih dataset yang sudah ada.
   - **Schedule** — `Manual`, `Hourly`, atau `Daily`.
   - **Initial status** — `Active` (kalau `Paused`, tombol run akan menolak).
   - **Rows per run** — 1–2000. Untuk uji coba, 50 sudah cukup.
   - **Field mapping** — `Auto-detect` (nama kolom sumber dipakai apa adanya) atau `Custom mapping` (memetakan nama kolom sumber → nama field kanonik).
3. Kalau tipe sumbernya butuh detail tambahan, muncul panel **Source**:
   - CSV: **File path** (boleh dikosongkan → memakai path dari connection) dan **Delimiter**.
   - PostgreSQL/MySQL: **Table or view** atau **Custom SELECT**.
   - REST API: **Records JSON path** (mis. `data.items`) dan **Endpoint override**.
4. **Create pipeline**.

### Langkah 5 — Jalankan dan baca hasilnya

1. Buka pipeline dari daftar.
2. Klik **Run now**. Muncul notifikasi *"Pipeline run queued. Data will appear shortly."*
3. Queue worker memproses job: extract → validate → map → load.
4. Refresh halaman pipeline. Kartu ringkasan menampilkan **Total runs, Successful, Failed, Rows processed**, dan tabel **Run history** (status, rows, failed, durasi, waktu mulai).
5. Kalau ada error, kolom/status run menyimpan pesan error-nya (mis. file CSV tidak ditemukan atau kredensial database salah).

Contoh hasil demo nyata di workspace ini:

| Item | Nilai |
|---|---|
| Pipeline | `Orders Import` |
| Source | `Orders Desember` (CSV `demo-data/orders.csv`, 24 baris) |
| Run | **success**, 24 rows, 0 failed, hitungan milidetik |
| Dataset | `Orders Import Output` (otomatis) |

### Langkah 6 — Lihat Dataset

Buka **Datasets → pilih dataset**. Yang bisa dibaca:

- **Total records** dan **jumlah field schema**.
- **Canonical schema** — kolom yang terdeteksi dari data.
- **Record preview** — baris terbaru yang sudah dinormalkan, lengkap dengan `external_id` dan waktu ingest.
- **Profile** kolom (kalau tersedia) untuk melihat distribusi nilai.

Dataset inilah "bahasa bersama" antar sumber: Stripe, Postgres, dan CSV bisa berakhir di bentuk kolom yang sama.

### Langkah 7 — Dashboard adaptif

Setelah run sukses, dashboard di-generate otomatis.

1. Buka **Overview**. Akan muncul banner: *"We generated a dashboard from your data — confirm or adjust."*
2. **Confirm dashboard** untuk menyimpan susunan itu untuk tim.
3. **Edit dashboard** untuk mengubah:
   - menambah widget (**Add widget**),
   - menghapus widget,
   - mengubah layout/ukuran,
   - menerima atau menolak **proposal** perubahan dari AI.
4. Angka di widget berasal dari record yang benar-benar ada di dataset (contoh: widget *Records by Customer* menampilkan 12 customer dari CSV demo).

### Langkah 8 — Insights & Alerts

Buka **Insights**:

- **Metrics** menampilkan angka/tren (mis. `amount total`, `records ingested`, success rate).
- **Alerts** menampilkan anomali dan masalah operasional (schema drift, token hampir kedaluwarsa, pipeline tertunda).
- Klik **Acknowledge** pada alert untuk menandainya sudah ditangani.

Metrics dan alert dihitung dari data yang sudah masuk. Workspace yang masih kosong belum menampilkan angka apa pun sampai pipeline pertama berhasil dijalankan.

### Langkah 9 — AI Copilot (opsional, perlu konfigurasi admin)

1. Buka **AI Copilot**.
2. Kalau muncul **"AI Copilot is not configured"**, admin harus mengisi provider OpenAI-compatible (base URL, model, API key) di **Settings → Admin**.
3. Setelah dikonfigurasi:
   - **Chat** — tanya jawab streaming tentang workspace.
   - **Analyze** — analisis sekali jalan atas metrics, runs, dan alerts.
   - **Usage** — pemakaian token.
   - **Digest** — ringkasan berkala.
4. Copilot memakai tool **read-only**: dia bisa membaca data, tidak bisa mengubah atau menghapus.

### Langkah 10 — Pengaturan, plan, dan billing

Klik avatar di kanan atas:

| Tab | Fungsi |
|---|---|
| **Profile** | Nama, email, avatar. |
| **Appearance** | Tema terang/gelap. |
| **Notifications** | Preferensi email (mis. peringatan run gagal, digest). |
| **Sessions** | Keluar dari perangkat lain. |
| **Billing** | (Admin) lihat plan & pemakaian, checkout/portal Stripe. |
| **Admin** | (Admin) pengaturan AI provider, usage, audit log. |

Batas plan `free`: **2 connections, 1 pipeline, 10.000 records, 20 run/bulan**. Kalau limit tercapai, app menolak dengan pesan yang jelas. Upgrade plan lewat **Billing** (butuh konfigurasi Stripe).

---

## 5. Studi kasus lengkap (yang baru saja didemokan)

Skenario: tim ops punya file CSV order dan ingin melihat ringkasannya tanpa membuka spreadsheet.

1. **Connections → New connection** → CSV Upload → unggah `demo-data/orders.csv` (24 baris order).
2. **Pipelines → New pipeline**:
   - Name: `Orders Import`
   - Connection: `Orders Desember`
   - Dataset: Auto-create
   - Schedule: Manual, Status: Active
   - Rows: 50, Mapping: Auto
3. **Run now** → queue memproses → status **success, 24 rows**.
4. **Datasets** → `Orders Import Output` → schema terdeteksi: `order_id, customer, email, region, product, amount, currency, status, ordered_at`.
5. **Overview** → dashboard ter-generate: total amount, **Records by Customer** (Acme Industries, Northwind Traders, Globex Corp, …), **Records by Email**.

Arti alurnya: *satu file masuk → jadi record kanonik → jadi angka dan daftar yang bisa dibaca tim.*

---

## 6. Alur kerja harian (setelah setup)

```
Pagi:
  Overview        → cek alert & angka yang berubah
  Insights        → tindak lanjuti anomali (Acknowledge)
  Pipelines       → cek run semalam (success/failed, durasi)

Kalau ada sumber baru:
  Connections     → tambah connection → test
  Pipelines       → buat pipeline → run → cek dataset

Kalau butuh jawaban cepat:
  AI Copilot      → tanya "pipeline mana yang gagal minggu ini?"
  Search (⌘K)     → lompat ke connection/pipeline/dataset
```

---

## 7. Batasan build ini (jujur)

| Bagian | Status |
|---|---|
| Ingest CSV | **Nyata** — membaca file, mengurai header, menulis record. |
| Ingest PostgreSQL/MySQL | **Nyata** — memakai koneksi PDO (butuh database yang benar-benar hidup). |
| Ingest REST API | **Nyata** — HTTP request + JSON path. |
| Ingest SFTP / Webhook / Salesforce / Stripe | **Belum ada implementasinya** — connection bisa dibuat, tapi run akan gagal dengan pesan "not implemented yet". |
| Test connection | **Simulasi** — selalu menandai sehat. |
| Data awal workspace | **Bersih** — mulai dari nol. Contoh CSV untuk latihan ada di folder `demo-data/`. |
| Queue | **Nyata** — run diproses job Laravel; wajib ada `queue:work`. |
| Dashboard generator | **Nyata** — membaca record dan menyusun widget. |
| AI Copilot | **Nyata**, tapi butuh API key provider. |

Jadi: **alur connection → pipeline → run → dataset → dashboard berjalan betulan**, selama sumbernya CSV/PostgreSQL/MySQL/REST. Data demo lain di workspace ini hanya contoh.

---

## 8. Troubleshooting

| Gejala | Penyebab & solusi |
|---|---|
| Run tetap "queued" / tidak selesai | Queue worker mati. Jalankan `php artisan queue:work`. |
| "Plan limit reached" saat tambah pipeline | Plan `free` hanya 1 pipeline. Hapus pipeline lama atau upgrade plan di **Billing**. |
| Run gagal "CSV file not found" | Path di connection/pipeline salah atau file sudah dihapus. Perbaiki **File path**. |
| Run gagal "not implemented yet" | Tipe connection belum didukung untuk ingest (SFTP/Webhook/Salesforce/Stripe). Pakai CSV/DB/REST. |
| "AI is not configured yet" | Isi provider, model, dan API key di **Settings → Admin**. |
| Halaman blank / "Unable to locate file in Vite manifest" | Aset belum dibuild: jalankan `npm run build` atau `npm run dev`. |
| Dashboard tidak muncul setelah run | Pastikan run `success` dan ada record; generator butuh data. Muat ulang Overview. |

---

## 9. Checklist 5 menit (dari nol sampai dashboard)

- [ ] App jalan: `composer run dev` (atau server + Vite + queue worker).
- [ ] Login / daftar.
- [ ] **Connections → New connection → CSV Upload** → unggah CSV → simpan.
- [ ] **Pipelines → New pipeline** → pilih connection → Rows 50 → Auto mapping → Create.
- [ ] Buka pipeline → **Run now**.
- [ ] Tunggu queue → refresh → status **success**.
- [ ] **Datasets** → cek schema + preview record.
- [ ] **Overview** → dashboard ter-generate → **Confirm dashboard**.
- [ ] **Insights** → cek metric & alert.
- [ ] (Opsional) **AI Copilot** setelah provider dikonfigurasi.
