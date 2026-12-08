<script setup>
import AnomalyFlagWidget from '@/Components/DashboardWidgets/AnomalyFlagWidget.vue';
defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <AnomalyFlagWidget :widget="{ title: node.props.metric }" :data="data" />
    </div>
</template>
