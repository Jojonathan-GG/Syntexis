<script setup>
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import BarChart from '@/Components/Ui/BarChart.vue';
import EmptyState from '@/Components/Ui/EmptyState.vue';

defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <Card>
        <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ widget.title }}</CardTitle></CardHeader>
        <CardContent>
            <BarChart v-if="data?.points?.length" :data="data.points.map((point) => ({ label: point.label, success: point.value, failed: 0 }))" :height="180" />
            <EmptyState v-else icon="activity" title="No chart data" description="Data will appear after records are ingested." />
        </CardContent>
    </Card>
</template>
