<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import { Badge } from '@/Components/Ui/badge';
import Icon from '../../Components/Ui/Icon.vue';
import WidgetRenderer from '../../Components/DashboardWidgets/WidgetRenderer.vue';
import DirectiveList from '@/Components/Directives/DirectiveList.vue';
import EmptyState from '../../Components/Ui/EmptyState.vue';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/Ui/tabs';

const props = defineProps({
    dataset: { type: Object, required: true },
    records: { type: Array, default: () => [] },
    pipelines: { type: Array, default: () => [] },
    dashboard: { type: Object, default: null },
    directives: { type: Object, default: null },
});

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '—';
}

const columns = computed(() => (props.dataset.schema_json ?? []).map((field) => field.name));
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Canonical data"
            :title="dataset.name"
            :subtitle="dataset.description ?? 'Unified dataset'"
        >
            <template #actions>
                <Button variant="outline" as-child>
                    <Link :href="route('datasets.index')">
                        <Icon name="x" :size="15" /> Back
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <DirectiveList v-if="directives" :directives="directives" />

        <div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Total records</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em]">{{ dataset.record_count.toLocaleString() }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Canonical fields</p>
                <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-accent">{{ dataset.schema_json?.length ?? 0 }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Source</p>
                <p class="mt-2 truncate text-sm font-semibold">{{ dataset.connection?.name ?? '—' }}</p>
            </CardContent></Card>
            <Card><CardContent class="p-6">
                <p class="text-[11px] font-medium text-muted-foreground">Freshness</p>
                <p class="mt-2">
                    <Badge variant="outline" class="border-transparent bg-success/10 text-success">
                        <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ formatDate(dataset.freshness_at) }}
                    </Badge>
                </p>
            </CardContent></Card>
        </div>

        <Tabs default-value="overview" class="space-y-4">
            <TabsList>
                <TabsTrigger value="overview">Overview</TabsTrigger>
                <TabsTrigger value="dashboard">Dashboard</TabsTrigger>
            </TabsList>

            <TabsContent value="overview" class="grid grid-cols-1 gap-5 xl:grid-cols-4">
        <div class="grid grid-cols-1 gap-5 xl:grid-cols-4">
            <div class="space-y-5 xl:col-span-3">
                <Card class="overflow-hidden">
                    <CardHeader class="flex flex-row items-start justify-between space-y-0">
                        <div>
                            <CardTitle class="text-sm font-bold tracking-[-0.015em]">Record preview</CardTitle>
                            <p class="mt-0.5 text-xs text-muted-foreground">Most recent normalized records</p>
                        </div>
                        <span class="font-mono tabular-nums text-xs text-muted-foreground">{{ dataset.record_count.toLocaleString() }} total</span>
                    </CardHeader>
                    <Table v-if="records.length">
                        <TableHeader>
                            <TableRow>
                                <TableHead>External ID</TableHead>
                                <TableHead v-for="column in columns" :key="column" class="capitalize">{{ column }}</TableHead>
                                <TableHead class="text-right">Created</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="record in records" :key="record.id">
                                <TableCell class="font-mono tabular-nums text-xs font-semibold text-accent">{{ record.external_id }}</TableCell>
                                <TableCell v-for="column in columns" :key="column" class="text-xs text-muted-foreground">
                                    {{ record.data?.[column] ?? '—' }}
                                </TableCell>
                                <TableCell class="text-right text-xs text-muted-foreground">{{ formatDate(record.created_at) }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                    <p v-else class="py-10 text-center text-sm text-muted-foreground">No records yet.</p>
                </Card>

                <Card data-tour="dataset-schema">
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Canonical schema</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <div v-for="field in dataset.schema_json ?? []" :key="field.name" class="flex items-center justify-between rounded-md border border-border px-3 py-2.5">
                                <span class="text-xs font-semibold">{{ field.name }}</span>
                                <Badge variant="outline" class="border-transparent bg-muted text-muted-foreground">{{ field.type }}</Badge>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <aside class="space-y-5">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Producing pipelines</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div class="space-y-2">
                            <Link
                                v-for="pipeline in pipelines"
                                :key="pipeline.id"
                                :href="route('pipelines.show', pipeline.id)"
                                class="flex items-center justify-between rounded-md border border-border px-3 py-2.5 text-xs transition hover:border-accent"
                            >
                                <span class="font-semibold">{{ pipeline.name }}</span>
                                <Badge
                                    variant="outline"
                                    :class="pipeline.status === 'active'
                                        ? 'border-transparent bg-success/10 text-success'
                                        : 'border-transparent bg-muted text-muted-foreground'"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ pipeline.status }}
                                </Badge>
                            </Link>
                            <p v-if="!pipelines.length" class="py-6 text-center text-xs text-muted-foreground">No pipelines target this dataset.</p>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Dataset metadata</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <dl class="space-y-3 text-xs">
                            <div class="flex justify-between"><dt class="text-muted-foreground">ID</dt><dd class="font-mono tabular-nums">#{{ dataset.id }}</dd></div>
                            <div class="flex justify-between"><dt class="text-muted-foreground">Created</dt><dd>{{ formatDate(dataset.created_at) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-muted-foreground">Source ID</dt><dd class="font-mono tabular-nums">#{{ dataset.connection_id ?? '—' }}</dd></div>
                        </dl>
                    </CardContent>
                </Card>
            </aside>
        </div>
            </TabsContent>

            <TabsContent value="dashboard">
                <div v-if="dashboard?.widgets?.length" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <WidgetRenderer v-for="widget in dashboard.widgets" :key="widget.id" :widget="widget" />
                </div>
                <Card v-else>
                    <CardContent class="p-0">
                        <EmptyState
                            icon="activity"
                            title="Dashboard is being prepared"
                            description="A generated dashboard will appear here once this dataset has been analyzed."
                        />
                    </CardContent>
                </Card>
            </TabsContent>
        </Tabs>
    </AppShell>
</template>
