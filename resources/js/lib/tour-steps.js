/**
 * Guided tour definitions.
 *
 * Every step targets a `data-tour` attribute in the UI. Steps with `href`
 * move the user to the page they describe; steps with `advanceOn` wait for
 * the user to complete the action themselves (click, submit, open a row).
 */

function link(name, params) {
    if (typeof window === 'undefined' || typeof window.route !== 'function') {
        return null;
    }

    try {
        return window.route(name, params);
    } catch {
        return null;
    }
}

export const tourSteps = [
    {
        id: 'welcome',
        title: 'Selamat datang di Syntexis',
        body:
            'Syntexis menyatukan data dari banyak sistem — database, API, file CSV — menjadi satu dashboard dan insight. ' +
            'Tur ini mengikuti alur nyata: sambungkan sumber, buat pipeline, jalankan, lalu lihat hasilnya. ' +
            'Panah di layar menunjukkan apa yang harus diklik; kamu sendiri yang mengeklik.',
        target: null,
        placement: 'center',
        nextLabel: 'Mulai tur',
    },
    {
        id: 'nav-connections',
        title: 'Connections — pintu masuk data',
        body:
            'Connection adalah definisi "dari mana data diambil": host PostgreSQL, URL API, atau file CSV. ' +
            'Kita mulai dari sini karena pipeline tidak bisa jalan tanpa sumber data.',
        target: '[data-tour="nav-connections"]',
        placement: 'right',
        href: () => link('connections.index'),
    },
    {
        id: 'connections-new',
        title: 'Tambahkan sumber pertama',
        body:
            'Klik "New connection". Di halaman berikutnya kamu memberi nama sumber, memilih tipenya, ' +
            'dan mengisi detail koneksi. Untuk demo kita pakai CSV Upload karena paling cepat.',
        target: '[data-tour="connections-new"]',
        placement: 'bottom',
        advanceOn: { url: /^\/connections\/create$/ },
    },
    {
        id: 'connection-name',
        title: 'Beri nama yang mudah dikenali',
        body:
            'Nama ini yang akan muncul saat memilih sumber di pipeline. Contoh: "Orders Desember" ' +
            'atau "ERP Core". Tidak perlu nama teknis.',
        target: '[data-tour="connection-name"]',
        placement: 'bottom',
        href: () => link('connections.create'),
    },
    {
        id: 'connection-type',
        title: 'Pilih tipe connector',
        body:
            'Setiap tipe punya field berbeda. Untuk tur ini pilih CSV Upload — begitu field file muncul, ' +
            'tur lanjut sendiri. Tipe lain (PostgreSQL, REST API, SFTP, Stripe, Salesforce) bisa dipakai ' +
            'kapan saja setelah ini.',
        target: '[data-tour="connection-type"]',
        placement: 'right',
        advanceOn: { selector: '[data-tour="connection-file"]' },
    },
    {
        id: 'connection-file',
        title: 'Unggah file contoh',
        body:
            'Pastikan Connector type = CSV Upload, lalu unggah demo-data/orders.csv dari folder proyek. ' +
            'File itu berisi 24 order dengan kolom customer, region, amount, dan status. Begitu diunggah, ' +
            'app langsung memeriksa jumlah baris dan kolomnya.',
        target: '[data-tour="connection-file"]',
        placement: 'top',
        waitingHint:
            'Field upload hanya muncul untuk tipe CSV Upload. Kembali satu langkah untuk memilih CSV Upload.',
    },
    {
        id: 'connection-submit',
        title: 'Simpan connection',
        body:
            'Klik "Create connection". Setelah tersimpan, sumber ini muncul di daftar Connections dan siap ' +
            'dipakai pipeline. Kredensial/rahasia disimpan terenkripsi.',
        target: '[data-tour="connection-submit"]',
        placement: 'top',
        advanceOn: { url: /^\/connections$/ },
    },
    {
        id: 'connection-saved',
        title: 'Sumber sudah terdaftar',
        body:
            'Baris ini adalah sumbermu. Kolom Datasets dan Pipelines menunjukkan berapa banyak turunan yang ' +
            'sudah memakainya — sekarang masih nol karena pipeline belum dibuat.',
        target: '[data-tour="connections-table"]',
        placement: 'top',
        href: () => link('connections.index'),
    },
    {
        id: 'nav-pipelines',
        title: 'Pipelines — resep pengambilan data',
        body:
            'Pipeline menentukan: sumber mana, berapa baris, kapan dijalankan, dan bagaimana kolomnya dipetakan. ' +
            'Satu connection bisa dipakai banyak pipeline.',
        target: '[data-tour="nav-pipelines"]',
        placement: 'right',
        href: () => link('pipelines.index'),
    },
    {
        id: 'pipelines-new',
        title: 'Buat pipeline pertama',
        body:
            'Klik "New pipeline". Di sini kamu menghubungkan sumber tadi dengan sebuah dataset tujuan.',
        target: '[data-tour="pipelines-new"]',
        placement: 'bottom',
        advanceOn: { url: /^\/pipelines\/create$/ },
    },
    {
        id: 'pipeline-name',
        title: 'Nama pipeline',
        body:
            'Beri nama sesuai isinya, mis. "Orders Import". Nama ini juga dipakai untuk menamai dataset ' +
            'otomatis kalau kamu membiarkan tujuan di mode Auto-create.',
        target: '[data-tour="pipeline-name"]',
        placement: 'bottom',
        href: () => link('pipelines.create'),
    },
    {
        id: 'pipeline-connection',
        title: 'Pilih sumber dan tujuan',
        body:
            'Pilih connection yang baru dibuat. Biarkan "Auto-create from pipeline" agar dataset tujuan dibuat ' +
            'saat run pertama. Schedule Manual berarti pipeline hanya jalan saat kamu klik Run now; ' +
            'Hourly/Daily menjalankannya otomatis.',
        target: '[data-tour="pipeline-connection"]',
        placement: 'right',
    },
    {
        id: 'pipeline-submit',
        title: 'Simpan pipeline',
        body:
            'Klik "Create pipeline". Pipeline belum mengambil data sampai kamu menjalankannya — ' +
            'membuat resep dan menjalankannya adalah dua langkah terpisah.',
        target: '[data-tour="pipeline-submit"]',
        placement: 'top',
        advanceOn: { url: /^\/pipelines$/ },
    },
    {
        id: 'pipeline-open',
        title: 'Buka pipeline untuk menjalankannya',
        body:
            'Klik nama pipeline yang barusan dibuat. Halaman detail berisi tombol Run now, riwayat run, ' +
            'dan konfigurasinya.',
        target: '[data-tour="pipelines-table"]',
        placement: 'top',
        href: () => link('pipelines.index'),
        advanceOn: { url: /^\/pipelines\/\d+$/ },
    },
    {
        id: 'pipeline-run',
        title: 'Jalankan pipeline',
        body:
            'Klik "Run now". Job masuk ke queue dan diproses di latar belakang: extract dari CSV, validasi, ' +
            'map ke kolom kanonik, lalu load ke dataset. Butuh queue worker aktif — kalau macet di "queued", ' +
            'jalankan php artisan queue:work.',
        target: '[data-tour="pipeline-run"]',
        placement: 'bottom',
        advanceOn: { selector: '[data-tour="run-row"]', reload: true },
    },
    {
        id: 'pipeline-history',
        title: 'Baca riwayat run',
        body:
            'Setiap run mencatat status, jumlah baris, baris gagal, dan durasi. Kalau ada error (file hilang, ' +
            'kredensial salah), pesannya tersimpan di sini — inilah tempat pertama yang dicek kalau data tidak masuk.',
        target: '[data-tour="run-history"]',
        placement: 'bottom',
    },
    {
        id: 'nav-datasets',
        title: 'Datasets — data yang sudah bersih',
        body:
            'Hasil run disimpan sebagai record kanonik. Dataset punya schema tetap, jadi data dari CSV, ' +
            'PostgreSQL, dan API bisa berakhir dalam bentuk kolom yang sama.',
        target: '[data-tour="nav-datasets"]',
        placement: 'right',
        href: () => link('datasets.index'),
    },
    {
        id: 'datasets-table',
        title: 'Buka dataset hasil run',
        body:
            'Dataset dibuat otomatis oleh pipeline. Klik namanya untuk melihat schema, jumlah record, ' +
            'dan contoh baris yang tersimpan.',
        target: '[data-tour="datasets-table"]',
        placement: 'top',
        advanceOn: { url: /^\/datasets\/\d+$/ },
    },
    {
        id: 'dataset-schema',
        title: 'Schema dan isi dataset',
        body:
            'Syntexis mendeteksi kolom dan tipenya dari data (id, customer, amount, dst). Di halaman ini juga ' +
            'ada total record, preview baris terbaru, dan pipeline yang memproduksinya. Inilah "bahasa bersama" ' +
            'antar sumber data.',
        target: '[data-tour="dataset-schema"]',
        placement: 'top',
    },
    {
        id: 'nav-overview',
        title: 'Dashboard — ringkasan otomatis',
        body:
            'Setelah ada record, Syntexis menyusun dashboard dari data itu. Kamu tidak menggambar chart manual: ' +
            'dashboard diusulkan, lalu kamu konfirmasi atau edit.',
        target: '[data-tour="nav-overview"]',
        placement: 'right',
        href: () => link('dashboard'),
    },
    {
        id: 'dashboard-generated',
        title: 'Dashboard dari data nyata',
        body:
            'Widget di bawah dihitung dari record hasil run — total amount, sebaran customer, dan metrik lain. ' +
            'Kalau statusnya masih draft, klik "Confirm dashboard" supaya susunan ini dipakai tim.',
        target: '[data-tour="dashboard-body"]',
        placement: 'top',
    },
    {
        id: 'nav-insights',
        title: 'Insights — apa yang perlu diperhatikan',
        body:
            'Di sini angka dan tren dikumpulkan, plus alert anomali (schema drift, run gagal, token kedaluwarsa). ' +
            'Inilah lapisan yang memberi tahu kamu apa yang penting, bukan sekadar menampilkan angka.',
        target: '[data-tour="nav-insights"]',
        placement: 'right',
        href: () => link('insights.index'),
    },
    {
        id: 'insights-metrics',
        title: 'Metrics dan alert',
        body:
            'Kartu di atas adalah metric yang dihitung dari data. Panel alert menampilkan masalah operasional; ' +
            'klik "Acknowledge" kalau sudah ditangani. AI Copilot (menu terakhir) bisa menjawab pertanyaan ' +
            'tentang semua ini setelah provider AI dikonfigurasi admin.',
        target: '[data-tour="insights-metrics"]',
        placement: 'bottom',
    },
    {
        id: 'done',
        title: 'Selesai — alurnya sesederhana ini',
        body:
            'Connection → Pipeline → Run → Dataset → Dashboard → Insights. ' +
            'Ulangi tur kapan saja lewat tombol Panduan di kanan bawah, atau mulai dari Connections untuk ' +
            'menambah sumber sungguhan. Data contoh ada di folder demo-data/ kalau kamu ingin mengulang latihan.',
        target: null,
        placement: 'center',
        nextLabel: 'Tutup tur',
    },
];

export const totalTourSteps = tourSteps.length;
