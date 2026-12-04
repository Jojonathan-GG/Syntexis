<script setup>
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import Icon from '@/Components/Ui/Icon.vue';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import { relativeTime, formatNumber } from './format';

defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <Card>
        <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ widget.title }}</CardTitle></CardHeader>
        <CardContent v-if="data" class="flex items-center justify-between gap-4">
            <div>
                <p class="text-xs text-muted-foreground">Last updated {{ relativeTime(data.freshness_at) }}</p>
                <p class="mt-2 font-mono tabular-nums text-xl font-bold">{{ formatNumber(data.record_count) }} <span class="text-xs font-medium text-muted-foreground">records</span></p>
            </div>
            <Icon name="clock" :size="18" class="text-accent" />
        </CardContent>
        <CardContent v-else><EmptyState icon="activity" title="No freshness data" description="This dataset has not been refreshed yet." /></CardContent>
    </Card>
</template>
