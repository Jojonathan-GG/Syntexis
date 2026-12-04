<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppShell from '../Layouts/AppShell.vue';
import PageHeader from '../Components/Ui/PageHeader.vue';
import StatCard from '../Components/Ui/StatCard.vue';
import { Badge } from '@/Components/Ui/badge';
import EmptyState from '../Components/Ui/EmptyState.vue';
import BarChart from '../Components/Ui/BarChart.vue';
import Icon from '../Components/Ui/Icon.vue';
import { Button } from '@/Components/Ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import { Skeleton } from '@/Components/Ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Ui/table';

const props = defineProps({
    dashboard: { type: Object, default: null },
    proposals: { type: Array, default: () => [] },
    datasets: { type: Array, default: () => [] },
    stats: { type: Object, required: true },
    metrics: { type: Array, default: () => [] },
    runVolume: { type: Array, default: () => [] },
    recentRuns: { type: Array, default: () => [] },
    recentActivity: { type: Array, default: () => [] },
    alerts: { type: Array, default: () => [] },
    topDatasets: { type: Array, default: () => [] },
});

const loading = ref(false);

function formatNumber(value) {
    return new Intl.NumberFormat('en-US').format(Number(value) || 0);
}

function formatCompact(value) {
    return new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 }).format(Number(value) || 0);
}

function relativeTime(value) {
    if (!value) {
        return '—';
    }

    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);

    if (minutes < 1) {
        return 'just now';
    }
    if (minutes < 60) {
        return `${minutes}m ago`;
    }
    if (minutes < 1440) {
        return `${Math.floor(minutes / 60)}h ago`;
    }

    return `${Math.floor(minutes / 1440)}d ago`;
}

function runTone(status) {
    return status === 'success' ? 'success' : status === 'failed' ? 'danger' : 'info';
}

function badgeTone(tone) {
    return {
        success: 'border-transparent bg-success/10 text-success',
        warning: 'border-transparent bg-warning/10 text-warning',
        danger: 'border-transparent bg-destructive/10 text-destructive',
        info: 'border-transparent bg-muted text-muted-foreground',
    }[tone] ?? 'border-transparent bg-muted text-muted-foreground';
}

const metricColors = [
    'var(--accent)',
    'var(--success)',
    'var(--warning)',
    'var(--muted-foreground)',
    'var(--accent)',
    'var(--destructive)',
];
const metricIcons = ['database', 'check', 'clock', 'plug', 'activity', 'bolt'];

const primaryMetrics = ['records_ingested', 'pipeline_success', 'avg_latency', 'data_freshness'];
const headlineMetrics = props.metrics.filter((metric) => primaryMetrics.includes(metric.key));
const extraMetrics = props.metrics.filter((metric) => !primaryMetrics.includes(metric.key));

const page = usePage();
const firstName = computed(() => (page.props.auth?.user?.name ?? '').split(' ')[0]);
const greeting = computed(() => (firstName.value ? `Good to see you, ${firstName.value}` : 'Workspace overview'));
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Workspace overview"
            :title="greeting"
            subtitle="Here is what is happening across your integration landscape."
        >
            <template #actions>
                <Button variant="outline" class="hidden gap-2 sm:flex">
                    <Icon name="clock" :size="14" /> Last 14 days
                </Button>
                <Button as-child>
                    <Link :href="route('pipelines.create')">
                        <Icon name="plus" :size="16" /> New pipeline
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <!-- Headline stats -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <template v-if="loading">
                <Skeleton v-for="index in 4" :key="index" class="h-32 rounded-md" />
            </template>
            <template v-else>
                <StatCard
                    label="Active connections"
                    :value="stats.connections"
                    :change="extraMetrics.find((m) => m.key === 'active_sources')?.change_percent ?? 0"
                    icon="plug"
                    color="var(--accent)"
                    :series="extraMetrics.find((m) => m.key === 'active_sources')?.series ?? []"
                />
                <StatCard
                    label="Running pipelines"
                    :value="stats.activePipelines"
                    icon="workflow"
                    color="var(--success)"
                    :series="runVolume.map((item) => item.success)"
                />
                <StatCard
                    label="Canonical records"
                    :value="formatNumber(stats.records)"
                    :change="headlineMetrics.find((m) => m.key === 'records_ingested')?.change_percent"
                    icon="database"
                    color="var(--warning)"
                    :series="headlineMetrics.find((m) => m.key === 'records_ingested')?.series ?? []"
                />
                <StatCard
                    label="Pipeline success"
                    :value="`${stats.successRate}%`"
                    :change="headlineMetrics.find((m) => m.key === 'pipeline_success')?.change_percent"
                    icon="check"
                    color="var(--muted-foreground)"
                    :series="headlineMetrics.find((m) => m.key === 'pipeline_success')?.series ?? []"
                />
            </template>
        </div>

        <!-- Charts + alerts -->
        <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-3">
            <Card class="xl:col-span-2">
                <CardHeader class="flex flex-row items-start justify-between space-y-0">
                    <div>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Pipeline activity</CardTitle>
                        <p class="mt-0.5 text-xs text-muted-foreground">Runs per day across all pipelines</p>
                    </div>
                    <Badge variant="outline" :class="badgeTone('success')">
                        <span class="h-1.5 w-1.5 rounded-full bg-current" /> Live
                    </Badge>
                </CardHeader>
                <CardContent>
                    <Skeleton v-if="loading" class="h-[190px] w-full rounded-md" />
                    <BarChart v-else :data="runVolume" :height="190" />
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="flex flex-row items-center justify-between space-y-0">
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Attention needed</CardTitle>
                    <Link :href="route('insights.index')" class="text-xs font-semibold text-accent">View all</Link>
                </CardHeader>
                <CardContent>
                    <Skeleton v-if="loading" class="h-40 w-full rounded-md" />
                    <div v-else class="space-y-3">
                        <div
                            v-for="alert in alerts.slice(0, 4)"
                            :key="alert.id"
                            class="flex gap-3 rounded-md border border-border p-3"
                        >
                            <div
                                class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md"
                                :class="alert.severity === 'critical'
                                    ? 'bg-destructive/10 text-destructive'
                                    : alert.severity === 'warning'
                                        ? 'bg-warning/10 text-warning'
                                        : 'bg-muted text-muted-foreground'"
                            >
                                <Icon :name="alert.severity === 'info' ? 'info' : 'alert'" :size="14" />
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-semibold">{{ alert.title }}</p>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">{{ relativeTime(alert.created_at) }} · {{ alert.source }}</p>
                            </div>
                        </div>
                        <EmptyState v-if="!alerts.length" icon="check" title="All clear" description="No alerts need your attention." />
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Metric catalog -->
        <div v-if="headlineMetrics.length" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Card v-for="(metric, index) in headlineMetrics" :key="metric.id">
                <CardContent class="p-6">
                    <div class="flex items-start justify-between">
                        <p class="text-[11px] font-medium text-muted-foreground">{{ metric.name }}</p>
                        <Icon :name="metricIcons[index] ?? 'activity'" :size="15" :style="{ color: metricColors[index] }" />
                    </div>
                    <p class="font-mono tabular-nums mt-2 text-xl font-bold tracking-[-0.04em]">
                        {{ formatCompact(metric.value) }}<span v-if="metric.unit" class="ml-1 text-xs font-medium text-muted-foreground">{{ metric.unit }}</span>
                    </p>
                    <div class="mt-3">
                        <span
                            class="text-xs font-semibold"
                            :class="Number(metric.change_percent) >= 0 ? 'text-success' : 'text-destructive'"
                        >
                            {{ Number(metric.change_percent) > 0 ? '+' : '' }}{{ metric.change_percent }}%
                        </span>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Tables -->
        <div class="mt-4 grid grid-cols-1 gap-4 xl:grid-cols-3">
            <Card class="overflow-hidden xl:col-span-2">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Recent pipeline runs</CardTitle>
                </CardHeader>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Pipeline</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead class="text-right">Rows</TableHead>
                            <TableHead class="text-right">Duration</TableHead>
                            <TableHead class="text-right">When</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="run in recentRuns" :key="run.id">
                            <TableCell class="font-medium">
                                <Link :href="route('pipelines.show', run.pipeline_id)" class="text-accent hover:opacity-80">
                                    {{ run.pipeline?.name ?? `Pipeline #${run.pipeline_id}` }}
                                </Link>
                            </TableCell>
                            <TableCell>
                                <Badge variant="outline" :class="badgeTone(runTone(run.status))">
                                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ run.status }}
                                </Badge>
                            </TableCell>
                            <TableCell class="font-mono tabular-nums text-right text-muted-foreground">{{ formatNumber(run.rows_processed) }}</TableCell>
                            <TableCell class="font-mono tabular-nums text-right text-muted-foreground">{{ (run.duration_ms / 1000).toFixed(1) }}s</TableCell>
                            <TableCell class="text-right text-xs text-muted-foreground">{{ relativeTime(run.started_at) }}</TableCell>
                        </TableRow>
                        <TableRow v-if="!recentRuns.length">
                            <TableCell colspan="5" class="p-0">
                                <EmptyState icon="workflow" title="No runs yet" description="Run a pipeline to see activity here." />
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>

            <div class="space-y-4">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Top datasets</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div v-if="topDatasets.length" class="space-y-4">
                            <div v-for="dataset in topDatasets" :key="dataset.id">
                                <div class="mb-1 flex items-center justify-between gap-2">
                                    <Link :href="route('datasets.show', dataset.id)" class="truncate text-xs font-semibold hover:text-accent">
                                        {{ dataset.name }}
                                    </Link>
                                    <span class="font-mono tabular-nums text-[11px] text-muted-foreground">{{ formatCompact(dataset.record_count) }}</span>
                                </div>
                                <div class="h-1.5 overflow-hidden rounded-full bg-muted">
                                    <div class="h-full rounded-full bg-accent" :style="{ width: `${Math.min(100, dataset.record_count / 1500)}%` }" />
                                </div>
                            </div>
                        </div>
                        <EmptyState v-else icon="database" title="No datasets" description="Ingest data to populate your datasets." />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Activity feed</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div v-if="recentActivity.length" class="space-y-3">
                            <div v-for="log in recentActivity.slice(0, 5)" :key="log.id" class="flex gap-2.5">
                                <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-accent" />
                                <div class="min-w-0">
                                    <p class="truncate text-xs">{{ log.description }}</p>
                                    <p class="text-[10px] text-muted-foreground">{{ log.user?.name ?? 'System' }} · {{ relativeTime(log.created_at) }}</p>
                                </div>
                            </div>
                        </div>
                        <p v-else class="py-6 text-center text-xs text-muted-foreground">No activity yet.</p>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppShell>
</template>