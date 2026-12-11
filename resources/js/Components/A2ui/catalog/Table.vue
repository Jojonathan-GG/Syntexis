<script setup>
import CategoryBreakdownWidget from '@/Components/DashboardWidgets/CategoryBreakdownWidget.vue';
import TopNTableWidget from '@/Components/DashboardWidgets/TopNTableWidget.vue';
import { computed } from 'vue';

const props = defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});

const renderer = computed(() => (Array.isArray(props.data?.segments) ? CategoryBreakdownWidget : TopNTableWidget));
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <component :is="renderer" :widget="{ title: node.props.title }" :data="data" />
    </div>
</template>
