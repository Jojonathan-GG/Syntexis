<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import { Card } from '@/Components/Ui/card';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Pagination } from '@/Components/Ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Ui/table';

const props = defineProps({
    datasets: { type: Object, required: true },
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
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Canonical data"
            title="Datasets"
            subtitle="Governed, unified data produced by your pipelines."
        />

        <Card class="overflow-hidden" data-tour="datasets-table">
            <Table v-if="datasets.data.length">
                <TableHeader>
                    <TableRow>
                        <TableHead>Dataset</TableHead>
                        <TableHead>Source</TableHead>
                        <TableHead>Fields</TableHead>
                        <TableHead class="text-right">Records</TableHead>
                        <TableHead>Freshness</TableHead>
                        <TableHead class="text-right">Updated</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="dataset in datasets.data" :key="dataset.id">
                        <TableCell>
                            <Link :href="route('datasets.show', dataset.id)" class="flex items-center gap-3">
                                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-accent/10 text-accent">
                                    <Icon name="database" :size="17" />
                                </span>
                                <span>
                                    <span class="block text-sm font-semibold">{{ dataset.name }}</span>
                                    <span class="block max-w-md truncate text-[11px] text-muted-foreground">{{ dataset.description }}</span>
                                </span>
                            </Link>
                        </TableCell>
                        <TableCell class="text-xs text-muted-foreground">{{ dataset.connection?.name ?? '—' }}</TableCell>
                        <TableCell class="font-mono tabular-nums text-muted-foreground">{{ dataset.schema_json?.length ?? 0 }}</TableCell>
                        <TableCell class="font-mono tabular-nums text-right font-semibold">{{ dataset.record_count.toLocaleString() }}</TableCell>
                        <TableCell>
                            <Badge variant="outline" class="border-transparent bg-success/10 text-success">
                                <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ relativeTime(dataset.freshness_at) }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right text-xs text-muted-foreground">{{ relativeTime(dataset.updated_at) }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <EmptyState v-else icon="database" title="No datasets yet" description="Run a pipeline to create one." />
            <div v-if="datasets.links && datasets.links.length > 3" class="flex flex-wrap items-center gap-1 border-t border-border px-5 py-3">
                <template v-for="(link, index) in datasets.links" :key="index">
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
    </AppShell>
</template>