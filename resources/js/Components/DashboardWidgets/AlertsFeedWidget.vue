<script setup>
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import Icon from '@/Components/Ui/Icon.vue';
import { relativeTime } from './format';

defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});

function severityClass(severity) {
    return severity === 'critical' ? 'bg-destructive/10 text-destructive' : severity === 'warning' ? 'bg-warning/10 text-warning' : 'bg-muted text-muted-foreground';
}
</script>

<template>
    <Card>
        <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ widget.title }}</CardTitle></CardHeader>
        <CardContent v-if="data?.alerts?.length" class="space-y-3">
            <div v-for="alert in data.alerts" :key="alert.id" class="flex gap-3 rounded-md border border-border p-3">
                <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md" :class="severityClass(alert.severity)">
                    <Icon name="alert" :size="14" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-semibold">{{ alert.title }}</p>
                    <p class="mt-0.5 text-[11px] text-muted-foreground">{{ relativeTime(alert.created_at) }} · {{ alert.source }}</p>
                </div>
            </div>
        </CardContent>
        <CardContent v-else><EmptyState icon="check" title="All clear" description="No alerts need your attention." /></CardContent>
    </Card>
</template>
