<script setup>
import RunVolumeChartWidget from '@/Components/DashboardWidgets/RunVolumeChartWidget.vue';
defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <RunVolumeChartWidget :widget="{ title: node.props.title ?? 'Run volume' }" :data="data" />
    </div>
</template>
