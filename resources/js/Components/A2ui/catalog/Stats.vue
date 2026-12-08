<script setup>
import PipelineStatsWidget from '@/Components/DashboardWidgets/PipelineStatsWidget.vue';
defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <PipelineStatsWidget :widget="{ title: 'Pipeline health' }" :data="data" />
    </div>
</template>
