<script setup>
import { computed, ref } from 'vue';
import Icon from '@/Components/Ui/Icon.vue';

const ranges = [
    {
        id: '7',
        label: '7 hari',
        runs: '612',
        labels: ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'],
        values: [44, 58, 51, 72, 64, 88, 76],
    },
    {
        id: '14',
        label: '14 hari',
        runs: '1.284',
        labels: ['28 Nov', '02 Des', '06 Des', '11 Des'],
        values: [42, 56, 48, 70, 62, 78, 66, 84, 74, 92, 68, 88, 76, 96],
    },
    {
        id: '30',
        label: '30 hari',
        runs: '2.641',
        labels: ['12 Nov', '22 Nov', '02 Des', '11 Des'],
        values: [34, 46, 52, 44, 60, 58, 72, 66, 78, 74, 84, 80, 92, 88, 96],
    },
];

const activeRange = ref('14');
const alertAcknowledged = ref(false);

const range = computed(() => ranges.find((item) => item.id === activeRange.value) ?? ranges[1]);
const maxValue = computed(() => Math.max(...range.value.values));
const lastBarIndex = computed(() => range.value.values.length - 1);
const openAlerts = computed(() => (alertAcknowledged.value ? 1 : 2));

function barHeight(value) {
    return `${Math.max(12, Math.round((value / maxValue.value) * 100))}%`;
}
</script>

<template>
    <div class="lp-card lp-card-glow p-4 sm:p-5">
        <!-- Panel header -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg border border-indigo-400/20 bg-indigo-500/10 text-indigo-300">
                    <Icon name="chart" :size="15" />
                </span>
                <div>
                    <p class="text-[13px] font-semibold text-white">Reliability overview</p>
                    <p class="font-mono text-[8px] uppercase tracking-wider text-slate-500">workspace · northwind</p>
                </div>
            </div>
            <div class="flex items-center gap-1 rounded-lg border border-white/10 bg-black/20 p-0.5">
                <button
                    v-for="item in ranges"
                    :key="item.id"
                    type="button"
                    class="rounded-md px-2.5 py-1 font-mono text-[8.5px] transition"
                    :class="activeRange === item.id ? 'bg-indigo-500 text-white shadow-sm shadow-indigo-500/30' : 'text-slate-500 hover:text-slate-200'"
                    :aria-pressed="activeRange === item.id"
                    @click="activeRange = item.id"
                >
                    {{ item.label }}
                </button>
            </div>
        </div>

        <!-- Metrics -->
        <div class="mt-4 grid grid-cols-2 gap-2 lg:grid-cols-4">
            <div class="lp-inset p-3">
                <p class="font-mono text-[7.5px] uppercase tracking-wider text-slate-500">Records ingested</p>
                <p class="mt-1.5 font-mono text-lg leading-none text-white">1.24M</p>
                <p class="mt-1.5 flex items-center gap-1 font-mono text-[8px] text-emerald-400">
                    <Icon name="arrow-up" :size="8" /> 8.4% vs periode lalu
                </p>
            </div>
            <div class="lp-inset p-3">
                <p class="font-mono text-[7.5px] uppercase tracking-wider text-slate-500">Success rate</p>
                <p class="mt-1.5 font-mono text-lg leading-none text-white">98.7%</p>
                <p class="mt-1.5 font-mono text-[8px] text-cyan-300">SLA 99.0%</p>
            </div>
            <div class="lp-inset p-3">
                <p class="font-mono text-[7.5px] uppercase tracking-wider text-slate-500">Avg latency</p>
                <p class="mt-1.5 font-mono text-lg leading-none text-white">1.8s</p>
                <p class="mt-1.5 font-mono text-[8px] text-emerald-400">−0.3s membaik</p>
            </div>
            <div class="lp-inset p-3">
                <p class="font-mono text-[7.5px] uppercase tracking-wider text-slate-500">Open alerts</p>
                <p class="mt-1.5 font-mono text-lg leading-none text-white">{{ openAlerts }}</p>
                <p class="mt-1.5 font-mono text-[8px]" :class="alertAcknowledged ? 'text-emerald-400' : 'text-amber-300'">
                    {{ alertAcknowledged ? '1 sedang dipantau' : 'perlu perhatian' }}
                </p>
            </div>
        </div>

        <div class="mt-3 grid grid-cols-1 gap-3 md:grid-cols-[1.55fr_1fr]">
            <!-- Chart -->
            <div class="lp-inset p-3.5">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-[10.5px] font-semibold text-slate-200">Run volume</p>
                        <p class="mt-0.5 font-mono text-[8px] text-slate-500">{{ range.runs }} eksekusi · {{ range.label }}</p>
                    </div>
                    <span class="flex items-center gap-1.5 rounded-full border border-emerald-400/20 bg-emerald-400/[0.06] px-2 py-1 font-mono text-[7px] uppercase tracking-wider text-emerald-300">
                        <span class="lp-glow-dot !h-1 !w-1" /> live
                    </span>
                </div>
                <div class="mt-4 flex h-36 items-end gap-1 sm:gap-1.5">
                    <div
                        v-for="(value, index) in range.values"
                        :key="`${range.id}-${index}`"
                        class="lp-bar group relative flex-1"
                        :class="{ 'lp-bar-emerald': index === lastBarIndex }"
                        :style="{ '--h': barHeight(value), '--d': `${index * 40}ms` }"
                        :title="`${value * 12} runs`"
                    >
                        <span class="pointer-events-none absolute -top-5 left-1/2 z-10 -translate-x-1/2 rounded border border-white/10 bg-slate-950 px-1.5 py-0.5 font-mono text-[7px] text-slate-300 opacity-0 transition group-hover:opacity-100">
                            {{ value * 12 }}
                        </span>
                    </div>
                </div>
                <div class="mt-2 flex justify-between font-mono text-[7px] uppercase tracking-wider text-slate-600">
                    <span v-for="label in range.labels" :key="label">{{ label }}</span>
                </div>
            </div>

            <!-- Donut + alert -->
            <div class="space-y-3">
                <div class="lp-inset flex items-center gap-3 p-3">
                    <div class="lp-donut !h-[5.6rem] !w-[5.6rem] shrink-0">
                        <div class="lp-donut-label">
                            <p class="font-mono text-sm font-medium leading-none text-white">92%</p>
                            <p class="mt-0.5 font-mono text-[6px] uppercase tracking-wider text-slate-500">success</p>
                        </div>
                    </div>
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <p class="text-[10px] font-semibold text-slate-200">Status distribution</p>
                        <div class="flex items-center justify-between font-mono text-[7.5px]">
                            <span class="flex items-center gap-1.5 text-slate-400"><span class="h-1.5 w-1.5 rounded-full bg-emerald-400" /> Success</span>
                            <span class="text-slate-300">92%</span>
                        </div>
                        <div class="flex items-center justify-between font-mono text-[7.5px]">
                            <span class="flex items-center gap-1.5 text-slate-400"><span class="h-1.5 w-1.5 rounded-full bg-sky-400" /> Running</span>
                            <span class="text-slate-300">5%</span>
                        </div>
                        <div class="flex items-center justify-between font-mono text-[7.5px]">
                            <span class="flex items-center gap-1.5 text-slate-400"><span class="h-1.5 w-1.5 rounded-full bg-rose-400" /> Failed</span>
                            <span class="text-slate-300">3%</span>
                        </div>
                    </div>
                </div>

                <div
                    class="rounded-xl border p-3 transition-colors duration-300"
                    :class="alertAcknowledged
                        ? 'border-emerald-400/20 bg-emerald-400/[0.04]'
                        : 'border-amber-400/20 bg-amber-400/[0.05]'"
                >
                    <div class="flex items-start gap-2">
                        <span
                            class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-md"
                            :class="alertAcknowledged ? 'bg-emerald-400/10 text-emerald-300' : 'bg-amber-400/10 text-amber-300'"
                        >
                            <Icon :name="alertAcknowledged ? 'check' : 'alert'" :size="11" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[9px] font-semibold leading-snug" :class="alertAcknowledged ? 'text-emerald-100' : 'text-amber-100'">
                                {{ alertAcknowledged ? 'Alert berhasil diakui' : 'Dataset freshness melewati ambang batas' }}
                            </p>
                            <p class="mt-1 font-mono text-[7px] leading-relaxed text-slate-400">
                                {{ alertAcknowledged ? 'orders_canonical · dipantau oleh tim data' : 'orders_canonical · 42 menit tanpa pembaruan' }}
                            </p>
                            <button
                                type="button"
                                class="mt-2 inline-flex items-center gap-1 rounded-md border px-2 py-1 font-mono text-[7px] transition disabled:opacity-60"
                                :class="alertAcknowledged
                                    ? 'border-emerald-400/20 text-emerald-300'
                                    : 'border-amber-400/30 text-amber-200 hover:bg-amber-400/10'"
                                :disabled="alertAcknowledged"
                                @click="alertAcknowledged = true"
                            >
                                <Icon :name="alertAcknowledged ? 'check' : 'bell'" :size="8" />
                                {{ alertAcknowledged ? 'Acknowledged' : 'Akui alert' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-3 flex items-center justify-between border-t border-white/5 pt-2.5 font-mono text-[7px] uppercase tracking-wider text-slate-600">
            <span>Terakhir disegarkan: baru saja</span>
            <span>SVG + CSS · tanpa library grafik</span>
        </div>
    </div>
</template>
