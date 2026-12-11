<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import '../../css/landing.css';

import Icon from '@/Components/Ui/Icon.vue';
import BrandMark from '@/Components/Landing/BrandMark.vue';
import LandingNav from '@/Components/Landing/LandingNav.vue';
import HeroWorkspace from '@/Components/Landing/HeroWorkspace.vue';
import ConnectorMarquee from '@/Components/Landing/ConnectorMarquee.vue';
import WorkflowTabs from '@/Components/Landing/WorkflowTabs.vue';
import InsightsShowcase from '@/Components/Landing/InsightsShowcase.vue';
import CodeShowcase from '@/Components/Landing/CodeShowcase.vue';
import FaqAccordion from '@/Components/Landing/FaqAccordion.vue';
import LeadForm from '@/Components/Landing/LeadForm.vue';
import AnimatedNumber from '@/Components/Landing/AnimatedNumber.vue';

const page = usePage();
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));

const heroSection = ref(null);
const scrollProgress = ref(0);
let revealObserver;
let scrollFrame;
let pointerFrame;
let enableSpotlight = false;

const connectors = [
    {
        name: 'REST / JSON API',
        category: 'API',
        icon: 'api',
        description: 'Tarik data JSON dari endpoint HTTP dengan autentikasi token opsional.',
        status: 'Ingestion tersedia',
        live: true,
    },
    {
        name: 'PostgreSQL',
        category: 'Database',
        icon: 'database',
        description: 'Baca tabel dan view dari database PostgreSQL melalui koneksi read-only.',
        status: 'Ingestion tersedia',
        live: true,
    },
    {
        name: 'MySQL',
        category: 'Database',
        icon: 'database',
        description: 'Baca tabel dan view dari database MySQL tanpa mengubah sumber.',
        status: 'Ingestion tersedia',
        live: true,
    },
    {
        name: 'CSV / Excel',
        category: 'File',
        icon: 'file',
        description: 'Unggah file datar dan inferensikan skema secara otomatis.',
        status: 'Ingestion tersedia',
        live: true,
    },
    {
        name: 'SFTP',
        category: 'File',
        icon: 'folder',
        description: 'Ambil file dari server FTP aman sesuai jadwal yang ditentukan.',
        status: 'Roadmap',
        live: false,
    },
    {
        name: 'Webhook',
        category: 'Event',
        icon: 'bolt',
        description: 'Terima event bertanda tangan yang dikirim sistem eksternal.',
        status: 'Roadmap',
        live: false,
    },
    {
        name: 'Salesforce',
        category: 'SaaS',
        icon: 'cloud',
        description: 'Sinkronkan akun, peluang, dan objek kustom dari Salesforce.',
        status: 'Roadmap',
        live: false,
    },
    {
        name: 'Stripe',
        category: 'SaaS',
        icon: 'card',
        description: 'Ingest charge, invoice, dan event langganan dari Stripe.',
        status: 'Roadmap',
        live: false,
    },
];

const roles = [
    {
        icon: 'chart',
        title: 'Tim Data & Analytics',
        description: 'Konsolidasikan sumber yang tersebar, bangun dataset kanonik, dan jaga kualitas data sebelum dipakai untuk analisis.',
    },
    {
        icon: 'activity',
        title: 'Tim Operasi',
        description: 'Pantau status run, alert, dan kesegaran dataset tanpa menunggu laporan manual dari tim teknis.',
    },
    {
        icon: 'shield',
        title: 'Tim Compliance & Admin',
        description: 'Telusuri aktivitas kritis lewat audit trail dan kelola organisasi, anggota, serta akses workspace.',
    },
];

const footerLinks = [
    { label: 'Platform', target: 'platform' },
    { label: 'Alur kerja', target: 'workflow' },
    { label: 'Observability', target: 'insights' },
    { label: 'Konektor', target: 'connectors' },
    { label: 'FAQ', target: 'faq' },
];

const year = new Date().getFullYear();
const repositoryUrl = 'https://github.com/Jojonathan-GG/Syntexis';

function scrollTo(id) {
    const target = document.getElementById(id);

    if (!target) {
        return;
    }

    target.scrollIntoView({
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        block: 'start',
    });
    window.history.replaceState(null, '', `#${id}`);
}

function goTop() {
    window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    window.history.replaceState(null, '', window.location.pathname);
}

function updateScrollProgress() {
    const scrollable = document.documentElement.scrollHeight - window.innerHeight;
    scrollProgress.value = scrollable > 0 ? Math.min(window.scrollY / scrollable, 1) : 0;
}

function onScroll() {
    if (scrollFrame) {
        return;
    }

    scrollFrame = requestAnimationFrame(() => {
        updateScrollProgress();
        scrollFrame = null;
    });
}

function onHeroPointer(event) {
    if (!enableSpotlight || !heroSection.value || pointerFrame) {
        return;
    }

    pointerFrame = requestAnimationFrame(() => {
        const rect = heroSection.value.getBoundingClientRect();
        heroSection.value.style.setProperty('--mx', `${event.clientX - rect.left}px`);
        heroSection.value.style.setProperty('--my', `${event.clientY - rect.top}px`);
        pointerFrame = null;
    });
}

onMounted(() => {
    updateScrollProgress();
    window.addEventListener('scroll', onScroll, { passive: true });

    enableSpotlight =
        window.matchMedia('(pointer: fine)').matches &&
        !window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    revealObserver = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed');
                    revealObserver.unobserve(entry.target);
                }
            });
        },
        { threshold: 0.12, rootMargin: '0px 0px -8% 0px' }
    );

    document.querySelectorAll('.lp-page [data-reveal]').forEach((element) => revealObserver.observe(element));

    if (window.location.hash) {
        const target = document.querySelector(window.location.hash);

        if (target) {
            requestAnimationFrame(() => target.scrollIntoView({ block: 'start' }));
        }
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);
    revealObserver?.disconnect();
    cancelAnimationFrame(scrollFrame);
    cancelAnimationFrame(pointerFrame);
});
</script>

<template>
    <div id="top" class="lp-page">
        <Head title="Syntexis — Unified EAI">
            <meta
                name="description"
                content="Syntexis adalah platform integrasi data multi-tenant untuk menghubungkan sumber, menjalankan pipeline ETL berantrean, dan memantau kualitas dataset kanonik dalam satu workspace."
            />
            <meta name="theme-color" content="#05070e" />
            <meta property="og:title" content="Syntexis — Unified EAI" />
            <meta
                property="og:description"
                content="Fuse every system. Surface every insight. Pipeline ETL berantrean, dataset kanonik, dan observability dalam satu workspace."
            />
            <meta property="og:type" content="website" />
        </Head>

        <div class="lp-scroll-progress" :style="{ transform: `scaleX(${scrollProgress})` }" aria-hidden="true" />

        <LandingNav :is-authenticated="isAuthenticated" />

        <main>
            <!-- ============================ HERO ============================ -->
            <section
                ref="heroSection"
                class="relative overflow-hidden pb-16 pt-32 sm:pb-20 sm:pt-36 lg:pb-24 lg:pt-40"
                @pointermove="onHeroPointer"
            >
                <div class="absolute inset-0 -z-10">
                    <div class="lp-grid-bg" />
                    <div class="lp-aurora lp-aurora-a" />
                    <div class="lp-aurora lp-aurora-b" />
                    <div class="lp-aurora lp-aurora-c" />
                    <div class="lp-spotlight" />
                    <div class="lp-noise" />
                    <div class="lp-vignette" />
                </div>

                <div class="lp-container grid items-center gap-14 lg:grid-cols-[1.02fr_1.15fr] lg:gap-10 xl:gap-16">
                    <div class="relative">
                        <div class="lp-rise" style="--d: 40ms">
                            <span class="lp-chip !border-emerald-400/20 !bg-emerald-400/[0.06] !text-emerald-300">
                                <span class="lp-chip-dot" />
                                V0.1 BETA · LIVE DEMO
                            </span>
                        </div>

                        <h1 class="lp-display lp-rise mt-6 text-white" style="--d: 120ms">
                            Fuse every system.
                            <span class="mt-1 block">
                                <span class="lp-serif lp-gradient-text pr-1">Surface</span>
                                every insight.
                            </span>
                        </h1>

                        <p class="lp-lead lp-rise mt-6 max-w-xl" style="--d: 200ms">
                            Syntexis menyatukan koneksi sumber data, pipeline ETL berantrean, dataset kanonik,
                            dan observabilitas kualitas data dalam satu workspace multi-tenant.
                        </p>

                        <div class="lp-rise mt-8 flex flex-wrap items-center gap-3" style="--d: 280ms">
                            <Link v-if="isAuthenticated" :href="route('dashboard')" class="lp-btn lp-btn-primary !px-5 !py-3.5">
                                Buka dashboard
                                <Icon name="chevron-right" :size="16" />
                            </Link>
                            <Link v-else :href="route('login')" class="lp-btn lp-btn-primary !px-5 !py-3.5">
                                Buka workspace demo
                                <Icon name="chevron-right" :size="16" />
                            </Link>

                            <button type="button" class="lp-btn lp-btn-ghost !px-5 !py-3.5" @click="scrollTo('workflow')">
                                <span class="flex h-5 w-5 items-center justify-center rounded-full border border-white/15 bg-white/5">
                                    <Icon name="play" :size="9" />
                                </span>
                                Lihat cara kerjanya
                            </button>
                        </div>

                        <div class="lp-rise mt-5 flex flex-wrap items-center gap-3" style="--d: 340ms">
                            <div class="lp-inset flex items-center gap-2 px-3 py-2">
                                <Icon name="shield" :size="13" class="text-indigo-300" />
                                <p class="font-mono text-[10px] text-slate-400">
                                    Demo <span class="text-slate-200">admin@syntexis.test</span> · <span class="text-slate-200">password</span>
                                </p>
                            </div>
                            <p class="text-[11px] text-slate-500">Tanpa perlu menghubungkan data nyata.</p>
                        </div>

                        <div class="lp-rise mt-9 grid max-w-lg grid-cols-3 gap-4 border-t border-white/[0.09] pt-5" style="--d: 400ms">
                            <div>
                                <p class="lp-stat-value text-white"><AnimatedNumber :value="8" /></p>
                                <p class="mt-1.5 text-[10px] uppercase tracking-wider text-slate-500">Tipe konektor</p>
                            </div>
                            <div>
                                <p class="lp-stat-value text-white"><AnimatedNumber :value="2000" /></p>
                                <p class="mt-1.5 text-[10px] uppercase tracking-wider text-slate-500">Record / run</p>
                            </div>
                            <div>
                                <p class="lp-stat-value text-white"><AnimatedNumber :value="3" suffix="×" /></p>
                                <p class="mt-1.5 text-[10px] uppercase tracking-wider text-slate-500">Retry otomatis</p>
                            </div>
                        </div>
                    </div>

                    <div class="lp-rise relative" style="--d: 260ms">
                        <HeroWorkspace />
                    </div>
                </div>

                <div class="lp-container mt-16 hidden lg:block">
                    <div class="flex items-center gap-3 text-[10px] uppercase tracking-[0.2em] text-slate-600">
                        <span class="h-px w-10 bg-gradient-to-r from-indigo-400/60 to-transparent" />
                        Gulir untuk eksplorasi
                        <Icon name="arrow-down" :size="12" class="animate-bounce" />
                    </div>
                </div>
            </section>

            <!-- ========================= CONNECTORS ======================== -->
            <div class="relative border-y border-white/[0.06] bg-white/[0.012]">
                <div class="lp-container flex flex-col gap-4 py-4 sm:flex-row sm:items-center sm:gap-6">
                    <div class="flex shrink-0 items-center gap-3">
                        <span class="flex h-6 w-6 items-center justify-center rounded-md border border-indigo-400/20 bg-indigo-500/10 text-indigo-300">
                            <Icon name="plug" :size="12" />
                        </span>
                        <p class="font-mono text-[9px] uppercase tracking-[0.18em] text-slate-500">
                            Delapan konektor · satu model kanonik
                        </p>
                    </div>
                    <div class="min-w-0 flex-1">
                        <ConnectorMarquee />
                    </div>
                </div>
            </div>

            <!-- =========================== PLATFORM ======================== -->
            <section id="platform" class="lp-section lp-anchor overflow-hidden">
                <div class="lp-ornament-grid -z-10 opacity-70" />
                <div class="lp-container">
                    <div class="grid items-end gap-8 lg:grid-cols-[1.15fr_0.85fr]">
                        <div data-reveal>
                            <p class="lp-eyebrow">Mengapa Syntexis</p>
                            <h2 class="lp-h2 mt-4 max-w-xl text-white">
                                Ingestion tidak seharusnya memblokir pekerjaan Anda.
                            </h2>
                        </div>
                        <div data-reveal style="--reveal-delay: 100ms">
                            <p class="lp-lead max-w-md text-[15px]">
                                Arsitektur berantrean memisahkan proses berat dari permintaan web. Hasilnya:
                                antarmuka tetap responsif, pipeline tetap konsisten, dan setiap perubahan punya jejak.
                            </p>
                            <button
                                type="button"
                                class="mt-5 inline-flex items-center gap-2 text-sm font-semibold text-indigo-300 transition hover:text-indigo-200"
                                @click="scrollTo('architecture')"
                            >
                                Lihat arsitekturnya
                                <Icon name="chevron-right" :size="14" />
                            </button>
                        </div>
                    </div>

                    <div class="mt-10 grid gap-4 lg:grid-cols-12">
                        <article
                            data-reveal
                            class="lp-card lp-card-hover group relative overflow-hidden p-6 sm:p-8 lg:col-span-7"
                        >
                            <div class="absolute -right-24 -top-24 h-64 w-64 rounded-full bg-indigo-500/15 blur-3xl transition group-hover:bg-indigo-500/25" />
                            <div class="relative">
                                <div class="flex items-center justify-between">
                                    <span class="flex h-11 w-11 items-center justify-center rounded-xl border border-indigo-400/20 bg-indigo-500/10 text-indigo-300">
                                        <Icon name="bolt" :size="20" />
                                    </span>
                                    <span class="lp-chip">ASYNC BY DEFAULT</span>
                                </div>
                                <h3 class="mt-6 text-2xl font-semibold tracking-tight text-white">
                                    Antrean yang menjaga UI tetap cepat.
                                </h3>
                                <p class="mt-3 max-w-lg text-sm leading-relaxed text-slate-400">
                                    RunPipeline dieksekusi sebagai job asinkron melalui antrean database.
                                    Permintaan pengguna langsung merespons, sementara worker menangani ekstraksi,
                                    transformasi, dan pemuatan data.
                                </p>

                                <div class="mt-8 rounded-2xl border border-white/[0.07] bg-black/20 p-4 sm:p-5">
                                    <div class="flex items-center justify-between">
                                        <p class="font-mono text-[8px] uppercase tracking-[0.2em] text-slate-500">Request lifecycle</p>
                                        <span class="lp-chip !border-emerald-400/20 !bg-emerald-400/[0.06] !py-0.5 !text-[8px] !text-emerald-300">non-blocking</span>
                                    </div>
                                    <div class="mt-4 grid grid-cols-4 gap-2">
                                        <div
                                            v-for="(step, index) in [
                                                { label: 'Request', icon: 'api' },
                                                { label: 'Queue', icon: 'layers' },
                                                { label: 'Worker', icon: 'workflow' },
                                                { label: 'Dataset', icon: 'database' },
                                            ]"
                                            :key="step.label"
                                            class="relative"
                                        >
                                            <div class="flex flex-col items-center gap-2 rounded-xl border border-white/[0.07] bg-white/[0.02] px-1 py-3 text-center">
                                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-500/10 text-indigo-300">
                                                    <Icon :name="step.icon" :size="13" />
                                                </span>
                                                <span class="font-mono text-[7.5px] uppercase tracking-wider text-slate-400">{{ step.label }}</span>
                                            </div>
                                            <Icon
                                                v-if="index < 3"
                                                name="chevron-right"
                                                :size="11"
                                                class="absolute -right-1.5 top-1/2 -translate-y-1/2 text-slate-600"
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-5 flex flex-wrap gap-x-6 gap-y-2 font-mono text-[9px] text-slate-500">
                                    <span class="flex items-center gap-1.5"><span class="lp-glow-dot !h-1 !w-1" /> 3× retry</span>
                                    <span class="flex items-center gap-1.5"><span class="h-1 w-1 rounded-full bg-indigo-400" /> transaksi database</span>
                                    <span class="flex items-center gap-1.5"><span class="h-1 w-1 rounded-full bg-cyan-400" /> durasi tercatat</span>
                                </div>
                            </div>
                        </article>

                        <div class="grid gap-4 lg:col-span-5">
                            <article data-reveal style="--reveal-delay: 80ms" class="lp-card lp-card-hover p-6 sm:p-7">
                                <div class="flex items-start justify-between gap-4">
                                    <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-cyan-400/20 bg-cyan-400/10 text-cyan-300">
                                        <Icon name="database" :size="18" />
                                    </span>
                                    <span class="lp-mono text-[9px] uppercase tracking-[0.18em] text-slate-600">01 / model</span>
                                </div>
                                <h3 class="mt-5 text-xl font-semibold tracking-tight text-white">Canonical by design</h3>
                                <p class="mt-2.5 text-sm leading-relaxed text-slate-400">
                                    Setiap sumber dipetakan ke dataset kanonik dengan skema terinferensi,
                                    jumlah record, dan tingkat kesegaran yang terlacak.
                                </p>
                                <div class="mt-5 flex items-center justify-between border-t border-white/[0.07] pt-4">
                                    <span class="font-mono text-[9px] uppercase tracking-wider text-slate-500">Batas per run</span>
                                    <span class="font-mono text-sm text-white">1 – 2.000</span>
                                </div>
                            </article>

                            <article data-reveal style="--reveal-delay: 140ms" class="lp-card lp-card-hover p-6 sm:p-7">
                                <div class="flex items-start justify-between gap-4">
                                    <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-emerald-400/20 bg-emerald-400/10 text-emerald-300">
                                        <Icon name="activity" :size="18" />
                                    </span>
                                    <span class="lp-mono text-[9px] uppercase tracking-[0.18em] text-slate-600">02 / insight</span>
                                </div>
                                <h3 class="mt-5 text-xl font-semibold tracking-tight text-white">Observable end-to-end</h3>
                                <p class="mt-2.5 text-sm leading-relaxed text-slate-400">
                                    Metrik, grafik 14 hari, alert, dan jejak audit tersaji dalam satu tampilan
                                    yang bisa langsung ditindaklanjuti.
                                </p>
                                <div class="mt-5 flex items-end justify-between border-t border-white/[0.07] pt-4">
                                    <span class="font-mono text-[9px] uppercase tracking-wider text-slate-500">Setiap mutasi</span>
                                    <span class="flex items-center gap-1.5 font-mono text-[10px] text-emerald-300">
                                        <Icon name="check" :size="10" /> tercatat
                                    </span>
                                </div>
                            </article>
                        </div>
                    </div>
                </div>
            </section>

            <!-- =========================== WORKFLOW ======================== -->
            <section id="workflow" class="lp-section lp-anchor relative">
                <div class="absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-white/10 to-transparent" />
                <div class="lp-container">
                    <div class="grid items-end gap-8 lg:grid-cols-[1.05fr_0.95fr]">
                        <div data-reveal>
                            <p class="lp-eyebrow">Alur kerja</p>
                            <h2 class="lp-h2 mt-4 max-w-xl text-white">
                                Dari koneksi mentah ke insight yang bisa dipercaya.
                            </h2>
                        </div>
                        <p data-reveal style="--reveal-delay: 100ms" class="lp-lead max-w-md text-[15px] lg:justify-self-end">
                            Empat langkah, satu alur yang konsisten. Setiap tahap menyimpan konteksnya sendiri
                            sehingga eksekusi bisa diaudit dan diulang dengan yakin.
                        </p>
                    </div>

                    <div class="mt-10" data-reveal>
                        <WorkflowTabs />
                    </div>
                </div>
            </section>

            <!-- ========================= CAPABILITIES ====================== -->
            <section id="capabilities" class="lp-section lp-anchor relative overflow-hidden">
                <div class="absolute inset-0 -z-10 bg-[radial-gradient(50%_50%_at_50%_50%,rgba(99,102,241,0.07),transparent_75%)]" />
                <div class="lp-container">
                    <div class="mx-auto max-w-2xl text-center" data-reveal>
                        <p class="lp-eyebrow !justify-center">Kapabilitas</p>
                        <h2 class="lp-h2 mt-4 text-white">Detail kecil yang membuat data bisa dipercaya.</h2>
                        <p class="lp-lead mt-4 text-[15px]">
                            Bukan hanya memindahkan data. Syntexis menjaga batas tenant, merekam aktivitas,
                            dan menyajikan kesehatan pipeline tanpa menambah dependensi berat.
                        </p>
                    </div>

                    <div class="mt-10 grid gap-4 sm:grid-cols-6 lg:grid-cols-12">
                        <!-- Multi tenant -->
                        <article data-reveal class="lp-card lp-card-hover relative overflow-hidden p-6 sm:col-span-6 lg:col-span-5 lg:p-7">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-indigo-400/20 bg-indigo-500/10 text-indigo-300">
                                <Icon name="shield" :size="18" />
                            </span>
                            <h3 class="mt-5 text-lg font-semibold tracking-tight text-white">Multi-tenant isolation</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-400">
                                Global scope Eloquent memastikan data antar organisasi tidak pernah tercampur,
                                termasuk saat job berjalan tanpa sesi pengguna.
                            </p>
                            <div class="mt-6 grid grid-cols-2 gap-2">
                                <div class="rounded-xl border border-emerald-400/20 bg-emerald-400/[0.04] p-3">
                                    <p class="font-mono text-[8px] uppercase tracking-wider text-emerald-300/80">Workspace A</p>
                                    <div class="mt-2 space-y-1.5">
                                        <div class="h-1 w-4/5 rounded-full bg-emerald-400/30" />
                                        <div class="h-1 w-3/5 rounded-full bg-emerald-400/20" />
                                    </div>
                                    <p class="mt-2 font-mono text-[8px] text-emerald-300">scoped</p>
                                </div>
                                <div class="rounded-xl border border-cyan-400/20 bg-cyan-400/[0.04] p-3">
                                    <p class="font-mono text-[8px] uppercase tracking-wider text-cyan-300/80">Workspace B</p>
                                    <div class="mt-2 space-y-1.5">
                                        <div class="h-1 w-3/5 rounded-full bg-cyan-400/30" />
                                        <div class="h-1 w-4/5 rounded-full bg-cyan-400/20" />
                                    </div>
                                    <p class="mt-2 font-mono text-[8px] text-cyan-300">scoped</p>
                                </div>
                            </div>
                        </article>

                        <!-- Audit -->
                        <article data-reveal style="--reveal-delay: 70ms" class="lp-card lp-card-hover p-6 sm:col-span-3 lg:col-span-4 lg:p-7">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-amber-400/20 bg-amber-400/10 text-amber-300">
                                <Icon name="file" :size="18" />
                            </span>
                            <h3 class="mt-5 text-lg font-semibold tracking-tight text-white">Audit trail</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-400">
                                AuditService merekam create, update, delete, uji koneksi, eksekusi, dan acknowledgement alert.
                            </p>
                            <div class="mt-5 space-y-2">
                                <div
                                    v-for="entry in [
                                        { action: 'pipeline.run', user: 'admin@syntexis.test' },
                                        { action: 'connection.tested', user: 'analyst@syntexis.test' },
                                        { action: 'alert.acknowledged', user: 'admin@syntexis.test' },
                                    ]"
                                    :key="entry.action"
                                    class="flex items-center gap-2 rounded-lg border border-white/[0.05] bg-black/20 px-2.5 py-1.5"
                                >
                                    <span class="h-1 w-1 rounded-full bg-amber-300" />
                                    <span class="flex-1 font-mono text-[7.5px] text-slate-300">{{ entry.action }}</span>
                                    <span class="max-w-[6rem] truncate font-mono text-[7px] text-slate-600">{{ entry.user }}</span>
                                </div>
                            </div>
                        </article>

                        <!-- Command palette -->
                        <article data-reveal style="--reveal-delay: 140ms" class="lp-card lp-card-hover flex flex-col p-6 sm:col-span-3 lg:col-span-3 lg:p-6">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-violet-400/20 bg-violet-400/10 text-violet-300">
                                <Icon name="command" :size="18" />
                            </span>
                            <h3 class="mt-5 text-lg font-semibold tracking-tight text-white">Command palette</h3>
                            <p class="mt-2 flex-1 text-sm leading-relaxed text-slate-400">
                                Berpindah halaman dan menjalankan aksi lewat satu pintu.
                            </p>
                            <div class="mt-5 flex items-center gap-1.5 rounded-lg border border-white/10 bg-black/25 px-2.5 py-2">
                                <span class="rounded border border-white/15 bg-white/[0.04] px-1.5 py-0.5 font-mono text-[8px] text-slate-300">⌘</span>
                                <span class="rounded border border-white/15 bg-white/[0.04] px-1.5 py-0.5 font-mono text-[8px] text-slate-300">K</span>
                                <span class="ml-auto font-mono text-[7.5px] text-slate-600">jump to</span>
                            </div>
                        </article>

                        <!-- Charts -->
                        <article data-reveal style="--reveal-delay: 70ms" class="lp-card lp-card-hover p-6 sm:col-span-3 lg:col-span-4 lg:p-7">
                            <div class="flex items-start justify-between">
                                <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-cyan-400/20 bg-cyan-400/10 text-cyan-300">
                                    <Icon name="chart" :size="18" />
                                </span>
                                <span class="lp-chip !py-0.5 !text-[8px]">SVG + CSS</span>
                            </div>
                            <h3 class="mt-5 text-lg font-semibold tracking-tight text-white">Grafik yang ringan</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-400">
                                Sparkline, bar chart, dan donut dibangun tanpa library grafik pihak ketiga.
                            </p>
                            <svg viewBox="0 0 200 56" class="mt-5 h-14 w-full" fill="none" aria-hidden="true">
                                <defs>
                                    <linearGradient id="sparkFill" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#22d3ee" stop-opacity="0.32" />
                                        <stop offset="100%" stop-color="#22d3ee" stop-opacity="0" />
                                    </linearGradient>
                                </defs>
                                <path d="M2 42 L22 34 L42 38 L62 24 L82 30 L102 16 L122 22 L142 10 L162 18 L182 6 L198 12 L198 56 L2 56 Z" fill="url(#sparkFill)" />
                                <path d="M2 42 L22 34 L42 38 L62 24 L82 30 L102 16 L122 22 L142 10 L162 18 L182 6 L198 12" stroke="#22d3ee" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </article>

                        <!-- Dark mode -->
                        <article data-reveal style="--reveal-delay: 140ms" class="lp-card lp-card-hover p-6 sm:col-span-3 lg:col-span-4 lg:p-7">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-400/20 bg-slate-400/10 text-slate-300">
                                <Icon name="moon" :size="18" />
                            </span>
                            <h3 class="mt-5 text-lg font-semibold tracking-tight text-white">Dark mode yang konsisten</h3>
                            <p class="mt-2 text-sm leading-relaxed text-slate-400">
                                Tema tersimpan di localStorage dan diterapkan di seluruh permukaan aplikasi.
                            </p>
                            <div class="mt-5 flex items-center gap-3 rounded-xl border border-white/[0.07] bg-black/20 p-2.5">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-white/10 text-amber-300">
                                    <Icon name="sun" :size="13" />
                                </span>
                                <div class="relative h-5 w-9 rounded-full bg-indigo-500/80">
                                    <span class="absolute right-0.5 top-0.5 h-4 w-4 rounded-full bg-white shadow" />
                                </div>
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-indigo-500/15 text-indigo-300">
                                    <Icon name="moon" :size="13" />
                                </span>
                                <span class="ml-auto font-mono text-[7.5px] text-slate-600">persisted</span>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- =========================== INSIGHTS ======================== -->
            <section id="insights" class="lp-section lp-anchor relative overflow-hidden">
                <div class="absolute inset-0 -z-10">
                    <div class="lp-ornament-grid opacity-60" />
                    <div class="absolute left-1/2 top-1/2 h-[30rem] w-[30rem] -translate-x-1/2 -translate-y-1/2 rounded-full bg-indigo-500/[0.06] blur-3xl" />
                </div>
                <div class="lp-container grid items-center gap-12 lg:grid-cols-[0.85fr_1.15fr] lg:gap-16">
                    <div data-reveal="left">
                        <p class="lp-eyebrow">Observability</p>
                        <h2 class="lp-h2 mt-4 text-white">
                            Bukan sekadar dashboard.
                            <span class="lp-serif lp-gradient-text">Sistem peringatan dini.</span>
                        </h2>
                        <p class="lp-lead mt-5 text-[15px]">
                            Lihat volume run, keandalan pipeline, distribusi status, dan kesegaran dataset
                            dalam satu pandangan. Ketika ada yang melenceng, tim tahu sebelum data dipakai.
                        </p>

                        <ul class="mt-7 space-y-3">
                            <li
                                v-for="item in [
                                    { icon: 'chart', text: 'Grafik aktivitas 14 hari dan sparkline metrik' },
                                    { icon: 'bell', text: 'Alert dengan acknowledgement tanpa reload' },
                                    { icon: 'shield', text: 'Jejak audit per organisasi dan pengguna' },
                                    { icon: 'bolt', text: 'Metrik diperbarui otomatis setelah setiap run' },
                                ]"
                                :key="item.text"
                                class="flex items-start gap-3 text-[13px] text-slate-300"
                            >
                                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg border border-white/[0.08] bg-white/[0.03] text-indigo-300">
                                    <Icon :name="item.icon" :size="12" />
                                </span>
                                {{ item.text }}
                            </li>
                        </ul>

                        <div class="mt-8 flex flex-wrap items-center gap-3">
                            <Link :href="isAuthenticated ? route('insights.index') : route('login')" class="lp-btn lp-btn-primary">
                                {{ isAuthenticated ? 'Buka halaman insight' : 'Lihat insight demo' }}
                                <Icon name="chevron-right" :size="15" />
                            </Link>
                            <span class="font-mono text-[9px] uppercase tracking-wider text-slate-600">tanpa library grafik</span>
                        </div>
                    </div>

                    <div data-reveal="right" style="--reveal-delay: 120ms">
                        <InsightsShowcase />
                    </div>
                </div>
            </section>

            <!-- ========================= ARCHITECTURE ====================== -->
            <section id="architecture" class="lp-section lp-anchor relative">
                <div class="lp-container">
                    <div class="grid items-end gap-8 lg:grid-cols-[1.05fr_0.95fr]">
                        <div data-reveal>
                            <p class="lp-eyebrow">Arsitektur</p>
                            <h2 class="lp-h2 mt-4 max-w-xl text-white">
                                Antrean yang menjaga UI tetap cepat.
                            </h2>
                        </div>
                        <p data-reveal style="--reveal-delay: 100ms" class="lp-lead max-w-md text-[15px] lg:justify-self-end">
                            Laravel menangani routing dan validasi, antrean database memegang job,
                            dan worker mengeksekusi RunPipeline di dalam transaksi. Semuanya bisa ditelusuri.
                        </p>
                    </div>

                    <div class="mt-10 grid items-start gap-5 lg:grid-cols-[1.1fr_0.9fr]">
                        <div data-reveal="left">
                            <CodeShowcase />
                        </div>

                        <div data-reveal="right" style="--reveal-delay: 100ms" class="space-y-4">
                            <div class="lp-card p-5">
                                <p class="font-mono text-[8px] uppercase tracking-[0.2em] text-slate-500">Execution path</p>
                                <div class="mt-4 space-y-0">
                                    <div
                                        v-for="(step, index) in [
                                            { label: 'Browser', detail: 'Vue 3 + Inertia visit', icon: 'grid' },
                                            { label: 'Laravel', detail: 'validate · dispatch', icon: 'workflow' },
                                            { label: 'Database queue', detail: 'job tersimpan aman', icon: 'layers' },
                                            { label: 'Worker', detail: 'RunPipeline::handle()', icon: 'bolt' },
                                            { label: 'Insight', detail: 'metrics · audit · alert', icon: 'chart' },
                                        ]"
                                        :key="step.label"
                                        class="relative flex items-center gap-3 pb-4 last:pb-0"
                                    >
                                        <span class="z-10 flex h-8 w-8 items-center justify-center rounded-lg border border-indigo-400/20 bg-indigo-500/10 text-indigo-300">
                                            <Icon :name="step.icon" :size="13" />
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-[11px] font-medium text-slate-200">{{ step.label }}</p>
                                            <p class="font-mono text-[7.5px] text-slate-500">{{ step.detail }}</p>
                                        </div>
                                        <span class="font-mono text-[7px] text-slate-600">{{ String(index + 1).padStart(2, '0') }}</span>
                                        <span
                                            v-if="index < 4"
                                            class="absolute left-[0.95rem] top-8 h-[calc(100%-1.6rem)] w-px bg-gradient-to-b from-indigo-400/25 to-white/5"
                                        />
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-2">
                                <div class="lp-card p-3 text-center">
                                    <p class="lp-mono text-lg text-white"><AnimatedNumber :value="3" suffix="×" /></p>
                                    <p class="mt-1 font-mono text-[6.5px] uppercase tracking-wider text-slate-500">retry</p>
                                </div>
                                <div class="lp-card p-3 text-center">
                                    <p class="lp-mono text-lg text-white"><AnimatedNumber :value="500" /></p>
                                    <p class="mt-1 font-mono text-[6.5px] uppercase tracking-wider text-slate-500">batch rows</p>
                                </div>
                                <div class="lp-card p-3 text-center">
                                    <p class="lp-mono text-lg text-white"><AnimatedNumber :value="2000" /></p>
                                    <p class="mt-1 font-mono text-[6.5px] uppercase tracking-wider text-slate-500">max rows</p>
                                </div>
                            </div>

                            <div class="flex items-start gap-2.5 rounded-xl border border-indigo-400/15 bg-indigo-500/[0.04] p-3.5">
                                <Icon name="info" :size="13" class="mt-0.5 text-indigo-300" />
                                <p class="text-[11px] leading-relaxed text-slate-400">
                                    Record dimasukkan dalam batch 500 baris di dalam satu transaksi. Jika terjadi kegagalan,
                                    status run berubah menjadi <span class="font-mono text-slate-300">failed</span> beserta pesan galatnya.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- =========================== CONNECTORS ====================== -->
            <section id="connectors" class="lp-section lp-anchor relative overflow-hidden">
                <div class="absolute inset-0 -z-10 bg-[radial-gradient(60%_50%_at_50%_0%,rgba(34,211,238,0.05),transparent_70%)]" />
                <div class="lp-container">
                    <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                        <div data-reveal class="max-w-xl">
                            <p class="lp-eyebrow">Konektor</p>
                            <h2 class="lp-h2 mt-4 text-white">Delapan pintu masuk. Satu kebenaran data.</h2>
                            <p class="lp-lead mt-4 text-[15px]">
                                Katalog konektor menyesuaikan formulir secara otomatis. Mulai dari API dan database,
                                hingga file, event, dan aplikasi SaaS.
                            </p>
                        </div>
                        <div data-reveal style="--reveal-delay: 100ms" class="flex flex-wrap items-center gap-2">
                            <span class="lp-chip !border-emerald-400/20 !bg-emerald-400/[0.06] !text-emerald-300">
                                <span class="lp-chip-dot" /> Ingestion nyata: REST, CSV, SQL
                            </span>
                            <span class="lp-chip">4 konektor dalam roadmap</span>
                        </div>
                    </div>

                    <div class="mt-10 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <article
                            v-for="(connector, index) in connectors"
                            :key="connector.name"
                            data-reveal
                            :style="{ '--reveal-delay': `${(index % 4) * 55}ms` }"
                            class="lp-card lp-card-hover group relative p-5"
                        >
                            <div class="flex items-start justify-between">
                                <span class="flex h-9 w-9 items-center justify-center rounded-lg border border-white/[0.08] bg-white/[0.03] text-indigo-300 transition group-hover:border-indigo-400/30 group-hover:bg-indigo-500/10">
                                    <Icon :name="connector.icon" :size="16" />
                                </span>
                                <span class="font-mono text-[8px] text-slate-600">{{ String(index + 1).padStart(2, '0') }}</span>
                            </div>
                            <p class="mt-4 font-mono text-[7.5px] uppercase tracking-[0.16em] text-slate-500">{{ connector.category }}</p>
                            <h3 class="mt-1.5 text-[15px] font-semibold tracking-tight text-white">{{ connector.name }}</h3>
                            <p class="mt-2 text-[12px] leading-relaxed text-slate-400">{{ connector.description }}</p>
                            <div class="mt-4 flex items-center justify-between border-t border-white/[0.06] pt-3">
                                <span
                                    class="flex items-center gap-1.5 font-mono text-[7.5px] uppercase tracking-wider"
                                    :class="connector.live ? 'text-emerald-300' : 'text-slate-500'"
                                >
                                    <span class="h-1 w-1 rounded-full" :class="connector.live ? 'bg-emerald-400' : 'bg-slate-600'" />
                                    {{ connector.status }}
                                </span>
                                <Icon
                                    :name="connector.live ? 'check' : 'clock'"
                                    :size="10"
                                    :class="connector.live ? 'text-emerald-400' : 'text-slate-600'"
                                />
                            </div>
                        </article>
                    </div>

                    <div data-reveal class="mt-4 flex flex-col items-start justify-between gap-4 rounded-2xl border border-white/[0.08] bg-white/[0.015] p-5 sm:flex-row sm:items-center">
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 flex h-8 w-8 items-center justify-center rounded-lg border border-amber-400/20 bg-amber-400/10 text-amber-300">
                                <Icon name="info" :size="14" />
                            </span>
                            <div>
                                <p class="text-[13px] font-medium text-slate-200">Roadmap yang jujur</p>
                                <p class="mt-1 max-w-2xl text-[12px] leading-relaxed text-slate-500">
                                    SFTP, webhook, Salesforce, dan Stripe sudah memiliki katalog dan formulir,
                                    tetapi ingestion nyatanya belum aktif pada versi beta ini.
                                </p>
                            </div>
                        </div>
                        <Link
                            :href="isAuthenticated ? route('connections.index') : route('login')"
                            class="lp-btn lp-btn-ghost !py-2.5 text-xs"
                        >
                            Buka katalog
                            <Icon name="chevron-right" :size="13" />
                        </Link>
                    </div>
                </div>
            </section>

            <!-- ============================= ROLES ========================= -->
            <section class="relative overflow-hidden border-y border-white/[0.06] bg-white/[0.012] py-20 sm:py-24">
                <div class="lp-ornament-grid opacity-50" />
                <div class="lp-container relative">
                    <div class="mx-auto max-w-3xl text-center" data-reveal>
                        <p class="lp-eyebrow !justify-center">Untuk siapa</p>
                        <p class="lp-statement mt-5 text-white">
                            Bukan sekadar ETL.
                            <span class="lp-serif lp-gradient-text">Ini lapisan kepercayaan</span>
                            untuk data Anda.
                        </p>
                    </div>

                    <div class="mt-10 grid gap-4 sm:grid-cols-3">
                        <article
                            v-for="(role, index) in roles"
                            :key="role.title"
                            data-reveal
                            :style="{ '--reveal-delay': `${index * 80}ms` }"
                            class="lp-card lp-card-hover p-6"
                        >
                            <span class="flex h-9 w-9 items-center justify-center rounded-lg border border-indigo-400/20 bg-indigo-500/10 text-indigo-300">
                                <Icon :name="role.icon" :size="16" />
                            </span>
                            <h3 class="mt-4 text-[15px] font-semibold tracking-tight text-white">{{ role.title }}</h3>
                            <p class="mt-2 text-[12.5px] leading-relaxed text-slate-400">{{ role.description }}</p>
                        </article>
                    </div>
                </div>
            </section>

            <!-- ============================== FAQ ========================== -->
            <section id="faq" class="lp-section lp-anchor relative">
                <div class="lp-container grid gap-10 lg:grid-cols-[0.78fr_1.22fr] lg:gap-14">
                    <div data-reveal="left" class="lg:sticky lg:top-28 lg:self-start">
                        <p class="lp-eyebrow">FAQ</p>
                        <h2 class="lp-h2 mt-4 text-white">Pertanyaan yang sering diajukan.</h2>
                        <p class="lp-lead mt-4 text-[15px]">
                            Jawaban di bawah mengikuti kondisi aktual versi beta, termasuk batasan yang masih ada.
                        </p>
                        <button
                            type="button"
                            class="lp-btn lp-btn-ghost mt-6 !py-2.5 text-xs"
                            @click="scrollTo('access')"
                        >
                            Tanya lewat form
                            <Icon name="chevron-right" :size="13" />
                        </button>
                    </div>

                    <div data-reveal="right" style="--reveal-delay: 100ms">
                        <FaqAccordion />
                    </div>
                </div>
            </section>

            <!-- ============================ ACCESS ========================= -->
            <section id="access" class="lp-section lp-anchor relative overflow-hidden pt-0">
                <div class="lp-container">
                    <div class="lp-card lp-card-glow relative overflow-hidden">
                        <div class="absolute inset-0 bg-[radial-gradient(70%_70%_at_15%_0%,rgba(99,102,241,0.16),transparent_65%),radial-gradient(50%_50%_at_90%_100%,rgba(34,211,238,0.09),transparent_70%)]" />
                        <div class="relative grid gap-10 p-6 sm:p-9 lg:grid-cols-[1fr_0.95fr] lg:gap-14 lg:p-12">
                            <div data-reveal="left" class="flex flex-col justify-center">
                                <p class="lp-eyebrow">Mulai sekarang</p>
                                <h2 class="lp-h2 mt-4 max-w-md text-white">
                                    Mulai dari satu pipeline.
                                    <span class="lp-serif lp-gradient-text">Rasakan bedanya.</span>
                                </h2>
                                <p class="lp-lead mt-4 max-w-md text-[15px]">
                                    Masuk ke workspace demo yang sudah terisi, atau buat ruang kerja baru
                                    untuk tim Anda. Tidak perlu menyiapkan sumber data nyata untuk mencoba.
                                </p>

                                <div class="mt-7 flex flex-wrap gap-3">
                                    <Link v-if="isAuthenticated" :href="route('dashboard')" class="lp-btn lp-btn-primary !px-5 !py-3">
                                        Buka dashboard
                                        <Icon name="chevron-right" :size="15" />
                                    </Link>
                                    <template v-else>
                                        <Link :href="route('register')" class="lp-btn lp-btn-primary !px-5 !py-3">
                                            Buat workspace
                                            <Icon name="chevron-right" :size="15" />
                                        </Link>
                                        <Link :href="route('login')" class="lp-btn lp-btn-ghost !px-5 !py-3">
                                            Masuk sebagai demo
                                        </Link>
                                    </template>
                                </div>

                                <div class="mt-7 rounded-xl border border-white/[0.08] bg-black/20 p-4">
                                    <p class="font-mono text-[8px] uppercase tracking-[0.18em] text-slate-500">Akun demo</p>
                                    <div class="mt-2 grid gap-1.5 font-mono text-[11px] sm:grid-cols-2">
                                        <p class="text-slate-400">admin@<span class="text-slate-200">syntexis.test</span></p>
                                        <p class="text-slate-400">password: <span class="text-slate-200">password</span></p>
                                        <p class="text-slate-400">analyst@<span class="text-slate-200">syntexis.test</span></p>
                                        <p class="text-slate-400">password: <span class="text-slate-200">password</span></p>
                                    </div>
                                </div>

                                <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 font-mono text-[8px] uppercase tracking-wider text-slate-600">
                                    <span class="flex items-center gap-1.5"><Icon name="check" :size="9" class="text-emerald-400" /> Laravel 13</span>
                                    <span class="flex items-center gap-1.5"><Icon name="check" :size="9" class="text-emerald-400" /> Inertia 2</span>
                                    <span class="flex items-center gap-1.5"><Icon name="check" :size="9" class="text-emerald-400" /> Vue 3.5</span>
                                    <span class="flex items-center gap-1.5"><Icon name="check" :size="9" class="text-emerald-400" /> Tailwind 3.4</span>
                                </div>
                            </div>

                            <div data-reveal="right" style="--reveal-delay: 100ms">
                                <LeadForm />
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <!-- ============================== FOOTER ========================== -->
        <footer class="relative border-t border-white/[0.07] bg-[#04060c]">
            <div class="lp-container py-12 sm:py-14">
                <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-[1.4fr_0.8fr_0.8fr_1fr]">
                    <div>
                        <a
                            href="#top"
                            class="inline-flex items-center gap-2.5 rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-indigo-400"
                            @click.prevent="goTop"
                        >
                            <BrandMark :size="34" />
                            <span class="flex flex-col leading-none">
                                <span class="text-base font-bold tracking-[-0.035em] text-white">Syntexis</span>
                                <span class="lp-mono mt-1 text-[8px] uppercase tracking-[0.24em] text-indigo-300/70">Unified EAI</span>
                            </span>
                        </a>
                        <p class="mt-4 max-w-xs text-[12.5px] leading-relaxed text-slate-500">
                            Platform integrasi data multi-tenant untuk koneksi, pipeline ETL berantrean,
                            dataset kanonik, dan observability.
                        </p>
                        <span class="lp-chip mt-4 !border-emerald-400/20 !bg-emerald-400/[0.05] !text-emerald-300">
                            <span class="lp-chip-dot" /> v0.1 beta · research prototype
                        </span>
                    </div>

                    <div>
                        <p class="font-mono text-[8px] uppercase tracking-[0.2em] text-slate-500">Produk</p>
                        <ul class="mt-4 space-y-2.5">
                            <li v-for="link in footerLinks" :key="link.target">
                                <a
                                    :href="`#${link.target}`"
                                    class="text-[12.5px] text-slate-400 transition hover:text-white"
                                    @click.prevent="scrollTo(link.target)"
                                >
                                    {{ link.label }}
                                </a>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <p class="font-mono text-[8px] uppercase tracking-[0.2em] text-slate-500">Mulai</p>
                        <ul class="mt-4 space-y-2.5">
                            <li>
                                <Link :href="route('login')" class="text-[12.5px] text-slate-400 transition hover:text-white">Masuk</Link>
                            </li>
                            <li>
                                <Link :href="route('register')" class="text-[12.5px] text-slate-400 transition hover:text-white">Buat workspace</Link>
                            </li>
                            <li>
                                <a
                                    :href="repositoryUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 text-[12.5px] text-slate-400 transition hover:text-white"
                                >
                                    Repositori GitHub
                                    <Icon name="external" :size="11" />
                                </a>
                            </li>
                            <li>
                                <button type="button" class="text-[12.5px] text-slate-400 transition hover:text-white" @click="scrollTo('access')">
                                    Minta akses awal
                                </button>
                            </li>
                        </ul>
                    </div>

                    <div>
                        <p class="font-mono text-[8px] uppercase tracking-[0.2em] text-slate-500">Dibangun dengan</p>
                        <div class="mt-4 flex flex-wrap gap-1.5">
                            <span v-for="tech in ['Laravel 13', 'PHP 8.3+', 'Inertia 2', 'Vue 3.5', 'Tailwind 3.4', 'PHPUnit 12.5']" :key="tech" class="lp-chip !text-[9px]">
                                {{ tech }}
                            </span>
                        </div>
                        <p class="mt-4 text-[11px] leading-relaxed text-slate-600">
                            Visualisasi dibangun dengan SVG dan CSS sederhana agar tetap ringan.
                        </p>
                    </div>
                </div>

                <div class="mt-10 flex flex-col gap-4 border-t border-white/[0.06] pt-6 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-[11px] text-slate-600">© {{ year }} Syntexis. Enterprise integration intelligence.</p>
                    <div class="flex items-center gap-4">
                        <span class="font-mono text-[9px] uppercase tracking-wider text-slate-700">Built for observability</span>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-white/[0.03] px-2.5 py-1.5 font-mono text-[9px] text-slate-400 transition hover:border-indigo-400/40 hover:text-white"
                            @click="goTop"
                        >
                            Ke atas
                            <Icon name="arrow-up" :size="10" />
                        </button>
                    </div>
                </div>
            </div>
        </footer>
    </div>
</template>
