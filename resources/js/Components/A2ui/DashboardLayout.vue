<script setup>
import Renderer from './Renderer.vue';

defineProps({
    surface: { type: Object, default: null },
});

const emit = defineEmits(['invoke']);
</script>

<template>
    <!-- The surface is the render path; the slot is the legacy grid, kept
         until no dashboard needs it. -->
    <Renderer v-if="surface" :surface="surface" @invoke="emit('invoke', $event)" />
    <slot v-else />
</template>
