<script setup>
import FreshnessWidget from '@/Components/DashboardWidgets/FreshnessWidget.vue';
defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <FreshnessWidget :widget="{ title: node.props.label ?? 'Data freshness' }" :data="data" />
    </div>
</template>
