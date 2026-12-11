<script setup>
import StatCard from '@/Components/Ui/StatCard.vue';
import { formatNumber } from '@/Components/DashboardWidgets/format';

const props = defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <StatCard
            :label="node.props.label"
            :value="formatNumber(data?.value)"
            icon="activity"
            color="var(--accent)"
            :series="data?.series ?? []"
        />
    </div>
</template>
