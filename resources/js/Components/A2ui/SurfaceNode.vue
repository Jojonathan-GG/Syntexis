<script setup>
import { computed } from 'vue';
import catalog from './catalog';

const props = defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: () => ({}) },
    bindings: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['invoke']);

const component = computed(() => catalog[props.node.component] ?? null);
const children = computed(() => (props.node.children ?? []).filter((child) => child?.meta?.hidden !== true));
</script>

<template>
    <component
        :is="component"
        v-if="component && node.meta?.hidden !== true"
        :node="node"
        :data="data[node.id] ?? null"
        :binding-key="bindings[node.id] ?? null"
        @invoke="emit('invoke', $event)"
    >
        <SurfaceNode
            v-for="child in children"
            :key="child.id"
            :node="child"
            :data="data"
            :bindings="bindings"
            @invoke="emit('invoke', $event)"
        />
    </component>
</template>
