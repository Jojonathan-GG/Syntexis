<script setup>
import StatCard from '@/Components/Ui/StatCard.vue';
import { formatNumber } from './format';

defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <StatCard
        :label="widget.title"
        :value="formatNumber(data?.value)"
        icon="activity"
        color="var(--accent)"
        :series="data?.series ?? []"
    />
</template>
