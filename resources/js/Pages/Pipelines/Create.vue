<script setup>
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Button } from '@/Components/Ui/button';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/Ui/select';

const props = defineProps({
    connections: { type: Array, required: true },
    datasets: { type: Array, required: true },
    sourceFields: { type: Object, default: () => ({}) },
});

const form = useForm({
    name: '',
    connection_id: props.connections[0]?.id ?? '',
    dataset_id: '__auto__',
    schedule: 'manual',
    status: 'active',
    rows: 250,
    mapping_mode: 'auto',
    source: {},
    mapping: {},
});

const connectionType = computed(() => props.connections.find((connection) => String(connection.id) === String(form.connection_id))?.type);
const availableSourceFields = computed(() => props.sourceFields?.[connectionType.value] ?? []);

watch(
    connectionType,
    (type) => {
        form.source = Object.fromEntries((props.sourceFields?.[type] ?? []).map((field) => [field.key, '']));
    },
    { immediate: true }
);

const mappingRows = ref([]);

function addMappingRow() {
    mappingRows.value.push({ canonical: '', source: '' });
}

function removeMappingRow(index) {
    mappingRows.value.splice(index, 1);
}

function submit() {
    form.mapping = Object.fromEntries(
        mappingRows.value
            .filter((row) => row.canonical && row.source)
            .map((row) => [row.canonical, row.source])
    );

    form.dataset_id = form.dataset_id === '__auto__' ? '' : form.dataset_id;

    form.post(route('pipelines.store'));
}
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Data pipelines"
            title="New pipeline"
            subtitle="Define how source data is validated, mapped and loaded."
        >
            <template #actions>
                <Button variant="outline" as-child>
                    <Link :href="route('pipelines.index')">
                        <Icon name="x" :size="15" /> Cancel
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <form class="grid grid-cols-1 gap-4 lg:grid-cols-3" @submit.prevent="submit">
            <div class="space-y-4 lg:col-span-2">
                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Pipeline configuration</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2" data-tour="pipeline-name">
                                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="name">Pipeline name</Label>
                                <Input id="name" v-model="form.name" type="text" placeholder="e.g. ERP Orders Sync" />
                                <p v-if="form.errors.name" class="mt-1 text-xs text-destructive">{{ form.errors.name }}</p>
                            </div>

                            <div data-tour="pipeline-connection">
                                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="connection">Source connection</Label>
                                <Select v-model="form.connection_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select a connection" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="connection in connections"
                                            :key="connection.id"
                                            :value="String(connection.id)"
                                        >
                                            {{ connection.name }} ({{ connection.type }})
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p v-if="form.errors.connection_id" class="mt-1 text-xs text-destructive">{{ form.errors.connection_id }}</p>
                            </div>

                            <div>
                                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="dataset">Destination dataset</Label>
                                <Select v-model="form.dataset_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Auto-create from pipeline" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="__auto__">Auto-create from pipeline</SelectItem>
                                        <SelectItem v-for="dataset in datasets" :key="dataset.id" :value="String(dataset.id)">{{ dataset.name }}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div>
                                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="schedule">Schedule</Label>
                                <Select id="schedule" v-model="form.schedule">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select schedule" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="manual">Manual</SelectItem>
                                        <SelectItem value="hourly">Hourly</SelectItem>
                                        <SelectItem value="daily">Daily</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div>
                                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="status">Initial status</Label>
                                <Select id="status" v-model="form.status">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="active">Active</SelectItem>
                                        <SelectItem value="paused">Paused</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div>
                                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="rows">Rows per run</Label>
                                <Input id="rows" v-model.number="form.rows" type="number" min="1" max="2000" class="font-mono tabular-nums" />
                                <p v-if="form.errors.rows" class="mt-1 text-xs text-destructive">{{ form.errors.rows }}</p>
                            </div>

                            <div>
                                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="mapping">Field mapping</Label>
                                <Select id="mapping" v-model="form.mapping_mode">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select mapping mode" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="auto">Auto-detect</SelectItem>
                                        <SelectItem value="custom">Custom mapping</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div v-if="availableSourceFields.length" class="rounded-md border border-border p-4 sm:col-span-2">
                                <div class="mb-3 flex items-center justify-between">
                                    <h3 class="text-[11px] font-medium text-muted-foreground">Source</h3>
                                    <span class="text-[11px] text-muted-foreground">{{ connectionType }}</span>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div v-for="field in availableSourceFields" :key="field.key">
                                        <Label class="mb-2 block text-xs font-semibold text-muted-foreground" :for="`source-${field.key}`">{{ field.label }}</Label>
                                        <Input
                                            :id="`source-${field.key}`"
                                            v-model="form.source[field.key]"
                                            :type="field.type ?? 'text'"
                                            :placeholder="field.placeholder"
                                        />
                                        <p v-if="form.errors[`source.${field.key}`]" class="mt-1 text-xs text-destructive">
                                            {{ form.errors[`source.${field.key}`] }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div v-if="form.mapping_mode === 'custom'" class="sm:col-span-2">
                                <div class="mb-2 flex items-center justify-between">
                                    <span class="mb-2 block text-xs font-semibold text-muted-foreground mb-0">Custom field mapping</span>
                                    <Button type="button" variant="link" size="sm" class="h-auto p-0" @click="addMappingRow">Add mapping</Button>
                                </div>
                                <div v-for="(row, index) in mappingRows" :key="index" class="mb-2 flex gap-2">
                                    <Input v-model="row.canonical" type="text" placeholder="Canonical field" />
                                    <Input v-model="row.source" type="text" placeholder="Source key" />
                                    <Button type="button" variant="outline" @click="removeMappingRow(index)">Remove</Button>
                                </div>
                                <p v-if="!mappingRows.length" class="text-xs text-muted-foreground">No mappings yet. Records keep their source field names.</p>
                            </div>
                        </div>

                        <div class="mt-6 flex justify-end gap-2 border-t border-border pt-5">
                            <Button variant="outline" as-child>
                                <Link :href="route('pipelines.index')">Cancel</Link>
                            </Button>
                            <Button type="submit" :disabled="form.processing" data-tour="pipeline-submit">
                                <Icon name="check" :size="16" /> {{ form.processing ? 'Creating...' : 'Create pipeline' }}
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Pipeline flow</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div class="flex flex-wrap items-center gap-2">
                            <div v-for="(step, index) in [
                                { label: 'Extract', icon: 'plug', hint: 'Read source records' },
                                { label: 'Validate', icon: 'shield', hint: 'Check schema & types' },
                                { label: 'Map', icon: 'layers', hint: 'Map to canonical fields' },
                                { label: 'Load', icon: 'database', hint: 'Write to dataset' },
                            ]" :key="step.label" class="flex items-center gap-2">
                                <div class="rounded-md border border-border px-3 py-2.5 text-center">
                                    <Icon :name="step.icon" :size="16" class="mx-auto text-accent" />
                                    <p class="mt-1.5 text-xs font-semibold">{{ step.label }}</p>
                                    <p class="text-[10px] text-muted-foreground">{{ step.hint }}</p>
                                </div>
                                <Icon v-if="index < 3" name="chevron-right" :size="16" class="text-muted-foreground" />
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card class="h-fit">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Before you run</CardTitle>
                </CardHeader>
                <CardContent>
                    <ul class="space-y-3 text-xs text-muted-foreground">
                        <li class="flex gap-2"><Icon name="check" :size="14" class="mt-0.5 text-success" /> Connection must be healthy.</li>
                        <li class="flex gap-2"><Icon name="check" :size="14" class="mt-0.5 text-success" /> Runs are queued in the background.</li>
                        <li class="flex gap-2"><Icon name="check" :size="14" class="mt-0.5 text-success" /> Each run writes rows to the destination dataset.</li>
                        <li class="flex gap-2"><Icon name="check" :size="14" class="mt-0.5 text-success" /> Metrics refresh automatically after a run.</li>
                    </ul>
                    <div v-if="!connections.length" class="mt-5 rounded-md border border-warning/30 bg-warning/10 p-3 text-xs text-warning">
                        No active connections found. <Link :href="route('connections.create')" class="font-semibold underline">Create one first</Link>.
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppShell>
</template>
