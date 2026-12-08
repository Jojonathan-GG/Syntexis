<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppShell from '../Layouts/AppShell.vue';
import PageHeader from '../Components/Ui/PageHeader.vue';
import EmptyState from '../Components/Ui/EmptyState.vue';
import Icon from '../Components/Ui/Icon.vue';
import WidgetRenderer from '../Components/DashboardWidgets/WidgetRenderer.vue';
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
const addDialogOpen = ref(false);
const widgets = ref([]);
const newWidget = ref({ template: 'stat_card', title: '', dataset_id: null, field: '' });
const datasetTemplates = ['stat_card', 'line_chart', 'bar_chart', 'top_n_table', 'category_breakdown', 'freshness_indicator'];
const templates = [
    { key: 'stat_card', label: 'Metric card', dataset: true },
    { key: 'line_chart', label: 'Line chart', dataset: true },
    { key: 'bar_chart', label: 'Bar chart', dataset: true },
    { key: 'top_n_table', label: 'Top values table', dataset: true },
    { key: 'category_breakdown', label: 'Category breakdown', dataset: true },
    { key: 'freshness_indicator', label: 'Data freshness', dataset: true },
    { key: 'pipeline_stats', label: 'Pipeline health', dataset: false },
    { key: 'run_volume_chart', label: 'Run volume', dataset: false },
    { key: 'alerts_feed', label: 'Alerts', dataset: false },
    { key: 'activity_feed', label: 'Recent activity', dataset: false },
    { key: 'top_datasets', label: 'Top datasets', dataset: false },
];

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
const availableTemplates = computed(() => templates.filter((template) => template.dataset === datasetTemplates.includes(newWidget.value.template)));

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

function resetNewWidget() {
    newWidget.value = { template: 'stat_card', title: '', dataset_id: null, field: '' };
}

function addWidget() {
    const params = {};
    const template = newWidget.value.template;

    if (template === 'stat_card') {
        params.agg = newWidget.value.field ? 'sum' : 'count';
        if (newWidget.value.field) {
            params.field = newWidget.value.field;
        }
    } else if (template === 'line_chart' || template === 'bar_chart') {
        params.x = 'created_at';
        params.y = newWidget.value.field;
        params.agg = 'sum';
    } else if (template === 'top_n_table') {
        params.group_by = newWidget.value.field;
        params.agg = 'count';
        params.n = 10;
    } else if (template === 'category_breakdown') {
        params.field = newWidget.value.field;
        params.agg = 'count';
    }

    router.post(route('dashboard.widgets.store'), {
        template,
        title: newWidget.value.title || templates.find((item) => item.key === template)?.label || 'Widget',
        dataset_id: datasetTemplates.includes(template) ? newWidget.value.dataset_id : null,
        params,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            addDialogOpen.value = false;
            resetNewWidget();
        },
    });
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
                        <Button variant="outline" @click="addDialogOpen = true"><Icon name="plus" :size="15" /> Add widget</Button>
                        <Button @click="saveLayout"><Icon name="check" :size="15" /> Save layout</Button>
                    </template>
                </template>
                <Button v-else as-child>
                    <Link :href="route('connections.index')"><Icon name="plug" :size="15" /> Connect data</Link>
                </Button>
            </template>
        </PageHeader>

        <Card v-if="!dashboard" class="mt-4">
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

        <div v-else class="mt-4 space-y-4">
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

            <DashboardLayout :surface="dashboard.surface ?? null">
            <section v-if="overviewWidgets.length" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="(widget, index) in overviewWidgets" :key="widget.id" class="relative min-w-0">
                    <div v-if="editing" class="absolute left-2 top-2 z-20 flex gap-1">
                        <Button variant="outline" size="icon-sm" :disabled="index === 0" aria-label="Move widget up" @click="moveWidget(widget.id, -1)"><Icon name="arrow-up" :size="13" /></Button>
                        <Button variant="outline" size="icon-sm" :disabled="index === overviewWidgets.length - 1" aria-label="Move widget down" @click="moveWidget(widget.id, 1)"><Icon name="arrow-down" :size="13" /></Button>
                    </div>
                    <WidgetRenderer :widget="widget" :editing="editing" @remove="removeWidget" @toggle-hidden="toggleWidgetVisibility" />
                </div>
            </section>

            <section v-for="section in datasetSections" :key="section.id" class="space-y-3">
                <div class="flex items-center justify-between border-b border-border pb-2">
                    <h2 class="text-sm font-bold tracking-[-0.015em]">{{ section.name }}</h2>
                    <Link :href="route('datasets.show', section.id)" class="text-xs font-semibold text-accent hover:opacity-80">View dataset</Link>
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div v-for="(widget, index) in section.widgets" :key="widget.id" class="relative min-w-0">
                        <div v-if="editing" class="absolute left-2 top-2 z-20 flex gap-1">
                            <Button variant="outline" size="icon-sm" :disabled="index === 0" aria-label="Move widget up" @click="moveWidget(widget.id, -1)"><Icon name="arrow-up" :size="13" /></Button>
                            <Button variant="outline" size="icon-sm" :disabled="index === section.widgets.length - 1" aria-label="Move widget down" @click="moveWidget(widget.id, 1)"><Icon name="arrow-down" :size="13" /></Button>
                        </div>
                        <WidgetRenderer :widget="widget" :editing="editing" @remove="removeWidget" @toggle-hidden="toggleWidgetVisibility" />
                    </div>
                </div>
            </section>
            </DashboardLayout>

            <Card v-if="!visibleWidgets.length">
                <CardContent class="p-0">
                    <EmptyState icon="layout-dashboard" title="Your dashboard is clear" description="Add widgets from your datasets or show hidden widgets to build a view that fits your team.">
                        <Button @click="editing = true; addDialogOpen = true"><Icon name="plus" :size="15" /> Add widget</Button>
                    </EmptyState>
                </CardContent>
            </Card>
        </div>

        <Dialog v-model:open="addDialogOpen">
            <DialogContent class="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Add a dashboard widget</DialogTitle>
                    <DialogDescription>Choose a widget, then bind it to a dataset if needed.</DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 py-2">
                    <div class="grid gap-2">
                        <Label for="widget-template">Widget type</Label>
                        <Select id="widget-template" v-model="newWidget.template">
                            <SelectTrigger><SelectValue placeholder="Choose a widget" /></SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="template in templates" :key="template.key" :value="template.key">{{ template.label }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="widget-title">Title</Label>
                        <Input id="widget-title" v-model="newWidget.title" placeholder="Optional custom title" />
                    </div>
                    <template v-if="datasetTemplates.includes(newWidget.template)">
                        <div class="grid gap-2">
                            <Label for="widget-dataset">Dataset</Label>
                            <Select id="widget-dataset" v-model="newWidget.dataset_id">
                                <SelectTrigger><SelectValue placeholder="Choose a dataset" /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="dataset in datasets" :key="dataset.id" :value="dataset.id">{{ dataset.name }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div v-if="newWidget.template !== 'freshness_indicator'" class="grid gap-2">
                            <Label for="widget-field">Field</Label>
                            <Input id="widget-field" v-model="newWidget.field" placeholder="Column name (e.g. amount)" />
                        </div>
                    </template>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="addDialogOpen = false">Cancel</Button>
                    <Button :disabled="datasetTemplates.includes(newWidget.template) && !newWidget.dataset_id" @click="addWidget">Add widget</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppShell>
</template>
