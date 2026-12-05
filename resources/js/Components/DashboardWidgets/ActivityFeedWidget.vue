<script setup>
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import { relativeTime } from './format';

defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <Card>
        <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ widget.title }}</CardTitle></CardHeader>
        <CardContent v-if="data?.activity?.length" class="space-y-3">
            <div v-for="item in data.activity" :key="item.id" class="flex gap-2.5">
                <span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-accent" />
                <div class="min-w-0">
                    <p class="truncate text-xs">{{ item.description }}</p>
                    <p class="text-[10px] text-muted-foreground">{{ item.user ?? 'System' }} · {{ relativeTime(item.created_at) }}</p>
                </div>
            </div>
        </CardContent>
        <CardContent v-else><EmptyState icon="clock" title="No activity yet" description="Workspace activity will appear here." /></CardContent>
    </Card>
</template>
