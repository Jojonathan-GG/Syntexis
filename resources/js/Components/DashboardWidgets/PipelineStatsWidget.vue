<script setup>
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import { formatNumber } from './format';

defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <Card>
        <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ widget.title }}</CardTitle></CardHeader>
        <CardContent v-if="data" class="grid grid-cols-2 gap-4">
            <div><p class="text-[11px] text-muted-foreground">Connections</p><p class="mt-1 font-mono text-lg font-bold">{{ formatNumber(data.connections) }}</p></div>
            <div><p class="text-[11px] text-muted-foreground">Active pipelines</p><p class="mt-1 font-mono text-lg font-bold">{{ formatNumber(data.activePipelines) }}</p></div>
            <div><p class="text-[11px] text-muted-foreground">Records</p><p class="mt-1 font-mono text-lg font-bold">{{ formatNumber(data.records) }}</p></div>
            <div><p class="text-[11px] text-muted-foreground">Success rate</p><p class="mt-1 font-mono text-lg font-bold">{{ data.successRate }}%</p></div>
        </CardContent>
        <CardContent v-else><EmptyState icon="activity" title="No pipeline data" description="Pipeline metrics will appear here." /></CardContent>
    </Card>
</template>
