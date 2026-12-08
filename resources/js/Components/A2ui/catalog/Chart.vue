<script setup>
import { computed } from 'vue';
import BarChartWidget from '@/Components/DashboardWidgets/BarChartWidget.vue';
import LineChartWidget from '@/Components/DashboardWidgets/LineChartWidget.vue';

const props = defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});

const renderer = computed(() => (props.node.props.kind === 'bar' ? BarChartWidget : LineChartWidget));
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <component :is="renderer" :widget="{ title: node.props.title }" :data="data" />
    </div>
</template>
