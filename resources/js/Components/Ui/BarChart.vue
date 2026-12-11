<script setup>
import { computed } from 'vue';

const props = defineProps({
    data: { type: Array, default: () => [] },
    height: { type: Number, default: 180 },
});

const max = computed(() => {
    const values = props.data.flatMap((item) => [Number(item.success) || 0, Number(item.failed) || 0]);
    return Math.max(1, ...values);
});

function barHeight(value) {
    return `${Math.max(2, ((Number(value) || 0) / max.value) * 100)}%`;
}
</script>

<template>
    <div class="w-full">
        <div class="overflow-x-auto pb-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent" tabindex="0" role="group" aria-label="Chart values, scroll horizontally for more dates">
            <div class="flex items-end gap-1" :style="{ height: `${height}px` }">
                <div v-for="(item, index) in data" :key="index" class="group flex h-full min-w-9 flex-1 flex-col justify-end">
                    <div class="flex h-full items-end justify-center gap-0.5">
                        <div
                            class="w-1/3 rounded-t bg-accent transition group-hover:opacity-80"
                            :style="{ height: barHeight(item.success) }"
                            :title="`${item.success} successful`"
                        />
                        <div
                            v-if="item.failed"
                            class="w-1/3 rounded-t bg-destructive transition group-hover:opacity-80"
                            :style="{ height: barHeight(item.failed) }"
                            :title="`${item.failed} failed`"
                        />
                    </div>
                    <span class="mt-2 whitespace-nowrap text-center text-[10px] text-muted-foreground">{{ item.label }}</span>
                </div>
            </div>
        </div>
        <div class="mt-3 flex items-center gap-4 border-t border-border pt-3 text-xs text-muted-foreground">
            <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm bg-accent" /> Successful</span>
            <span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm bg-destructive" /> Failed</span>
        </div>
    </div>
</template>