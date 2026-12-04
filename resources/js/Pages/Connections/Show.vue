<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import { Badge } from '@/Components/Ui/badge';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Button } from '@/Components/Ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';

const props = defineProps({
    connection: { type: Object, required: true },
    definition: { type: Object, default: null },
});

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : 'Never';
}

function statusBadge(status) {
    return status === 'active'
        ? 'border-transparent bg-success/10 text-success'
        : 'border-transparent bg-muted text-muted-foreground';
}
</script>

<template>
    <AppShell>
        <PageHeader
            :eyebrow="definition?.category ?? 'Connection'"
            :title="connection.name"
            :subtitle="definition?.description ?? 'External data source'"
        >
            <template #actions>
                <Button variant="outline" as-child><Link :href="route('connections.index')"><Icon name="x" :size="15" /> Back</Link></Button>
                <Button variant="outline" as-child>
                    <Link :href="route('connections.test', connection.id)" method="post" as="button">
                        <Icon name="activity" :size="15" /> Test connection
                    </Link>
                </Button>
                <Button as-child>
                    <Link :href="route('connections.edit', connection.id)"><Icon name="edit" :size="15" /> Edit</Link>
                </Button>
            </template>
        </PageHeader>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <Card>
                    <CardHeader class="flex flex-row items-center justify-between space-y-0">
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Configuration</CardTitle>
                        <Badge variant="outline" :class="statusBadge(connection.status)">
                            <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ connection.status }}
                        </Badge>
                    </CardHeader>
                    <CardContent>
                        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <dt class="mb-2 block text-xs font-semibold text-muted-foreground">Connector type</dt>
                                <dd class="text-sm font-medium">{{ definition?.label ?? connection.type }}</dd>
                            </div>
                            <div>
                                <dt class="mb-2 block text-xs font-semibold text-muted-foreground">Last tested</dt>
                                <dd class="text-sm font-medium">{{ formatDate(connection.last_tested_at) }}</dd>
                            </div>
                            <div>
                                <dt class="mb-2 block text-xs font-semibold text-muted-foreground">Created by</dt>
                                <dd class="text-sm font-medium">{{ connection.creator?.name ?? 'System' }}</dd>
                            </div>
                            <div>
                                <dt class="mb-2 block text-xs font-semibold text-muted-foreground">Added</dt>
                                <dd class="text-sm font-medium">{{ formatDate(connection.created_at) }}</dd>
                            </div>
                        </dl>

                        <div class="mt-6 rounded-md bg-muted p-4">
                            <p class="mb-2 block text-xs font-semibold text-muted-foreground mb-3">Stored configuration</p>
                            <pre class="font-mono tabular-nums overflow-x-auto text-xs leading-relaxed text-muted-foreground">{{ JSON.stringify(connection.config ?? {}, null, 2) }}</pre>
                        </div>
                    </CardContent>
                </Card>

                <Card class="overflow-hidden">
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Downstream datasets</CardTitle>
                    </CardHeader>
                    <div v-if="connection.datasets?.length" class="divide-y divide-border">
                        <Link
                            v-for="dataset in connection.datasets"
                            :key="dataset.id"
                            :href="route('datasets.show', dataset.id)"
                            class="flex items-center gap-3 px-5 py-3 transition hover:bg-muted/60"
                        >
                            <Icon name="database" :size="16" class="text-accent" />
                            <span class="flex-1 text-sm font-medium">{{ dataset.name }}</span>
                            <span class="font-mono tabular-nums text-xs text-muted-foreground">{{ dataset.record_count.toLocaleString() }} rows</span>
                            <Icon name="chevron-right" :size="14" class="text-muted-foreground" />
                        </Link>
                    </div>
                    <EmptyState v-else icon="database" title="No datasets" description="No datasets are using this connection yet." />
                </Card>
            </div>

            <aside class="space-y-4">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Pipelines</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div class="space-y-2">
                            <Link
                                v-for="pipeline in connection.pipelines ?? []"
                                :key="pipeline.id"
                                :href="route('pipelines.show', pipeline.id)"
                                class="flex items-center justify-between rounded-md border border-border px-3 py-2 text-sm transition hover:border-accent"
                            >
                                <span class="font-medium">{{ pipeline.name }}</span>
                                <Badge variant="outline" :class="statusBadge(pipeline.status)">{{ pipeline.status }}</Badge>
                            </Link>
                            <p v-if="!connection.pipelines?.length" class="py-6 text-center text-xs text-muted-foreground">No pipelines yet.</p>
                        </div>
                    </CardContent>
                </Card>

                <Card class="border-destructive/40">
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em] text-destructive">Danger zone</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p class="text-xs text-muted-foreground">Removing a connection cannot be undone. Pipelines using it will stop working.</p>
                        <Button
                            variant="destructive"
                            class="mt-4 w-full"
                            @click="router.delete(route('connections.destroy', connection.id))"
                        >
                            <Icon name="trash" :size="15" /> Delete connection
                        </Button>
                    </CardContent>
                </Card>
            </aside>
        </div>
    </AppShell>
</template>