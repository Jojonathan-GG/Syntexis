<script setup>
defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <div class="grid min-w-0 gap-4">
        <slot />
    </div>
</template>
