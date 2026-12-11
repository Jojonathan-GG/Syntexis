<script setup>
import Icon from '@/Components/Ui/Icon.vue';

const bars = [42, 56, 48, 70, 62, 78, 66, 84, 74, 92, 68, 88, 76, 96];
const navIcons = ['grid', 'plug', 'workflow', 'database', 'chart', 'shield'];
const runs = [
    { name: 'salesforce-orders', status: 'success', records: '1.842', time: '12.4s' },
    { name: 'stripe-invoices', status: 'success', records: '640', time: '4.1s' },
    { name: 'erp-customers', status: 'running', records: '1.120', time: '18.7s' },
];
</script>

<template>
    <div class="relative">
        <div class="absolute -inset-8 -z-10 rounded-[3rem] bg-[radial-gradient(55%_55%_at_50%_45%,rgba(99,102,241,0.28),transparent_75%)] blur-2xl" />

        <div class="lp-window">
            <!-- Window chrome -->
            <div class="lp-window-bar">
                <span class="lp-window-dot bg-rose-400/70" />
                <span class="lp-window-dot bg-amber-300/70" />
                <span class="lp-window-dot bg-emerald-400/70" />
                <div class="ml-2 flex min-w-0 flex-1 items-center gap-2 rounded-md border border-white/5 bg-black/20 px-2 py-1">
                    <Icon name="shield" :size="11" class="hidden text-emerald-400 sm:block" />
                    <p class="truncate font-mono text-[9px] text-slate-500">
                        app.syntexis.io / northwind-industries / overview
                    </p>
                </div>
                <div class="hidden items-center gap-1.5 rounded-md border border-emerald-400/15 bg-emerald-400/[0.06] px-2 py-1 sm:flex">
                    <span class="lp-glow-dot !h-1 !w-1" />
                    <span class="font-mono text-[8.5px] uppercase tracking-wider text-emerald-300/90">Live</span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-[3.25rem_1fr]">
                <!-- Sidebar -->
                <aside class="hidden flex-col items-center gap-1 border-r border-white/5 bg-white/[0.015] py-4 sm:flex">
                    <div class="mb-3 flex h-7 w-7 items-center justify-center rounded-lg bg-gradient-to-br from-indigo-500 to-violet-600 ring-1 ring-inset ring-white/25">
                        <svg viewBox="0 0 32 32" class="h-4 w-4 text-white" fill="none" aria-hidden="true">
                            <path d="M16 4.5 27 10l-11 5.5L5 10l11-5.5Z" fill="currentColor" fill-opacity="0.95" />
                            <path d="M5 15.5 16 21l11-5.5M5 21 16 26.5 27 21" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" opacity="0.55" />
                        </svg>
                    </div>
                    <div
                        v-for="(icon, index) in navIcons"
                        :key="icon"
                        class="flex h-7 w-7 items-center justify-center rounded-lg"
                        :class="index === 0 ? 'bg-indigo-500/15 text-indigo-300' : 'text-slate-600'"
                    >
                        <Icon :name="icon" :size="13" />
                    </div>
                    <div class="mt-auto flex h-6 w-6 items-center justify-center rounded-full bg-gradient-to-br from-cyan-400 to-indigo-500 text-[8px] font-bold text-white">A</div>
                </aside>

                <!-- Workspace -->
                <div class="min-w-0 p-3.5 sm:p-4">
                    <div class="flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <p class="font-mono text-[8px] uppercase tracking-[0.22em] text-indigo-300/80">Workspace overview</p>
                            <h3 class="mt-1 text-[15px] font-semibold tracking-tight text-white">Pipeline health</h3>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="rounded-md border border-white/10 bg-white/[0.03] px-2 py-1 font-mono text-[8px] text-slate-400">Last 14 days</span>
                            <span class="rounded-md bg-indigo-500 px-2 py-1 font-mono text-[8px] font-semibold text-white">+ New pipeline</span>
                        </div>
                    </div>

                    <!-- Stats -->
                    <div class="mt-3.5 grid grid-cols-3 gap-2">
                        <div class="lp-inset p-2.5">
                            <p class="font-mono text-[7.5px] uppercase tracking-wider text-slate-500">Active pipelines</p>
                            <div class="mt-1.5 flex items-baseline gap-1.5">
                                <span class="font-mono text-lg leading-none text-white">24</span>
                                <span class="text-[7.5px] font-medium text-emerald-400">+12%</span>
                            </div>
                        </div>
                        <div class="lp-inset p-2.5">
                            <p class="font-mono text-[7.5px] uppercase tracking-wider text-slate-500">Canonical records</p>
                            <div class="mt-1.5 flex items-baseline gap-1.5">
                                <span class="font-mono text-lg leading-none text-white">1.24M</span>
                                <span class="text-[7.5px] font-medium text-emerald-400">+8.4%</span>
                            </div>
                        </div>
                        <div class="lp-inset p-2.5">
                            <p class="font-mono text-[7.5px] uppercase tracking-wider text-slate-500">Success rate</p>
                            <div class="mt-1.5 flex items-baseline gap-1.5">
                                <span class="font-mono text-lg leading-none text-white">98.7%</span>
                                <span class="text-[7.5px] font-medium text-cyan-300">SLA</span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-2.5 grid grid-cols-1 gap-2.5 md:grid-cols-[1.65fr_1fr]">
                        <!-- Chart -->
                        <div class="lp-inset p-3">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <p class="text-[10px] font-semibold text-slate-200">Run volume</p>
                                    <p class="mt-0.5 font-mono text-[7.5px] text-slate-500">1.284 runs · 98.7% success</p>
                                </div>
                                <div class="flex items-center gap-2 font-mono text-[7px] text-slate-500">
                                    <span class="flex items-center gap-1"><span class="h-1 w-1 rounded-full bg-indigo-400" /> success</span>
                                    <span class="flex items-center gap-1"><span class="h-1 w-1 rounded-full bg-slate-600" /> failed</span>
                                </div>
                            </div>
                            <div class="mt-3 flex h-[4.8rem] items-end gap-[3px]">
                                <div
                                    v-for="(bar, index) in bars"
                                    :key="index"
                                    class="lp-bar group relative flex-1"
                                    :class="{ 'lp-bar-emerald': index === bars.length - 1 }"
                                    :style="{ '--h': `${bar}%`, '--d': `${index * 45}ms` }"
                                >
                                    <span class="pointer-events-none absolute -top-5 left-1/2 z-10 -translate-x-1/2 rounded border border-white/10 bg-slate-950 px-1 py-0.5 font-mono text-[7px] text-slate-300 opacity-0 transition group-hover:opacity-100">
                                        {{ bar * 12 }}
                                    </span>
                                </div>
                            </div>
                            <div class="mt-2 flex justify-between font-mono text-[6.5px] uppercase tracking-wider text-slate-600">
                                <span>Nov 28</span>
                                <span>Dec 04</span>
                                <span>Dec 11</span>
                            </div>
                        </div>

                        <!-- Quality -->
                        <div class="lp-inset flex items-center gap-3 p-3">
                            <div class="lp-donut !h-[4.6rem] !w-[4.6rem] shrink-0">
                                <div class="lp-donut-label">
                                    <p class="font-mono text-[11px] font-medium leading-none text-white">98.7</p>
                                    <p class="mt-0.5 font-mono text-[5.5px] uppercase tracking-wider text-slate-500">score</p>
                                </div>
                            </div>
                            <div class="min-w-0">
                                <p class="text-[9px] font-semibold text-slate-200">Quality score</p>
                                <p class="mt-0.5 text-[7px] leading-relaxed text-slate-500">Freshness, completeness & schema drift.</p>
                                <div class="mt-2 space-y-1">
                                    <div class="flex items-center justify-between gap-2 font-mono text-[6.5px]">
                                        <span class="flex items-center gap-1 text-slate-400"><span class="h-1 w-1 rounded-full bg-emerald-400" /> Success</span>
                                        <span class="text-slate-300">92%</span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 font-mono text-[6.5px]">
                                        <span class="flex items-center gap-1 text-slate-400"><span class="h-1 w-1 rounded-full bg-sky-400" /> Running</span>
                                        <span class="text-slate-300">5%</span>
                                    </div>
                                    <div class="flex items-center justify-between gap-2 font-mono text-[6.5px]">
                                        <span class="flex items-center gap-1 text-slate-400"><span class="h-1 w-1 rounded-full bg-rose-400" /> Failed</span>
                                        <span class="text-slate-300">3%</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Recent runs -->
                    <div class="mt-2.5 overflow-hidden rounded-xl border border-white/5 bg-white/[0.015]">
                        <div class="flex items-center justify-between border-b border-white/5 px-3 py-2">
                            <p class="text-[9px] font-semibold text-slate-200">Recent runs</p>
                            <span class="font-mono text-[7px] text-indigo-300">View all</span>
                        </div>
                        <div
                            v-for="run in runs"
                            :key="run.name"
                            class="flex items-center gap-2 border-b border-white/[0.035] px-3 py-1.5 last:border-0"
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="run.status === 'success' ? 'bg-emerald-400' : 'animate-pulse bg-sky-400'"
                            />
                            <span class="min-w-0 flex-1 truncate font-mono text-[7.5px] text-slate-300">{{ run.name }}</span>
                            <span class="font-mono text-[7px] text-slate-500">{{ run.records }} rows</span>
                            <span class="w-9 text-right font-mono text-[7px] text-slate-500">{{ run.time }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Floating cards -->
        <div class="lp-float absolute -right-4 top-[24%] hidden w-44 rounded-xl border border-indigo-400/20 bg-[#0b1222]/95 p-3 shadow-2xl shadow-indigo-950/60 backdrop-blur xl:block">
            <div class="flex items-center justify-between">
                <span class="font-mono text-[7px] uppercase tracking-[0.18em] text-indigo-300">RunPipeline</span>
                <span class="flex h-4 w-4 items-center justify-center rounded-full bg-emerald-400/15 text-emerald-300">
                    <Icon name="check" :size="9" />
                </span>
            </div>
            <p class="mt-2 text-[10px] font-semibold text-white">Queued → Success</p>
            <div class="mt-2 flex items-center gap-2">
                <div class="h-1 flex-1 overflow-hidden rounded-full bg-white/10">
                    <div class="h-full w-full rounded-full bg-gradient-to-r from-indigo-400 to-emerald-400" />
                </div>
                <span class="font-mono text-[7px] text-slate-400">12.4s</span>
            </div>
            <p class="mt-2 font-mono text-[6.5px] text-slate-500">2.000 records · 3 retries armed</p>
        </div>

        <div class="lp-float-delayed absolute -left-8 bottom-[12%] hidden w-48 rounded-xl border border-white/10 bg-[#0b1222]/95 p-3 shadow-2xl shadow-black/60 backdrop-blur xl:block">
            <div class="flex items-center gap-2">
                <span class="flex h-5 w-5 items-center justify-center rounded-md bg-cyan-400/10 text-cyan-300">
                    <Icon name="shield" :size="10" />
                </span>
                <span class="font-mono text-[7px] uppercase tracking-[0.16em] text-cyan-300/90">Audit event</span>
            </div>
            <p class="mt-2 font-mono text-[7.5px] leading-relaxed text-slate-300">pipeline.run<br /><span class="text-slate-500">admin@syntexis.test</span></p>
            <div class="mt-2 flex items-center justify-between border-t border-white/5 pt-2 font-mono text-[6.5px] text-slate-500">
                <span>IP 10.0.0.42</span>
                <span class="text-emerald-400">recorded</span>
            </div>
        </div>
    </div>
</template>
