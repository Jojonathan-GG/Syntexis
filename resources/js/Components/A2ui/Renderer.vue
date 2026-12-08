<script setup>
import { reactive, watch } from 'vue';
import SurfaceView from './SurfaceView.vue';

const props = defineProps({
    surface: { type: Object, required: true },
});

const emit = defineEmits(['invoke']);

// The data model is the renderer's own state: actions patch it in place
// rather than forcing an Inertia visit.
const model = reactive({ ...(props.surface.data ?? {}) });

watch(
    () => props.surface.data,
    (next) => {
        Object.keys(model).forEach((key) => {
            delete model[key];
        });
        Object.assign(model, next ?? {});
    },
);

defineExpose({ model });
</script>

<template>
    <SurfaceView
        :tree="surface.tree"
        :data="model"
        :bindings="surface.bindings ?? {}"
        @invoke="emit('invoke', $event)"
    />
</template>
