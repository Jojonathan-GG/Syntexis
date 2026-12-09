<script setup>
import { Link } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import { Badge } from '@/Components/Ui/badge';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Button } from '@/Components/Ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Ui/table';

const props = defineProps({
    pipeline: { type: Object, required: true },
    runs: { type: Array, default: () => [] },
});

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '—';
}

const stats = {
    total: props.runs.length,
    success: props.runs.filter((run) => run.status === 'success').length,
    failed: props.runs.filter((run) => run.status === 'failed').length,
    rows: props.runs.reduce((sum, run) => sum + run.rows_processed, 0),
};
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Pipeline detail"
            :title="pipeline.name"
            :subtitle="`${pipeline.connection?.name ?? 'No source'} → ${pipeline.dataset?.name ?? 'Auto-created dataset'}`"
        >
            <template #actions>
                <Button variant="outline" as-child>
                    <Link :href="route('pipelines.index')"><Icon name="x" :size="15" /> Back</Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="route('pipelines.toggle', pipeline.id)" method="post" as="button">
                        <Icon :name="pipeline.status === 'active' ? 'pause' : 'play'" :size="15" />
                        {{ pipeline.status === 'active' ? 'Pause' : 'Resume' }}
                    </Link>
                </Button>
                <Button v-if="pipeline.status === 'active'" as-child>
                    <Link :href="route('pipelines.run', pipeline.id)" method="post" as="button" data-tour="pipeline-run">
                        <Icon name="play" :size="15" /> Run now
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="mb-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Total runs</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em]">{{ stats.total }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Successful</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-success">{{ stats.success }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Failed</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-destructive">{{ stats.failed }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Rows processed</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-accent">{{ stats.rows.toLocaleString() }}</p>
            </CardContent></Card>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <Card class="overflow-hidden lg:col-span-2" data-tour="run-history">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Run history</CardTitle>
                </CardHeader>
                <Table v-if="runs.length">
                    <TableHeader>
                        <TableRow>
                            <TableHead>Status</TableHead>
                            <TableHead class="text-right">Rows</TableHead>
                            <TableHead class="text-right">Failed</TableHead>
                            <TableHead class="text-right">Duration</TableHead>
                            <TableHead class="text-right">Started</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="run in runs" :key="run.id" data-tour="run-row">
                            <TableCell>
                                <Badge
                                    variant="outline"
                                    :class="run.status === 'success'
                                        ? 'border-transparent bg-success/10 text-success'
                                        : 'border-transparent bg-destructive/10 text-destructive'"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ run.status }}
                                </Badge>
                            </TableCell>
                            <TableCell class="font-mono tabular-nums text-right text-muted-foreground">{{ run.rows_processed.toLocaleString() }}</TableCell>
                            <TableCell class="font-mono tabular-nums text-right" :class="run.rows_failed ? 'text-destructive' : 'text-muted-foreground'">{{ run.rows_failed }}</TableCell>
                            <TableCell class="font-mono tabular-nums text-right text-muted-foreground">{{ (run.duration_ms / 1000).toFixed(1) }}s</TableCell>
                            <TableCell class="text-right text-xs text-muted-foreground">{{ formatDate(run.started_at) }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <EmptyState v-else icon="activity" title="No runs recorded yet" description="Run the pipeline to see its history here." />
            </Card>

            <aside class="space-y-4">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Configuration</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="space-y-3 text-xs">
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted-foreground">Status</dt>
                                <dd>
                                    <Badge
                                        variant="outline"
                                        :class="pipeline.status === 'active'
                                            ? 'border-transparent bg-success/10 text-success'
                                            : 'border-transparent bg-muted text-muted-foreground'"
                                    >
                                        <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ pipeline.status }}
                                    </Badge>
                                </dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted-foreground">Schedule</dt>
                                <dd class="font-semibold capitalize">{{ pipeline.schedule }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted-foreground">Rows / run</dt>
                                <dd class="font-mono tabular-nums font-semibold">{{ pipeline.config?.rows ?? 250 }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted-foreground">Mapping</dt>
                                <dd class="font-semibold capitalize">{{ pipeline.config?.mapping_mode ?? 'auto' }}</dd>
                            </div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-muted-foreground">Last run</dt>
                                <dd>{{ formatDate(pipeline.last_run_at) }}</dd>
                            </div>
                        </dl>
                        <Button variant="outline" as-child class="mt-5 w-full">
                            <Link :href="route('pipelines.edit', pipeline.id)">
                                <Icon name="edit" :size="15" /> Edit configuration
                            </Link>
                        </Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Pipeline steps</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ol class="space-y-3">
                            <li v-for="(step, index) in ['Extract from source', 'Validate schema', 'Map to canonical model', 'Load into dataset']" :key="step" class="flex items-center gap-3 text-xs text-muted-foreground">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-accent/10 text-[10px] font-bold text-accent">{{ index + 1 }}</span>
                                {{ step }}
                            </li>
                        </ol>
                    </CardContent>
                </Card>
            </aside>
        </div>
    </AppShell>
</template>
