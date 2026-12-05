<script setup>
import { computed } from 'vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import { formatNumber } from './format';

const props = defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});

const maxValue = computed(() => Math.max(1, ...((props.data?.segments ?? []).map((segment) => Number(segment.value) || 0))));
</script>

<template>
    <Card>
        <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ widget.title }}</CardTitle></CardHeader>
        <CardContent>
            <div v-if="data?.segments?.length" class="space-y-4">
                <div v-for="segment in data.segments" :key="segment.label">
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <span class="truncate text-xs font-semibold">{{ segment.label || 'Unspecified' }}</span>
                        <span class="font-mono tabular-nums text-[11px] text-muted-foreground">{{ formatNumber(segment.value) }}</span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-muted">
                        <div class="h-full rounded-full bg-accent" :style="{ width: `${(Number(segment.value) / maxValue) * 100}%` }" />
                    </div>
                </div>
            </div>
            <EmptyState v-else icon="activity" title="No category data" description="Data will appear after records are ingested." />
        </CardContent>
    </Card>
</template>
