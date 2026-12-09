# demo-data

Data contoh untuk latihan memakai Syntexis. Tidak dipakai otomatis oleh aplikasi —
kamu yang mengunggahnya lewat menu **Connections**.

| File | Isi | Kapan dipakai |
|---|---|---|
| `orders.csv` | 24 order B2B dengan kolom `order_id, customer, email, region, product, amount, currency, status, ordered_at` | Latihan penuh (connection → pipeline → run → dashboard) |
| `orders-small.csv` | 3 order, struktur sama | Uji cepat kalau tidak ingin banyak baris |

## Cara memasukkan ke app

1. Jalankan app (server + queue worker + aset frontend).
2. Buka **Connections → New connection**.
3. Isi **Display name**, mis. `Orders Desember`.
4. Pilih **Connector type → CSV Upload**.
5. Pada **Data file**, unggah `orders.csv` dari folder ini. App akan menampilkan
   jumlah baris dan kolom yang terdeteksi (24 rows).
6. **Create connection**.
7. Buka **Pipelines → New pipeline**:
   - Name: `Orders Import`
   - Source connection: `Orders Desember`
   - Destination dataset: `Auto-create from pipeline`
   - Schedule: `Manual`, Status: `Active`
   - Rows per run: `50` (cukup, karena file hanya 24 baris)
   - Field mapping: `Auto-detect`
8. **Create pipeline** → buka pipeline → **Run now**.
9. Setelah queue selesai, buka **Datasets** dan **Overview** untuk melihat hasilnya.

> `Rows per run` adalah batas maksimum baris yang diambil per run (1–2000).
> Kalau diisi lebih kecil dari jumlah baris file, hanya sebagian yang masuk.

## Kalau memakai pipeline yang menunjuk path file

Pipeline CSV bisa memakai **File path** alih-alih upload. Path itu relatif terhadap
`storage/app/private/`, jadi salin file ke sana lebih dulu, misalnya:

```
storage/app/private/demo/orders.csv
```

lalu isi **File path** dengan `demo/orders.csv`. Cara upload lewat UI lebih
disarankan karena file otomatis dipindahkan dan diperiksa.
