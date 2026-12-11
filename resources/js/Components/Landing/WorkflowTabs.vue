<script setup>
import { computed, ref } from 'vue';
import Icon from '@/Components/Ui/Icon.vue';

const steps = [
    {
        id: 'connect',
        tab: 'Hubungkan',
        number: '01',
        title: 'Hubungkan sumber tanpa menulis integrasi baru.',
        description:
            'Pilih tipe konektor, isi field yang muncul secara dinamis, lalu uji koneksi. Delapan tipe konektor mencakup API, database, file, event, dan SaaS.',
        bullets: [
            'Katalog delapan konektor dalam satu tempat',
            'Field formulir menyesuaikan tipe sumber',
            'Uji koneksi langsung dari workspace',
        ],
        stat: '8 tipe konektor',
        statLabel: 'API, database, file, event, SaaS',
    },
    {
        id: 'compose',
        tab: 'Susun',
        number: '02',
        title: 'Rancang pipeline yang bisa dijelaskan.',
        description:
            'Tentukan sumber, dataset tujuan, jadwal, status, batas baris 1–2.000, dan mode pemetaan. Semua konfigurasi tersimpan sebagai struktur yang dapat diaudit.',
        bullets: [
            'Kontrol baris 1–2.000 per eksekusi',
            'Mapping otomatis atau manual',
            'Jadwal hourly dan daily tersimpan',
        ],
        stat: '1–2.000',
        statLabel: 'baris per eksekusi',
    },
    {
        id: 'run',
        tab: 'Jalankan',
        number: '03',
        title: 'Proses berat, di luar jalur permintaan.',
        description:
            'Run now mengirim job RunPipeline ke antrean database. Permintaan web langsung selesai; worker menangani transaksi, retry, durasi, dan status akhir.',
        bullets: [
            'Tiga percobaan ulang otomatis',
            'Transaksi database dengan rollback',
            'Status success atau failed beserta galat',
        ],
        stat: '3×',
        statLabel: 'retry otomatis',
    },
    {
        id: 'observe',
        tab: 'Amati',
        number: '04',
        title: 'Setiap eksekusi meninggalkan jejak.',
        description:
            'Dashboard menyajikan volume 14 hari, metrik kualitas, eksekusi terbaru, alert, dan aktivitas audit. Tim bisa bertindak sebelum data dipakai untuk keputusan.',
        bullets: [
            'Grafik aktivitas 14 hari',
            'Metrik dan alert dalam satu tampilan',
            'Audit trail terisolasi per organisasi',
        ],
        stat: '14 hari',
        statLabel: 'jendela observability',
    },
];

const activeIndex = ref(0);
const activeStep = computed(() => steps[activeIndex.value]);

function selectStep(index) {
    activeIndex.value = index;
}

function handleTabKeydown(event) {
    const lastIndex = steps.length - 1;
    let nextIndex = activeIndex.value;

    if (event.key === 'ArrowRight' || event.key === 'ArrowDown') {
        event.preventDefault();
        nextIndex = activeIndex.value === lastIndex ? 0 : activeIndex.value + 1;
    }

    if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') {
        event.preventDefault();
        nextIndex = activeIndex.value === 0 ? lastIndex : activeIndex.value - 1;
    }

    if (event.key === 'Home') {
        event.preventDefault();
        nextIndex = 0;
    }

    if (event.key === 'End') {
        event.preventDefault();
        nextIndex = lastIndex;
    }

    if (nextIndex !== activeIndex.value) {
        activeIndex.value = nextIndex;
        const tabs = event.currentTarget.parentElement?.querySelectorAll('[role="tab"]');
        tabs?.[nextIndex]?.focus();
    }
}

function scrollToConnectors() {
    const target = document.getElementById('connectors');

    if (!target) {
        return;
    }

    target.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        block: 'start',
    });
}
</script>

<template>
    <div class="lp-card overflow-hidden">
        <!-- Tabs -->
        <div
            class="relative grid grid-cols-2 border-b border-white/[0.07] sm:grid-cols-4"
            role="tablist"
            aria-label="Alur kerja Syntexis"
        >
            <button
                v-for="(step, index) in steps"
                :key="step.id"
                type="button"
                role="tab"
                :id="`workflow-tab-${step.id}`"
                :aria-selected="activeIndex === index"
                :aria-controls="`workflow-panel-${step.id}`"
                :tabindex="activeIndex === index ? 0 : -1"
                class="group relative flex items-center gap-2.5 px-4 py-4 text-left transition-colors duration-200 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-indigo-400 sm:px-5"
                :class="activeIndex === index ? 'bg-white/[0.035] text-white' : 'text-slate-500 hover:bg-white/[0.02] hover:text-slate-300'"
                @click="selectStep(index)"
                @keydown="handleTabKeydown"
            >
                <span
                    class="font-mono text-[10px] tracking-wider transition-colors"
                    :class="activeIndex === index ? 'text-indigo-300' : 'text-slate-600 group-hover:text-slate-400'"
                >
                    {{ step.number }}
                </span>
                <span class="text-[13px] font-medium tracking-tight">{{ step.tab }}</span>
                <span
                    v-if="activeIndex === index"
                    class="absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-indigo-500 via-violet-400 to-cyan-400"
                />
            </button>
            <div class="absolute inset-x-0 bottom-0 h-px bg-white/[0.04]" />
        </div>

        <!-- Panel -->
        <div class="relative min-h-[28rem] p-5 sm:p-7 lg:p-9">
            <div
                class="pointer-events-none absolute inset-0 bg-[radial-gradient(60%_60%_at_80%_20%,rgba(99,102,241,0.09),transparent_70%)]"
            />
            <Transition
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="translate-y-2 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="absolute inset-5 transition duration-150 ease-in sm:inset-7 lg:inset-9"
                leave-from-class="translate-y-0 opacity-100"
                leave-to-class="-translate-y-1 opacity-0"
                mode="out-in"
            >
                <div
                    :key="activeStep.id"
                    :id="`workflow-panel-${activeStep.id}`"
                    role="tabpanel"
                    :aria-labelledby="`workflow-tab-${activeStep.id}`"
                    class="relative grid items-center gap-8 lg:grid-cols-[1.05fr_1fr] lg:gap-12"
                >
                    <!-- Copy -->
                    <div>
                        <div class="flex items-center gap-3">
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl border border-indigo-400/20 bg-indigo-500/10 font-mono text-[11px] text-indigo-300">
                                {{ activeStep.number }}
                            </span>
                            <span class="lp-eyebrow !text-[9px]">{{ activeStep.statLabel }}</span>
                        </div>
                        <h3 class="lp-h3 mt-5 max-w-md text-white">{{ activeStep.title }}</h3>
                        <p class="mt-3 max-w-md text-sm leading-relaxed text-slate-400">{{ activeStep.description }}</p>

                        <ul class="mt-6 space-y-2.5">
                            <li
                                v-for="bullet in activeStep.bullets"
                                :key="bullet"
                                class="flex items-start gap-2.5 text-[13px] text-slate-300"
                            >
                                <span class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border border-emerald-400/25 bg-emerald-400/10 text-emerald-300">
                                    <Icon name="check" :size="9" />
                                </span>
                                {{ bullet }}
                            </li>
                        </ul>

                        <div class="mt-7 flex flex-wrap items-center gap-4">
                            <div>
                                <p class="lp-mono text-2xl font-medium tracking-tight text-white">{{ activeStep.stat }}</p>
                                <p class="mt-1 text-[11px] text-slate-500">{{ activeStep.statLabel }}</p>
                            </div>
                            <button
                                v-if="activeStep.id === 'connect'"
                                type="button"
                                class="lp-btn lp-btn-ghost !py-2.5 text-xs"
                                @click="scrollToConnectors"
                            >
                                Jelajahi katalog
                                <Icon name="chevron-right" :size="14" />
                            </button>
                        </div>
                    </div>

                    <!-- Visuals -->
                    <div class="lp-inset relative overflow-hidden p-4 sm:p-5">
                        <div class="absolute inset-0 bg-[radial-gradient(70%_70%_at_50%_0%,rgba(99,102,241,0.12),transparent_75%)]" />

                        <!-- Connect visual -->
                        <div v-if="activeStep.id === 'connect'" class="relative">
                            <div class="flex items-center justify-between">
                                <p class="font-mono text-[9px] uppercase tracking-[0.18em] text-slate-500">Connector catalog</p>
                                <span class="lp-chip !py-0.5 !text-[8px]"><span class="lp-chip-dot text-emerald-400" /> 8 tersedia</span>
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <div
                                    v-for="connector in [
                                        { name: 'REST / JSON', icon: 'api', active: true },
                                        { name: 'PostgreSQL', icon: 'database', active: true },
                                        { name: 'CSV / Excel', icon: 'file', active: true },
                                        { name: 'Salesforce', icon: 'cloud', active: false },
                                    ]"
                                    :key="connector.name"
                                    class="flex items-center gap-2 rounded-lg border px-2.5 py-2 transition"
                                    :class="connector.active ? 'border-indigo-400/25 bg-indigo-500/[0.08]' : 'border-white/5 bg-white/[0.02]'"
                                >
                                    <span class="flex h-6 w-6 items-center justify-center rounded-md bg-white/[0.04] text-indigo-300">
                                        <Icon :name="connector.icon" :size="12" />
                                    </span>
                                    <span class="flex-1 text-[10px] font-medium text-slate-300">{{ connector.name }}</span>
                                    <span v-if="connector.active" class="text-emerald-400"><Icon name="check" :size="10" /></span>
                                </div>
                            </div>
                            <div class="mt-3 rounded-lg border border-white/5 bg-black/20 p-3">
                                <p class="font-mono text-[8px] uppercase tracking-wider text-slate-500">Connection test</p>
                                <div class="mt-2 flex items-center gap-2">
                                    <span class="lp-glow-dot" />
                                    <span class="text-[10px] text-slate-300">postgres.internal · 24 ms</span>
                                    <span class="ml-auto font-mono text-[8px] text-emerald-400">healthy</span>
                                </div>
                            </div>
                        </div>

                        <!-- Compose visual -->
                        <div v-else-if="activeStep.id === 'compose'" class="relative space-y-3">
                            <div class="flex items-center justify-between">
                                <p class="font-mono text-[9px] uppercase tracking-[0.18em] text-slate-500">Pipeline config</p>
                                <span class="lp-chip !py-0.5 !text-[8px]">JSON</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div class="rounded-lg border border-white/5 bg-black/20 p-2.5">
                                    <p class="font-mono text-[7px] uppercase tracking-wider text-slate-500">Source</p>
                                    <p class="mt-1 flex items-center gap-1.5 text-[10px] text-slate-200"><Icon name="database" :size="11" class="text-indigo-300" /> PostgreSQL</p>
                                </div>
                                <div class="rounded-lg border border-white/5 bg-black/20 p-2.5">
                                    <p class="font-mono text-[7px] uppercase tracking-wider text-slate-500">Destination</p>
                                    <p class="mt-1 flex items-center gap-1.5 text-[10px] text-slate-200"><Icon name="database" :size="11" class="text-cyan-300" /> orders_canonical</p>
                                </div>
                            </div>
                            <div class="rounded-lg border border-white/5 bg-black/20 p-3">
                                <div class="flex items-center justify-between font-mono text-[8px] uppercase tracking-wider text-slate-500">
                                    <span>Rows per run</span>
                                    <span class="text-indigo-300">2.000</span>
                                </div>
                                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/[0.06]">
                                    <div class="h-full w-[86%] rounded-full bg-gradient-to-r from-indigo-500 to-cyan-400" />
                                </div>
                                <div class="mt-1 flex justify-between font-mono text-[7px] text-slate-600">
                                    <span>1</span>
                                    <span>2.000</span>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div class="rounded-lg border border-white/5 bg-black/20 p-2.5">
                                    <p class="font-mono text-[7px] uppercase tracking-wider text-slate-500">Schedule</p>
                                    <p class="mt-1 text-[10px] text-slate-200">Daily · 02:00</p>
                                </div>
                                <div class="rounded-lg border border-white/5 bg-black/20 p-2.5">
                                    <p class="font-mono text-[7px] uppercase tracking-wider text-slate-500">Mapping</p>
                                    <p class="mt-1 text-[10px] text-slate-200">Auto-mapped</p>
                                </div>
                            </div>
                        </div>

                        <!-- Run visual -->
                        <div v-else-if="activeStep.id === 'run'" class="relative">
                            <div class="flex items-center justify-between">
                                <p class="font-mono text-[9px] uppercase tracking-[0.18em] text-slate-500">RunPipeline</p>
                                <span class="lp-chip !border-emerald-400/20 !bg-emerald-400/[0.06] !py-0.5 !text-[8px] !text-emerald-300">success</span>
                            </div>
                            <div class="mt-4 space-y-0">
                                <div
                                    v-for="(item, index) in [
                                        { label: 'Job queued', detail: 'database queue', state: 'done' },
                                        { label: 'Extract source', detail: '1.842 rows · 4.2s', state: 'done' },
                                        { label: 'Transform + load', detail: 'transaction · 500-row batches', state: 'done' },
                                        { label: 'Metrics refreshed', detail: 'dataset freshness updated', state: 'active' },
                                    ]"
                                    :key="item.label"
                                    class="relative flex gap-3 pb-5 last:pb-0"
                                >
                                    <div class="relative flex w-4 flex-col items-center">
                                        <span
                                            class="z-10 flex h-3.5 w-3.5 items-center justify-center rounded-full border"
                                            :class="item.state === 'done'
                                                ? 'border-emerald-400/40 bg-emerald-400/15 text-emerald-300'
                                                : 'border-indigo-400/40 bg-indigo-400/15 text-indigo-300'"
                                        >
                                            <Icon :name="item.state === 'done' ? 'check' : 'refresh'" :size="7" />
                                        </span>
                                        <span
                                            v-if="index < 3"
                                            class="absolute top-3.5 h-full w-px bg-gradient-to-b from-emerald-400/30 to-white/5"
                                        />
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[10px] font-medium text-slate-200">{{ item.label }}</p>
                                        <p class="mt-0.5 font-mono text-[8px] text-slate-500">{{ item.detail }}</p>
                                    </div>
                                    <span class="font-mono text-[7px] text-slate-600">{{ index + 1 }}/4</span>
                                </div>
                            </div>
                            <div class="mt-4 grid grid-cols-3 gap-2 border-t border-white/5 pt-3 text-center">
                                <div>
                                    <p class="font-mono text-[10px] text-white">12.4s</p>
                                    <p class="font-mono text-[6.5px] uppercase tracking-wider text-slate-500">duration</p>
                                </div>
                                <div>
                                    <p class="font-mono text-[10px] text-white">1.842</p>
                                    <p class="font-mono text-[6.5px] uppercase tracking-wider text-slate-500">records</p>
                                </div>
                                <div>
                                    <p class="font-mono text-[10px] text-white">0</p>
                                    <p class="font-mono text-[6.5px] uppercase tracking-wider text-slate-500">failed</p>
                                </div>
                            </div>
                        </div>

                        <!-- Observe visual -->
                        <div v-else class="relative">
                            <div class="flex items-center justify-between">
                                <p class="font-mono text-[9px] uppercase tracking-[0.18em] text-slate-500">Insights</p>
                                <span class="lp-chip !py-0.5 !text-[8px]">last 14 days</span>
                            </div>
                            <div class="mt-4 flex h-24 items-end gap-1.5">
                                <div
                                    v-for="(bar, index) in [35, 52, 44, 68, 58, 74, 62, 86, 72, 94, 66, 82, 76, 98]"
                                    :key="index"
                                    class="lp-bar flex-1"
                                    :style="{ '--h': `${bar}%`, '--d': `${index * 45}ms` }"
                                />
                            </div>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <div class="rounded-lg border border-white/5 bg-black/20 p-2.5">
                                    <p class="font-mono text-[7px] uppercase tracking-wider text-slate-500">Success rate</p>
                                    <p class="mt-1 font-mono text-sm text-white">98.7%</p>
                                </div>
                                <div class="rounded-lg border border-white/5 bg-black/20 p-2.5">
                                    <p class="font-mono text-[7px] uppercase tracking-wider text-slate-500">Avg latency</p>
                                    <p class="mt-1 font-mono text-sm text-white">1.8s</p>
                                </div>
                            </div>
                            <div class="mt-2 flex items-center gap-2 rounded-lg border border-amber-400/15 bg-amber-400/[0.05] px-2.5 py-2">
                                <Icon name="alert" :size="11" class="text-amber-300" />
                                <span class="flex-1 text-[8.5px] text-amber-100/90">Freshness threshold exceeded</span>
                                <span class="font-mono text-[7px] text-amber-300">open</span>
                            </div>
                        </div>
                    </div>
                </div>
            </Transition>
        </div>
    </div>
</template>
