<script setup>
import SurfaceNode from './SurfaceNode.vue';

defineProps({
    tree: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
    bindings: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['invoke']);
</script>

<template>
    <SurfaceNode :node="tree" :data="data" :bindings="bindings" @invoke="emit('invoke', $event)" />
</template>
