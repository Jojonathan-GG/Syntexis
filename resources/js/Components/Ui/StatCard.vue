<script setup>
import { Card } from '@/Components/Ui/card';
import Icon from './Icon.vue';
import Sparkline from './Sparkline.vue';

const props = defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], required: true },
    change: { type: [String, Number], default: null },
    icon: { type: String, default: 'activity' },
    color: { type: String, default: '#D6462F' },
    series: { type: Array, default: () => [] },
});

function formatChange(change) {
    if (change === null || change === undefined) {
        return null;
    }

    const value = Number(change);
    return `${value > 0 ? '+' : ''}${value.toFixed(1)}%`;
}
</script>

<template>
    <Card class="relative overflow-hidden border-t-2 border-t-primary">
        <div class="p-6">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-[11px] font-medium text-muted-foreground">
                        {{ label }}
                    </p>
                    <p class="font-mono tabular-nums mt-2 text-2xl font-bold tracking-[-0.04em] text-foreground">
                        {{ value }}
                    </p>
                </div>
                <div
                    class="flex h-9 w-9 items-center justify-center rounded-md"
                    :style="{ background: `color-mix(in srgb, ${color} 12%, transparent)`, color }"
                >
                    <Icon :name="icon" :size="18" />
                </div>
            </div>

            <div class="mt-4 flex items-end justify-between gap-3">
                <span
                    v-if="formatChange(change)"
                    class="inline-flex items-center gap-1 text-xs font-semibold"
                    :class="Number(change) >= 0 ? 'text-success' : 'text-destructive'"
                >
                    <Icon :name="Number(change) >= 0 ? 'arrow-up' : 'arrow-down'" :size="13" />
                    {{ formatChange(change) }}
                    <span class="font-normal text-muted-foreground">vs last period</span>
                </span>
                <span v-else class="text-xs text-muted-foreground">Live</span>

                <div v-if="series.length" class="w-20 opacity-80">
                    <Sparkline :values="series" :color="color" />
                </div>
            </div>
        </div>
    </Card>
</template>