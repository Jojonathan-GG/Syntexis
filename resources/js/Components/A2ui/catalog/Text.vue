<script setup>
defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <p :data-node-id="node.id" class="text-sm text-foreground">{{ node.props.value }}</p>
</template>
