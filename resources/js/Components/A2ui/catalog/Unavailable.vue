<script setup>
import EmptyState from '@/Components/Ui/EmptyState.vue';

defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0 rounded-md border border-border/70">
        <EmptyState
            icon="alert-triangle"
            title="Unavailable"
            :description="`This widget cannot be shown: ${node.props.reason}.`"
        />
    </div>
</template>
