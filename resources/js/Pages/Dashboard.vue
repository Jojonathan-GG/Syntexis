<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppShell from '../Layouts/AppShell.vue';
import PageHeader from '../Components/Ui/PageHeader.vue';
import EmptyState from '../Components/Ui/EmptyState.vue';
import Icon from '../Components/Ui/Icon.vue';
import DashboardLayout from '../Components/A2ui/DashboardLayout.vue';
import ProposalPreview from '../Components/A2ui/ProposalPreview.vue';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/Ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/Ui/select';

const props = defineProps({
    dashboard: { type: Object, default: null },
    proposals: { type: Array, default: () => [] },
    datasets: { type: Array, default: () => [] },
    aiConfigured: { type: Boolean, default: false },
});

const page = usePage();
const firstName = computed(() => (page.props.auth?.user?.name ?? '').split(' ')[0]);
const greeting = computed(() => (firstName.value ? `Good to see you, ${firstName.value}` : 'Workspace overview'));
const editing = ref(false);
const curating = ref(false);

function requestSuggestions() {
    if (curating.value) {
        return;
    }

    curating.value = true;
    router.post(
        route('dashboard.curate'),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                curating.value = false;
            },
        },
    );
}
const widgets = ref([]);

watch(() => props.dashboard?.widgets, (value) => {
    widgets.value = Array.isArray(value) ? value.map((widget) => ({ ...widget })) : [];
}, { immediate: true, deep: true });

const visibleWidgets = computed(() => widgets.value.filter((widget) => !widget.hidden));
const overviewWidgets = computed(() => visibleWidgets.value.filter((widget) => !widget.section || widget.section === 'overview'));
const datasetSections = computed(() => {
    const sections = new Map();

    for (const widget of visibleWidgets.value) {
        if (!widget.section?.startsWith('dataset:')) {
            continue;
        }

        const datasetId = Number(widget.section.split(':')[1]);
        const dataset = props.datasets.find((item) => item.id === datasetId);
        const section = sections.get(datasetId) ?? { id: datasetId, name: dataset?.name ?? 'Dataset', widgets: [] };
        section.widgets.push(widget);
        sections.set(datasetId, section);
    }

    return [...sections.values()];
});

function confirmDashboard() {
    router.post(route('dashboard.confirm'));
}

function saveLayout() {
    router.patch(route('dashboard.layout.update'), { widgets: widgets.value }, {
        preserveScroll: true,
        onSuccess: () => { editing.value = false; },
    });
}

function cancelEditing() {
    widgets.value = (props.dashboard?.widgets ?? []).map((widget) => ({ ...widget }));
    editing.value = false;
}

function removeWidget(widgetId) {
    widgets.value = widgets.value.filter((widget) => widget.id !== widgetId);
}

function toggleWidgetVisibility(widgetId) {
    const widget = widgets.value.find((item) => item.id === widgetId);

    if (widget) {
        widget.hidden = !widget.hidden;
    }
}

function moveWidget(widgetId, offset) {
    const index = widgets.value.findIndex((widget) => widget.id === widgetId);
    const nextIndex = index + offset;

    if (index < 0 || nextIndex < 0 || nextIndex >= widgets.value.length) {
        return;
    }

    const [widget] = widgets.value.splice(index, 1);
    widgets.value.splice(nextIndex, 0, widget);
}

function acceptProposal(proposalId) {
    router.post(route('dashboard.proposals.accept', proposalId), {}, { preserveScroll: true });
}

function dismissProposal(proposalId) {
    router.post(route('dashboard.proposals.dismiss', proposalId), {}, { preserveScroll: true });
}
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Adaptive workspace"
            :title="greeting"
            subtitle="A dashboard shaped around your data and the signals that matter to your team."
        >
            <template #actions>
                <template v-if="dashboard">
                    <Button v-if="!editing" variant="outline" @click="editing = true">
                        <Icon name="settings" :size="15" /> Edit dashboard
                    </Button>
                    <template v-else>
                        <Button variant="outline" @click="cancelEditing">Cancel</Button>
                        <Button @click="saveLayout"><Icon name="check" :size="15" /> Save layout</Button>
                    </template>
                </template>
                <Button v-else as-child>
                    <Link :href="route('connections.index')"><Icon name="plug" :size="15" /> Connect data</Link>
                </Button>
            </template>
        </PageHeader>

        <Card v-if="!dashboard" class="mt-4" data-tour="dashboard-empty">
            <CardContent class="p-0">
                <EmptyState
                    icon="database"
                    title="Your dashboard starts with your data"
                    description="Connect a source and ingest a dataset. Syntexis will read its schema and build a dashboard tailored to what your company tracks."
                >
                    <div class="flex flex-wrap justify-center gap-2">
                        <Button as-child><Link :href="route('connections.index')"><Icon name="plug" :size="15" /> Add a connection</Link></Button>
                        <Button variant="outline" as-child><Link :href="route('pipelines.index')">View pipelines</Link></Button>
                    </div>
                </EmptyState>
            </CardContent>
        </Card>

        <div v-else class="mt-4 space-y-4" data-tour="dashboard-body">
            <Card v-if="dashboard.status === 'draft'" class="border-accent/30 bg-accent/5">
                <CardContent class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-semibold">We generated a dashboard from your data — confirm or adjust.</p>
                        <p class="mt-1 text-xs text-muted-foreground">Review the widgets, make changes if needed, then confirm this dashboard for your team.</p>
                    </div>
                    <Button class="shrink-0" @click="confirmDashboard"><Icon name="check" :size="15" /> Confirm dashboard</Button>
                </CardContent>
            </Card>

            <Card v-if="proposals.length" class="border-accent/20">
                <CardHeader>
                    <CardTitle class="flex items-center gap-2 text-sm font-bold tracking-[-0.015em]">
                        <Icon name="sparkles" :size="15" class="text-accent" /> Suggested for you
                        <Badge variant="outline">{{ proposals.length }}</Badge>
                        <Button v-if="aiConfigured" class="ml-auto" size="sm" variant="outline" :disabled="curating" @click="requestSuggestions">
                            <Icon name="sparkles" :size="13" :class="curating ? 'animate-pulse' : ''" /> {{ curating ? 'Thinking…' : 'Suggest improvements' }}
                        </Button>
                    </CardTitle>
                </CardHeader>
                <CardContent class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                    <div v-for="proposal in proposals" :key="proposal.id" class="flex flex-col justify-between gap-3 rounded-md border border-border p-4 sm:flex-row sm:items-center">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold">{{ proposal.payload?.node?.meta?.title ?? proposal.payload?.title ?? 'Dashboard suggestion' }}</p>
                            <p class="mt-1 text-xs text-muted-foreground">{{ proposal.rationale }}</p>
                            <ProposalPreview class="mt-3" :proposal="proposal" />
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <Button size="sm" @click="acceptProposal(proposal.id)"><Icon name="check" :size="13" /> Add</Button>
                            <Button size="sm" variant="outline" @click="dismissProposal(proposal.id)">Dismiss</Button>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <div v-if="editing" class="flex items-center gap-2 rounded-md border border-border bg-muted/40 px-3 py-2 text-xs text-muted-foreground">
                <Icon name="move" :size="14" /> Reorder widgets with the arrow controls. Hidden widgets will not appear on the dashboard.
            </div>

            <div v-if="!proposals.length && aiConfigured" class="flex justify-end">
                <Button size="sm" variant="outline" :disabled="curating" @click="requestSuggestions">
                    <Icon name="sparkles" :size="13" :class="curating ? 'animate-pulse' : ''" /> {{ curating ? 'AI is reviewing your dashboard…' : 'Suggest improvements with AI' }}
                </Button>
            </div>

            <DashboardLayout :surface="dashboard.surface ?? null" />

            <Card v-if="!visibleWidgets.length">
                <CardContent class="p-0">
                    <EmptyState icon="layout-dashboard" title="Your dashboard is clear" description="Add widgets from your datasets or show hidden widgets to build a view that fits your team.">
                    </EmptyState>
                </CardContent>
            </Card>
        </div>
    </AppShell>
</template>
