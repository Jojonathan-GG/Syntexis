<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import { formatNumber } from './format';

const props = defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});

const maxRecords = computed(() => Math.max(1, ...((props.data?.datasets ?? []).map((dataset) => Number(dataset.record_count) || 0))));
</script>

<template>
    <Card>
        <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ widget.title }}</CardTitle></CardHeader>
        <CardContent v-if="data?.datasets?.length" class="space-y-4">
            <div v-for="dataset in data.datasets" :key="dataset.id">
                <div class="mb-1 flex items-center justify-between gap-2">
                    <Link :href="route('datasets.show', dataset.id)" class="truncate text-xs font-semibold hover:text-accent">{{ dataset.name }}</Link>
                    <span class="font-mono tabular-nums text-[11px] text-muted-foreground">{{ formatNumber(dataset.record_count) }}</span>
                </div>
                <div class="h-1.5 overflow-hidden rounded-full bg-muted">
                    <div class="h-full rounded-full bg-accent" :style="{ width: `${(Number(dataset.record_count) / maxRecords) * 100}%` }" />
                </div>
            </div>
        </CardContent>
        <CardContent v-else><EmptyState icon="database" title="No datasets" description="Ingest data to populate your datasets." /></CardContent>
    </Card>
</template>
