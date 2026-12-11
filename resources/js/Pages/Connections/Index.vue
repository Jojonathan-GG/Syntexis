<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import { Badge } from '@/Components/Ui/badge';
import Icon from '../../Components/Ui/Icon.vue';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import { Button } from '@/Components/Ui/button';
import { Input } from '@/Components/Ui/input';
import { Card, CardContent } from '@/Components/Ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/Ui/select';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/Ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Ui/table';

const props = defineProps({
    connections: { type: Object, required: true },
    catalog: { type: Array, default: () => [] },
});

const search = ref('');
const statusFilter = ref('all');

const filtered = computed(() =>
    props.connections.data.filter((connection) => {
        const matchesSearch = connection.name.toLowerCase().includes(search.value.trim().toLowerCase());
        const matchesStatus = statusFilter.value === 'all' || connection.status === statusFilter.value;

        return matchesSearch && matchesStatus;
    })
);

function definitionFor(type) {
    return props.catalog.find((item) => item.type === type);
}

function relativeTime(value) {
    if (!value) {
        return 'Never';
    }

    const minutes = Math.round((Date.now() - new Date(value).getTime()) / 60000);

    return minutes < 60 ? `${minutes}m ago` : `${Math.floor(minutes / 60)}h ago`;
}

function destroyConnection(connection) {
    if (!window.confirm(`Delete "${connection.name}"? This cannot be undone.`)) {
        return;
    }

    router.delete(route('connections.destroy', connection.id), { preserveScroll: true });
}
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Connectivity"
            title="Connections"
            subtitle="External systems available to your pipelines."
        >
            <template #actions>
                <Button as-child>
                    <Link :href="route('connections.create')" data-tour="connections-new">
                        <Icon name="plus" :size="16" /> New connection
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <div class="mb-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Total sources</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em]">{{ connections.total }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Active</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-success">{{ connections.data.filter((c) => c.status === 'active').length }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Connector types</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-accent">{{ new Set(connections.data.map((c) => c.type)).size }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Total pipelines</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-warning">{{ connections.data.reduce((sum, c) => sum + c.pipelines_count, 0) }}</p>
            </CardContent></Card>
        </div>

        <Card class="overflow-hidden" data-tour="connections-table">
            <div class="flex flex-wrap items-center gap-3 border-b border-border px-4 py-3">
                <div class="relative min-w-[220px] flex-1">
                    <Icon name="search" :size="15" class="absolute left-3 top-2.5 text-muted-foreground" />
                    <Input v-model="search" type="search" placeholder="Search connections..." class="pl-9" />
                </div>
                <Select v-model="statusFilter">
                    <SelectTrigger class="w-auto">
                        <SelectValue placeholder="All statuses" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All statuses</SelectItem>
                        <SelectItem value="active">Active</SelectItem>
                        <SelectItem value="paused">Paused</SelectItem>
                    </SelectContent>
                </Select>
            </div>

            <Table v-if="filtered.length">
                <TableHeader>
                    <TableRow>
                        <TableHead>Source</TableHead>
                        <TableHead>Type</TableHead>
                        <TableHead>Datasets</TableHead>
                        <TableHead>Pipelines</TableHead>
                        <TableHead>Last tested</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="text-right">Actions</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="connection in filtered" :key="connection.id">
                        <TableCell>
                            <Link :href="route('connections.show', connection.id)" class="flex items-center gap-3">
                                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-accent/10 text-accent">
                                    <Icon :name="definitionFor(connection.type)?.icon ?? 'plug'" :size="17" />
                                </span>
                                <span>
                                    <span class="block text-sm font-semibold">{{ connection.name }}</span>
                                    <span class="block text-[11px] text-muted-foreground">#{{ connection.id }}</span>
                                </span>
                            </Link>
                        </TableCell>
                        <TableCell class="text-xs text-muted-foreground">{{ definitionFor(connection.type)?.label ?? connection.type }}</TableCell>
                        <TableCell class="font-mono tabular-nums text-muted-foreground">{{ connection.datasets_count }}</TableCell>
                        <TableCell class="font-mono tabular-nums text-muted-foreground">{{ connection.pipelines_count }}</TableCell>
                        <TableCell class="text-xs text-muted-foreground">{{ relativeTime(connection.last_tested_at) }}</TableCell>
                        <TableCell>
                            <Badge
                                variant="outline"
                                :class="connection.status === 'active'
                                    ? 'border-transparent bg-success/10 text-success'
                                    : 'border-transparent bg-muted text-muted-foreground'"
                            >
                                <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ connection.status }}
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
                                        <Link :href="route('connections.test', connection.id)" method="post" as="button" class="flex items-center gap-2">
                                            <Icon name="activity" :size="15" /> Test connection
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem as-child>
                                        <Link :href="route('connections.edit', connection.id)" class="flex items-center gap-2">
                                            <Icon name="edit" :size="15" /> Edit
                                        </Link>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem as-child variant="destructive">
                                        <button type="button" class="flex w-full items-center gap-2" @click="destroyConnection(connection)">
                                            <Icon name="trash" :size="15" /> Delete
                                        </button>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <EmptyState v-else icon="plug" title="No connections found" description="Adjust your filters or add a new source to get started.">
                <Button as-child>
                    <Link :href="route('connections.create')"><Icon name="plus" :size="15" /> Add connection</Link>
                </Button>
            </EmptyState>
        </Card>
    </AppShell>
</template>