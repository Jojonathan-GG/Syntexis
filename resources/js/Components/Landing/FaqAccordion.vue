<script setup>
import { ref } from 'vue';
import Icon from '@/Components/Ui/Icon.vue';

const items = [
    {
        question: 'Apakah Syntexis sudah terhubung ke sumber data nyata?',
        answer:
            'Pada branch v0.1 beta, ekstraksi data nyata tersedia untuk REST/JSON API, CSV, PostgreSQL, dan MySQL. SFTP, webhook, Salesforce, dan Stripe sudah tersedia di katalog konektor, namun ingestion nyatanya masih dalam roadmap.',
    },
    {
        question: 'Bagaimana pipeline ETL dieksekusi?',
        answer:
            'Perintah Run now mengirim job RunPipeline ke antrean database. Job berjalan asinkron, mencatat run berstatus running, memproses record di dalam transaksi, lalu menutup status menjadi success atau failed beserta durasi dan pesan galat. Tiga percobaan ulang otomatis disiapkan untuk kegagalan sementara.',
    },
    {
        question: 'Apakah data setiap organisasi benar-benar terisolasi?',
        answer:
            'Ya. Trait BelongsToOrganization memasang global scope Eloquent pada model bisnis dan mengisi organization_id secara otomatis. Worker yang berjalan tanpa sesi tetap menerima identifier organisasi secara eksplisit, sehingga data antar tenant tidak tercampur.',
    },
    {
        question: 'Berapa banyak data yang bisa diproses dalam satu eksekusi?',
        answer:
            'Jumlah baris dapat dikonfigurasi antara 1 hingga 2.000 per eksekusi. Pipeline menyimpan batas ini bersama sumber, dataset tujuan, jadwal, dan mode pemetaan, sehingga setiap run dapat direproduksi.',
    },
    {
        question: 'Apakah penjadwalan otomatis sudah aktif?',
        answer:
            'Kolom jadwal hourly dan daily sudah tersimpan pada pipeline, tetapi penjadwal aktif belum dijalankan pada prototipe ini. Eksekusi saat ini dipicu secara manual melalui tombol Run now.',
    },
    {
        question: 'Apakah tersedia API publik, ekspor data, atau notifikasi eksternal?',
        answer:
            'Belum. API publik, ekspor data, dan notifikasi eksternal masih berada dalam roadmap. Fokus versi beta adalah orkestrasi pipeline berantrean, dataset kanonik, observability, isolasi tenant, dan audit trail.',
    },
];

const openIndex = ref(0);

function toggle(index) {
    openIndex.value = openIndex.value === index ? -1 : index;
}
</script>

<template>
    <div class="divide-y divide-white/[0.07] overflow-hidden rounded-2xl border border-white/[0.1] bg-white/[0.015]">
        <div v-for="(item, index) in items" :key="item.question">
            <h3>
                <button
                    type="button"
                    class="group flex w-full items-center gap-4 px-4 py-5 text-left transition-colors hover:bg-white/[0.02] focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-indigo-400 sm:px-6"
                    :aria-expanded="openIndex === index"
                    :aria-controls="`faq-panel-${index}`"
                    :id="`faq-trigger-${index}`"
                    @click="toggle(index)"
                >
                    <span class="font-mono text-[9px] tracking-wider text-slate-600">{{ String(index + 1).padStart(2, '0') }}</span>
                    <span
                        class="flex-1 text-[13.5px] font-medium tracking-tight transition-colors sm:text-sm"
                        :class="openIndex === index ? 'text-white' : 'text-slate-300 group-hover:text-white'"
                    >
                        {{ item.question }}
                    </span>
                    <span
                        class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full border transition-all duration-300"
                        :class="openIndex === index
                            ? 'rotate-45 border-indigo-400/40 bg-indigo-500/15 text-indigo-300'
                            : 'border-white/10 bg-white/[0.03] text-slate-500 group-hover:border-white/20 group-hover:text-slate-300'"
                    >
                        <Icon name="plus" :size="13" />
                    </span>
                </button>
            </h3>
            <div
                :id="`faq-panel-${index}`"
                class="lp-faq-body"
                :class="{ 'is-open': openIndex === index }"
                role="region"
                :aria-labelledby="`faq-trigger-${index}`"
            >
                <div>
                    <p class="max-w-2xl px-4 pb-6 pl-[3.05rem] text-[13px] leading-relaxed text-slate-400 sm:px-6 sm:pl-[3.55rem]">
                        {{ item.answer }}
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
