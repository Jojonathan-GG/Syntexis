<script setup>
defineProps({
    label: { type: String, default: '' },
});

// Bound, not a literal src: the asset pipeline rewrites a literal absolute
// path into a module import, which breaks under Vitest.
const logo = '/logo.png';
</script>

<template>
    <img :src="logo" :alt="label" class="object-contain" />
</template>
