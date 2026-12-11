<script setup>
import { computed, ref } from 'vue';
import SurfaceView from '@/Components/A2ui/SurfaceView.vue';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import Icon from '@/Components/Ui/Icon.vue';

const props = defineProps({
    directive: { type: Object, required: true },
    readonly: { type: Boolean, default: false },
});

const emit = defineEmits(['status']);

const showEvidence = ref(false);

const actionLabels = {
    discount: 'Discount',
    inventory: 'Inventory',
    marketing: 'Marketing',
    pricing: 'Pricing',
    risk: 'Risk',
    focus: 'Focus',
};

const actionLabel = computed(() => actionLabels[props.directive.action] ?? props.directive.action);

const priorityClass = computed(
    () =>
        ({
            high: 'border-transparent bg-destructive/10 text-destructive',
            medium: 'border-transparent bg-warning/10 text-warning',
            low: 'border-transparent bg-muted text-muted-foreground',
        })[props.directive.priority] ?? 'border-transparent bg-muted text-muted-foreground',
);

const computedAt = computed(() => (props.directive.computed_at ? new Date(props.directive.computed_at).toLocaleDateString() : null));
</script>

<template>
    <div class="rounded-md border border-border bg-card p-4">
        <div class="flex flex-wrap items-center gap-2">
            <Badge variant="outline" class="border-transparent bg-accent/10 text-accent">{{ actionLabel }}</Badge>
            <Badge variant="outline" :class="priorityClass">{{ directive.priority }}</Badge>
            <span v-if="directive.segment?.value" class="text-[11px] text-muted-foreground">{{ directive.segment.value }}</span>
        </div>
        <p class="mt-2 text-sm font-semibold tracking-[-0.015em] text-foreground">{{ directive.title }}</p>
        <p class="mt-1 text-sm text-muted-foreground">{{ directive.summary }}</p>
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <span class="font-mono text-[11px] tabular-nums text-muted-foreground">{{ directive.sample_size }} records</span>
            <Button variant="ghost" size="sm" data-test="evidence-toggle" @click="showEvidence = !showEvidence">
                <Icon name="activity" :size="13" />
                {{ showEvidence ? 'Hide evidence' : 'Evidence' }}
            </Button>
            <template v-if="!readonly">
                <Button variant="outline" size="sm" data-test="dismiss" @click="emit('status', 'dismissed')">Dismiss</Button>
                <Button variant="outline" size="sm" data-test="done" @click="emit('status', 'done')">Done</Button>
            </template>
            <span v-else-if="computedAt" class="text-[11px] text-muted-foreground">as of {{ computedAt }}</span>
        </div>
        <div v-if="showEvidence" class="mt-3 border-t border-border pt-3">
            <SurfaceView :tree="directive.surface" :data="directive.surface_data" :bindings="{}" />
        </div>
    </div>
</template>
