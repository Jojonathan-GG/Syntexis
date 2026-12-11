<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import BarChart from '../../Components/Ui/BarChart.vue';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Pagination } from '@/Components/Ui/pagination';
import Sparkline from '../../Components/Ui/Sparkline.vue';
import DirectiveCard from '@/Components/Directives/DirectiveCard.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import { Skeleton } from '@/Components/Ui/skeleton';

const props = defineProps({
    metrics: { type: Array, default: () => [] },
    alerts: { type: Object, required: true },
    runVolume: { type: Array, default: () => [] },
    statusMix: { type: Object, default: () => ({}) },
    datasets: { type: Array, default: () => [] },
    directives: { type: Array, default: () => [] },
});

const loading = ref(false);

const colors = [
    'var(--accent)',
    'var(--success)',
    'var(--warning)',
    'var(--muted-foreground)',
    'var(--accent)',
    'var(--destructive)',
];
const icons = ['database', 'check', 'clock', 'plug', 'activity', 'bolt'];

function formatValue(value) {
    const number = Number(value) || 0;

    return new Intl.NumberFormat('en-US', { notation: number > 9999 ? 'compact' : 'standard', maximumFractionDigits: 1 }).format(number);
}

function relativeTime(value) {
    if (!value) {
        return '—';
    }

    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);

    return minutes < 60 ? `${minutes}m ago` : minutes < 1440 ? `${Math.floor(minutes / 60)}h ago` : `${Math.floor(minutes / 1440)}d ago`;
}

function badgeTone(tone) {
    return {
        success: 'border-transparent bg-success/10 text-success',
        warning: 'border-transparent bg-warning/10 text-warning',
        danger: 'border-transparent bg-destructive/10 text-destructive',
        info: 'border-transparent bg-muted text-muted-foreground',
    }[tone] ?? 'border-transparent bg-muted text-muted-foreground';
}

function pageLabel(label) {
    return String(label)
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&nbsp;/g, ' ')
        .trim();
}

const statusEntries = computed(() => Object.entries(props.statusMix ?? {}).filter(([, value]) => Number(value) > 0));
const statusTotal = computed(() => statusEntries.value.reduce((sum, [, value]) => sum + Number(value), 0));
const statusColors = ['var(--success)', 'var(--warning)', 'var(--destructive)', 'var(--accent)', 'var(--muted-foreground)'];

function statusPercentage(value) {
    return statusTotal.value ? Math.round((Number(value) / statusTotal.value) * 100) : 0;
}
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Intelligence layer"
            title="Insights"
            subtitle="Metrics, anomalies and the health signals behind your data."
        >
            <template #actions>
                <Button variant="outline" class="text-muted-foreground">
                    {{ metrics.length }} tracked metrics
                </Button>
            </template>
        </PageHeader>

        <Card class="mb-5">
            <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">Directives today</CardTitle></CardHeader>
            <CardContent class="grid gap-3">
                <template v-if="directives.length">
                    <Link
                        v-for="directive in directives"
                        :key="directive.id"
                        :href="route('datasets.show', directive.dataset_id)"
                        class="block"
                    >
                        <DirectiveCard :directive="directive" readonly />
                    </Link>
                </template>
                <EmptyState
                    v-else
                    icon="bolt"
                    title="No directives yet"
                    description="Directives appear once a dataset has enough recognisable columns."
                />
            </CardContent>
        </Card>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3" data-tour="insights-metrics">
            <Card v-for="(metric, index) in metrics" :key="metric.id">
                <CardContent class="p-6">
                    <div class="flex items-start justify-between">
                        <div>
                            <p class="text-[11px] font-medium text-muted-foreground">{{ metric.name }}</p>
                            <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em]">
                                {{ formatValue(metric.value) }}
                                <span v-if="metric.unit" class="text-xs font-medium text-muted-foreground">{{ metric.unit }}</span>
                            </p>
                        </div>
                        <span
                            class="flex h-8 w-8 items-center justify-center rounded-md"
                            :style="{ background: `color-mix(in srgb, ${colors[index % colors.length]} 12%, transparent)`, color: colors[index % colors.length] }"
                        >
                            <Icon :name="icons[index % icons.length]" :size="16" />
                        </span>
                    </div>
                    <div class="mt-4 flex items-end justify-between gap-3">
                        <span
                            class="text-xs font-semibold"
                            :class="Number(metric.change_percent) >= 0 ? 'text-success' : 'text-destructive'"
                        >
                            {{ Number(metric.change_percent) > 0 ? '+' : '' }}{{ metric.change_percent }}%
                            <span class="ml-1 font-normal text-muted-foreground">vs last period</span>
                        </span>
                        <div class="w-24"><Sparkline :values="metric.series ?? []" :color="colors[index % colors.length]" /></div>
                    </div>
                    <p class="mt-2 text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">{{ metric.category }}</p>
                </CardContent>
            </Card>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-3">
            <Card class="xl:col-span-2">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Pipeline reliability</CardTitle>
                    <p class="text-xs text-muted-foreground">Successful and failed runs over the last 14 days</p>
                </CardHeader>
                <CardContent>
                    <Skeleton v-if="loading" class="h-[200px] w-full rounded-md" />
                    <BarChart v-else :data="runVolume" :height="200" />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Record status mix</CardTitle>
                </CardHeader>
                <CardContent>
                    <div class="flex items-center gap-5">
                        <div
                            class="relative h-32 w-32 shrink-0 rounded-full"
                            :style="{
                                background: statusEntries.length
                                    ? `conic-gradient(${statusEntries.map(([label, value], index) => `${statusColors[index % statusColors.length]} ${statusPercentage(value)}%`).join(', ')})`
                                    : 'var(--muted)',
                            }"
                        >
                            <div class="absolute inset-4 flex flex-col items-center justify-center rounded-full bg-card">
                                <span class="font-mono tabular-nums text-lg font-bold">{{ statusTotal }}</span>
                                <span class="text-[10px] text-muted-foreground">records</span>
                            </div>
                        </div>
                        <div class="min-w-0 flex-1 space-y-2">
                            <div v-for="([label, value], index) in statusEntries" :key="label" class="flex items-center gap-2 text-xs">
                                <span class="h-2 w-2 shrink-0 rounded-full" :style="{ background: statusColors[index % statusColors.length] }" />
                                <span class="flex-1 truncate capitalize text-muted-foreground">{{ label }}</span>
                                <span class="font-mono tabular-nums font-semibold">{{ statusPercentage(value) }}%</span>
                            </div>
                            <p v-if="!statusEntries.length" class="text-xs text-muted-foreground">No data yet.</p>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-3">
            <Card class="overflow-hidden xl:col-span-2" data-tour="insights-alerts">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Alerts &amp; anomalies</CardTitle>
                </CardHeader>
                <div class="divide-y divide-border">
                    <div v-for="alert in alerts.data" :key="alert.id" class="flex items-start gap-3 px-5 py-4">
                        <span
                            class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-md"
                            :class="alert.severity === 'critical'
                                ? 'bg-destructive/10 text-destructive'
                                : alert.severity === 'warning'
                                    ? 'bg-warning/10 text-warning'
                                    : 'bg-muted text-muted-foreground'"
                        >
                            <Icon :name="alert.severity === 'info' ? 'info' : 'alert'" :size="15" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="text-sm font-semibold">{{ alert.title }}</p>
                                <Badge variant="outline" :class="badgeTone(alert.severity === 'critical' ? 'danger' : alert.severity === 'warning' ? 'warning' : 'info')">
                                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ alert.severity }}
                                </Badge>
                                <Badge v-if="alert.status === 'acknowledged'" variant="outline" :class="badgeTone('info')">acknowledged</Badge>
                            </div>
                            <p class="mt-1 text-xs text-muted-foreground">{{ alert.message }}</p>
                            <p class="mt-1.5 text-[11px] text-muted-foreground">{{ alert.source }} · {{ relativeTime(alert.created_at) }}</p>
                        </div>
                        <Button
                            v-if="alert.status === 'open'"
                            variant="outline"
                            size="sm"
                            class="shrink-0 gap-1"
                            @click="router.post(route('alerts.acknowledge', alert.id), {}, { preserveScroll: true })"
                        >
                            <Icon name="check" :size="13" /> Acknowledge
                        </Button>
                    </div>
                    <EmptyState v-if="!alerts.data.length" icon="check" title="No alerts" description="Everything looks healthy." />
                </div>
                <div v-if="alerts.links && alerts.links.length > 3" class="flex flex-wrap items-center gap-1 border-t border-border px-5 py-3">
                    <template v-for="(link, index) in alerts.links" :key="index">
                        <Button
                            v-if="link.url"
                            variant="ghost"
                            size="sm"
                            :class="link.active ? 'bg-primary text-primary-foreground hover:bg-primary' : ''"
                            @click="router.visit(link.url, { preserveScroll: true })"
                        >
                            {{ pageLabel(link.label) }}
                        </Button>
                        <span v-else class="px-2 text-xs text-muted-foreground">{{ pageLabel(link.label) }}</span>
                    </template>
                </div>
            </Card>

            <Card class="h-fit">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Dataset coverage</CardTitle>
                </CardHeader>
                <CardContent>
                    <div v-if="datasets.length" class="space-y-4">
                        <div v-for="dataset in datasets" :key="dataset.id">
                            <div class="mb-1 flex items-center justify-between gap-2">
                                <Link :href="route('datasets.show', dataset.id)" class="truncate text-xs font-semibold hover:text-accent">
                                    {{ dataset.name }}
                                </Link>
                                <span class="font-mono tabular-nums text-[11px] text-muted-foreground">{{ dataset.record_count.toLocaleString() }}</span>
                            </div>
                            <div class="h-1.5 overflow-hidden rounded-full bg-muted">
                                <div class="h-full rounded-full bg-success" :style="{ width: `${Math.min(100, dataset.record_count / 1500)}%` }" />
                            </div>
                        </div>
                    </div>
                    <EmptyState v-else icon="database" title="No datasets" description="Ingest data to see coverage." />
                </CardContent>
            </Card>
        </div>
    </AppShell>
</template>