<script setup>
import { computed } from 'vue';
import ActivityFeedWidget from '@/Components/DashboardWidgets/ActivityFeedWidget.vue';
import TopDatasetsWidget from '@/Components/DashboardWidgets/TopDatasetsWidget.vue';
import Control from './Control.vue';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import Icon from '@/Components/Ui/Icon.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import { relativeTime } from '@/Components/DashboardWidgets/format';

const props = defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
    bindingKey: { type: String, default: null },
});

const emit = defineEmits(['invoke']);

const isAlerts = computed(() => props.node.props.source === 'alerts_feed');

const renderer = computed(() => (props.node.props.source === 'activity_feed' ? ActivityFeedWidget : TopDatasetsWidget));

function severityClass(severity) {
    return severity === 'critical'
        ? 'bg-destructive/10 text-destructive'
        : severity === 'warning'
          ? 'bg-warning/10 text-warning'
          : 'bg-muted text-muted-foreground';
}

// Alerts get an action each; the other list sources stay read-only.
const actionable = computed(() => (props.node.children ?? []).filter((child) => child?.component === 'control'));
</script>

<template>
    <div :data-node-id="node.id" class="min-w-0">
        <Card v-if="isAlerts">
            <CardHeader>
                <CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ node.props.title }}<slot /></CardTitle>
            </CardHeader>
            <CardContent v-if="data?.alerts?.length" class="space-y-3">
                <div v-for="alert in data.alerts" :key="alert.id" class="flex gap-3 rounded-md border border-border p-3">
                    <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md" :class="severityClass(alert.severity)">
                        <Icon name="alert" :size="14" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-semibold">{{ alert.title }}</p>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            {{ relativeTime(alert.created_at) }} · {{ alert.source }} · {{ alert.status }}
                        </p>
                    </div>
                    <Control
                        v-if="actionable.length && alert.status !== 'acknowledged'"
                        :node="{ ...actionable[0], props: { ...actionable[0].props, target: String(alert.id) } }"
                        @invoke="emit('invoke', $event)"
                    />
                </div>
            </CardContent>
            <CardContent v-else><EmptyState icon="check" title="All clear" description="No alerts need your attention." /></CardContent>
        </Card>
        <component :is="renderer" v-else :widget="{ title: node.props.title }" :data="data" />
    </div>
</template>
