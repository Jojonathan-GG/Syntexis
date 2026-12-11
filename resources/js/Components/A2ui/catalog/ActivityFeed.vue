<script setup>
import ActivityFeedWidget from '@/Components/DashboardWidgets/ActivityFeedWidget.vue';
defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <ActivityFeedWidget :widget="{ title: node.props.title ?? 'Recent activity' }" :data="data" />
    </div>
</template>
