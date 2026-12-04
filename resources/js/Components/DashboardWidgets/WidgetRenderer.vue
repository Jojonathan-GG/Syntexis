<script setup>
import { markRaw } from 'vue';
import { Button } from '@/Components/Ui/button';
import Icon from '@/Components/Ui/Icon.vue';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import StatCardWidget from './StatCardWidget.vue';
import LineChartWidget from './LineChartWidget.vue';
import BarChartWidget from './BarChartWidget.vue';
import TopNTableWidget from './TopNTableWidget.vue';
import CategoryBreakdownWidget from './CategoryBreakdownWidget.vue';
import FreshnessWidget from './FreshnessWidget.vue';
import PipelineStatsWidget from './PipelineStatsWidget.vue';
import RunVolumeChartWidget from './RunVolumeChartWidget.vue';
import AlertsFeedWidget from './AlertsFeedWidget.vue';
import ActivityFeedWidget from './ActivityFeedWidget.vue';
import TopDatasetsWidget from './TopDatasetsWidget.vue';
import AnomalyFlagWidget from './AnomalyFlagWidget.vue';

const props = defineProps({
    widget: { type: Object, required: true },
    editing: { type: Boolean, default: false },
});

const emit = defineEmits(['remove', 'toggle-hidden']);

const renderers = {
    stat_card: markRaw(StatCardWidget),
    line_chart: markRaw(LineChartWidget),
    bar_chart: markRaw(BarChartWidget),
    top_n_table: markRaw(TopNTableWidget),
    category_breakdown: markRaw(CategoryBreakdownWidget),
    freshness_indicator: markRaw(FreshnessWidget),
    pipeline_stats: markRaw(PipelineStatsWidget),
    run_volume_chart: markRaw(RunVolumeChartWidget),
    alerts_feed: markRaw(AlertsFeedWidget),
    activity_feed: markRaw(ActivityFeedWidget),
    top_datasets: markRaw(TopDatasetsWidget),
    anomaly_flag: markRaw(AnomalyFlagWidget),
};
</script>

<template>
    <div v-if="renderers[widget.template]" class="relative min-w-0">
        <div v-if="editing" class="absolute right-2 top-2 z-10 flex gap-1">
            <Button variant="outline" size="icon" class="h-7 w-7" :aria-label="widget.hidden ? 'Show widget' : 'Hide widget'" @click="emit('toggle-hidden', widget.id)">
                <Icon :name="widget.hidden ? 'eye' : 'eye-off'" :size="13" />
            </Button>
            <Button variant="destructive" size="icon" class="h-7 w-7" aria-label="Remove widget" @click="emit('remove', widget.id)">
                <Icon name="x" :size="13" />
            </Button>
        </div>
        <component :is="renderers[widget.template]" :widget="widget" :data="widget.data ?? null" />
    </div>
    <EmptyState v-else icon="activity" title="Unsupported widget" description="This widget type is not available." />
</template>
