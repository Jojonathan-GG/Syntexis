<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Button } from '@/Components/Ui/button';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';
import { Card, CardContent } from '@/Components/Ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/Ui/select';

const props = defineProps({
    pipeline: { type: Object, required: true },
    connections: { type: Array, required: true },
    datasets: { type: Array, required: true },
    rows: { type: Number, default: 250 },
    mappingMode: { type: String, default: 'auto' },
    source: { type: Object, default: () => ({}) },
    mapping: { type: Object, default: () => ({}) },
    sourceFields: { type: Object, default: () => ({}) },
});

const form = useForm({
    name: props.pipeline.name,
    connection_id: props.pipeline.connection_id,
    dataset_id: props.pipeline.dataset_id ?? '__auto__',
    schedule: props.pipeline.schedule,
    status: props.pipeline.status,
    rows: props.rows,
    mapping_mode: props.mappingMode,
    source: { ...props.source },
    mapping: { ...props.mapping },
});

const connectionType = computed(() => props.connections.find((connection) => String(connection.id) === String(form.connection_id))?.type);
const availableSourceFields = computed(() => props.sourceFields?.[connectionType.value] ?? []);

const mappingRows = ref(
    Object.entries(props.mapping ?? {}).map(([canonical, source]) => ({ canonical, source }))
);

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

    form.put(route('pipelines.update', props.pipeline.id));
}
</script>

<template>
    <AppShell>
        <PageHeader eyebrow="Data pipelines" title="Edit pipeline" :subtitle="pipeline.name">
            <template #actions>
                <Button variant="outline" as-child>
                    <Link :href="route('pipelines.show', pipeline.id)">
                        <Icon name="x" :size="15" /> Cancel
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <form class="max-w-3xl" @submit.prevent="submit">
            <Card>
                <CardContent class="p-6">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="name">Pipeline name</Label>
                            <Input id="name" v-model="form.name" type="text" />
                            <p v-if="form.errors.name" class="mt-1 text-xs text-destructive">{{ form.errors.name }}</p>
                        </div>

                        <div>
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="connection">Source connection</Label>
                            <Select v-model="form.connection_id">
                                <SelectTrigger>
                                    <SelectValue placeholder="Select a connection" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="connection in connections" :key="connection.id" :value="String(connection.id)">{{ connection.name }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div>
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="dataset">Destination dataset</Label>
                            <Select v-model="form.dataset_id">
                                <SelectTrigger>
                                    <SelectValue placeholder="Auto-create" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__auto__">Auto-create</SelectItem>
                                    <SelectItem v-for="dataset in datasets" :key="dataset.id" :value="String(dataset.id)">{{ dataset.name }}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div>
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="schedule">Schedule</Label>
                            <Select v-model="form.schedule">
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
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="status">Status</Label>
                            <Select v-model="form.status">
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
                        </div>

                        <div>
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="mapping">Field mapping</Label>
                            <Select v-model="form.mapping_mode">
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
                            <Link :href="route('pipelines.show', pipeline.id)">Cancel</Link>
                        </Button>
                        <Button type="submit" :disabled="form.processing">
                            <Icon name="check" :size="16" /> Save changes
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppShell>
</template>
