<script setup>
import { computed } from 'vue';
import SurfaceView from './SurfaceView.vue';

const props = defineProps({
    proposal: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
    bindings: { type: Object, default: () => ({}) },
});

const tree = computed(() => props.proposal?.payload?.node ?? null);
</script>

<template>
    <div v-if="tree" class="rounded-md border border-border/70 bg-card p-3" data-proposal-preview>
        <SurfaceView :tree="tree" :data="data" :bindings="bindings" />
    </div>
</template>
