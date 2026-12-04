<script setup>
import { Badge } from '@/Components/Ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import Icon from '@/Components/Ui/Icon.vue';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import { formatNumber } from './format';

defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <Card class="h-full">
        <CardHeader>
            <CardTitle class="flex items-center gap-2 text-sm font-bold tracking-[-0.015em]">
                <Icon name="activity" :size="15" class="text-accent" />
                {{ widget.title }}
            </CardTitle>
        </CardHeader>
        <CardContent>
            <EmptyState v-if="!data" icon="activity" title="No anomaly data yet" description="This widget fills in as records arrive." />

            <div v-else class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm font-semibold capitalize">{{ data.metric }}</p>
                    <Badge v-if="data.direction === 'spike'" class="bg-red-500/10 text-red-600 dark:text-red-400" variant="secondary">Spike</Badge>
                    <Badge v-else-if="data.direction === 'dip'" class="bg-blue-500/10 text-blue-600 dark:text-blue-400" variant="secondary">Dip</Badge>
                    <Badge v-else variant="outline">Steady</Badge>
                </div>
                <template v-if="data.direction">
                    <p class="text-2xl font-bold tracking-[-0.02em]">{{ formatNumber(data.value) }}</p>
                    <p class="text-xs text-muted-foreground">
                        {{ data.direction === 'spike' ? 'Up' : 'Down' }} {{ Math.abs(Math.round(data.deviation * 100)) }}% vs baseline {{ formatNumber(data.baseline) }}
                    </p>
                </template>
                <p v-else class="text-sm text-muted-foreground">No significant change.</p>
            </div>
        </CardContent>
    </Card>
</template>
