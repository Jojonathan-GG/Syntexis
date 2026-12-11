<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/Ui/dropdown-menu';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Pagination } from '@/Components/Ui/pagination';
import { Card, CardContent } from '@/Components/Ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Ui/table';

const props = defineProps({
    pipelines: { type: Object, required: true },
});

function relativeTime(value) {
    if (!value) {
        return 'Never';
    }

    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);

    return minutes < 60 ? `${minutes}m ago` : minutes < 1440 ? `${Math.floor(minutes / 60)}h ago` : `${Math.floor(minutes / 1440)}d ago`;
}

function pageLabel(label) {
    return String(label)
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&nbsp;/g, ' ')
        .trim();
}

function destroyPipeline(pipeline) {
    if (!window.confirm(`Delete "${pipeline.name}"?`)) {
        return;
    }

    router.delete(route('pipelines.destroy', pipeline.id), { preserveScroll: true });
}

function dataRows(pipeline) {
    return pipeline.config?.rows ?? 250;
}
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Data pipelines"
            title="Pipelines"
            subtitle="Orchestrate ingestion, mapping and loading into canonical datasets."
        >
            <template #actions>
                <Button as-child>
                    <Link :href="route('pipelines.create')" data-tour="pipelines-new">
                        <Icon name="plus" :size="16" /> New pipeline
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="mb-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Total pipelines</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em]">{{ pipelines.total }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Active</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-success">{{ pipelines.data.filter((p) => p.status === 'active').length }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Paused</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-warning">{{ pipelines.data.filter((p) => p.status === 'paused').length }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Scheduled</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-accent">{{ pipelines.data.filter((p) => p.schedule !== 'manual').length }}</p>
            </CardContent></Card>
        </div>

        <Card class="overflow-hidden" data-tour="pipelines-table">
            <Table v-if="pipelines.data.length">
                <TableHeader>
                    <TableRow>
                        <TableHead>Pipeline</TableHead>
                        <TableHead>Source</TableHead>
                        <TableHead>Destination</TableHead>
                        <TableHead>Schedule</TableHead>
                        <TableHead>Last run</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="pipeline in pipelines.data" :key="pipeline.id">
                        <TableCell>
                            <Link :href="route('pipelines.show', pipeline.id)" class="flex items-center gap-3">
                                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-accent/10 text-accent">
                                    <Icon name="workflow" :size="17" />
                                </span>
                                <span>
                                    <span class="block text-sm font-semibold">{{ pipeline.name }}</span>
                                    <span class="block text-[11px] text-muted-foreground">{{ dataRows(pipeline) }} rows / run</span>
                                </span>
                            </Link>
                        </TableCell>
                        <TableCell class="text-xs text-muted-foreground">{{ pipeline.connection?.name ?? '—' }}</TableCell>
                        <TableCell class="text-xs text-muted-foreground">{{ pipeline.dataset?.name ?? 'Auto-create' }}</TableCell>
                        <TableCell>
                            <Badge variant="outline" class="border-transparent bg-muted text-muted-foreground">{{ pipeline.schedule }}</Badge>
                        </TableCell>
                        <TableCell>
                            <div class="flex items-center gap-2">
                                <Badge
                                    v-if="pipeline.latest_run"
                                    variant="outline"
                                    :class="pipeline.latest_run.status === 'success'
                                        ? 'border-transparent bg-success/10 text-success'
                                        : 'border-transparent bg-destructive/10 text-destructive'"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ pipeline.latest_run.status }}
                                </Badge>
                                <span class="text-[11px] text-muted-foreground">{{ relativeTime(pipeline.last_run_at) }}</span>
                            </div>
                        </TableCell>
                        <TableCell>
                            <Badge
                                variant="outline"
                                :class="pipeline.status === 'active'
                                    ? 'border-transparent bg-success/10 text-success'
                                    : 'border-transparent bg-muted text-muted-foreground'"
                            >
                                <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ pipeline.status }}
                            </Badge>
                        </TableCell>
                        <TableCell>
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child>
                                    <Button variant="ghost" size="icon" class="ml-auto" aria-label="Actions">
                                        <Icon name="settings" :size="16" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem as-child>
                                        <Link
                                            v-if="pipeline.status === 'active'"
                                            :href="route('pipelines.run', pipeline.id)"
                                            method="post"
                                            as="button"
                                            class="flex items-center gap-2"
                                        >
                                            <Icon name="play" :size="15" /> Run now
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem as-child>
                                        <Link
                                            :href="route('pipelines.toggle', pipeline.id)"
                                            method="post"
                                            as="button"
                                            class="flex items-center gap-2"
                                        >
                                            <Icon :name="pipeline.status === 'active' ? 'pause' : 'play'" :size="15" />
                                            {{ pipeline.status === 'active' ? 'Pause' : 'Resume' }}
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem as-child>
                                        <Link :href="route('pipelines.edit', pipeline.id)" class="flex items-center gap-2">
                                            <Icon name="edit" :size="15" /> Edit
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem as-child variant="destructive">
                                        <button type="button" class="flex w-full items-center gap-2" @click="destroyPipeline(pipeline)">
                                            <Icon name="trash" :size="15" /> Delete
                                        </button>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <EmptyState v-else icon="workflow" title="No pipelines yet" description="Create a pipeline to start moving data into canonical datasets.">
                <Button as-child>
                    <Link :href="route('pipelines.create')"><Icon name="plus" :size="15" /> New pipeline</Link>
                </Button>
            </EmptyState>
            <div v-if="pipelines.links && pipelines.links.length > 3" class="flex flex-wrap items-center gap-1 border-t border-border px-5 py-3">
                <template v-for="(link, index) in pipelines.links" :key="index">
                    <Button
                        v-if="link.url"
                        variant="ghost"
                        size="sm"
                        :class="link.active ? 'bg-primary text-primary-foreground hover:bg-primary' : ''"
                        @click="router.visit(link.url, { preserveScroll: true })
                        "
                    >
                        {{ pageLabel(link.label) }}
                    </Button>
                    <span v-else class="px-2 text-xs text-muted-foreground">{{ pageLabel(link.label) }}</span>
                </template>
            </div>
        </Card>
    </AppShell>
</template>
