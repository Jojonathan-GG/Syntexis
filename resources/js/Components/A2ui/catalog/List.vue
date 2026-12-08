<script setup>
import ActivityFeedWidget from '@/Components/DashboardWidgets/ActivityFeedWidget.vue';
import AlertsFeedWidget from '@/Components/DashboardWidgets/AlertsFeedWidget.vue';
import TopDatasetsWidget from '@/Components/DashboardWidgets/TopDatasetsWidget.vue';
import { computed } from 'vue';

const props = defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
    bindingKey: { type: String, default: null },
});

const emit = defineEmits(['invoke']);

const renderer = computed(() => {
    if (props.node.props.source === 'activity_feed') {
        return ActivityFeedWidget;
    }

    return props.node.props.source === 'top_datasets' ? TopDatasetsWidget : AlertsFeedWidget;
});
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <component :is="renderer" :widget="{ title: node.props.title }" :data="data" @invoke="emit('invoke', $event)" />
    </div>
</template>
