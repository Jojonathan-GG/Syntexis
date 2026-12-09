<script setup>
import { computed, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import Icon from '../../Components/Ui/Icon.vue';
import FileDropzone from '../../Components/Ui/FileDropzone.vue';
import { Button } from '@/Components/Ui/button';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectLabel,
    SelectTrigger,
    SelectValue,
} from '@/Components/Ui/select';

const props = defineProps({
    catalog: { type: Array, required: true },
});

const form = useForm({
    name: '',
    type: 'rest_api',
    status: 'active',
    config: {},
});

const definition = computed(() => props.catalog.find((item) => item.type === form.type));

const groupedCatalog = computed(() =>
    props.catalog.reduce((groups, item) => {
        groups[item.category] = groups[item.category] || [];
        groups[item.category].push(item);

        return groups;
    }, {})
);

watch(
    () => form.type,
    (type) => {
        const selected = props.catalog.find((item) => item.type === type);
        form.config = Object.fromEntries((selected?.fields ?? []).map((field) => [field.key, '']));
    },
    { immediate: true }
);

function submit() {
    form.post(route('connections.store'));
}
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Connectivity"
            title="New connection"
            subtitle="Register an external system that pipelines can read from."
        >
            <template #actions>
                <Button variant="outline" as-child>
                    <Link :href="route('connections.index')">
                        <Icon name="x" :size="15" /> Cancel
                    </Link>
                </Button>
            </template>
        </PageHeader>

        <form class="grid grid-cols-1 gap-4 lg:grid-cols-3" @submit.prevent="submit">
            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Connection details</CardTitle>
                </CardHeader>
                <CardContent>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2" data-tour="connection-name">
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="name">Display name</Label>
                            <Input id="name" v-model="form.name" type="text" placeholder="e.g. ERP Core (PostgreSQL)" />
                            <p v-if="form.errors.name" class="mt-1 text-xs text-destructive">{{ form.errors.name }}</p>
                        </div>

                        <div data-tour="connection-type">
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="type">Connector type</Label>
                            <Select id="type" v-model="form.type">
                                <SelectTrigger>
                                    <SelectValue placeholder="Select a connector" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup v-for="(items, category) in groupedCatalog" :key="category">
                                        <SelectLabel>{{ category }}</SelectLabel>
                                        <SelectItem v-for="item in items" :key="item.type" :value="item.type">{{ item.label }}</SelectItem>
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                            <p v-if="form.errors.type" class="mt-1 text-xs text-destructive">{{ form.errors.type }}</p>
                        </div>

                        <div>
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="status">Status</Label>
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
                    </div>

                    <div v-if="definition" class="mt-6 border-t border-border pt-5">
                        <div class="mb-4 flex items-center gap-3">
                            <span class="flex h-9 w-9 items-center justify-center rounded-md bg-accent/10 text-accent">
                                <Icon :name="definition.icon" :size="17" />
                            </span>
                            <div>
                                <h3 class="text-sm font-bold tracking-[-0.015em]">{{ definition.label }}</h3>
                                <p class="text-xs text-muted-foreground">{{ definition.description }}</p>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div v-for="field in definition.fields" :key="field.key" :data-tour="field.type === 'file' ? 'connection-file' : null">
                                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" :for="`field-${field.key}`">{{ field.label }}</Label>
                                <FileDropzone
                                    v-if="field.type === 'file'"
                                    :id="`field-${field.key}`"
                                    :model-value="form.config[field.key] ?? ''"
                                    @update:model-value="(value) => (form.config[field.key] = value)"
                                    @update:meta="(value) => (form.config.original_name = value?.original_name ?? '')"
                                />
                                <Input
                                    v-else
                                    :id="`field-${field.key}`"
                                    v-model="form.config[field.key]"
                                    :type="field.type"
                                    :placeholder="field.placeholder"
                                />
                                <p v-if="form.errors[`config.${field.key}`]" class="mt-1 text-xs text-destructive">
                                    {{ form.errors[`config.${field.key}`] }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end gap-2 border-t border-border pt-5">
                        <Button variant="outline" as-child>
                            <Link :href="route('connections.index')">Cancel</Link>
                        </Button>
                        <Button type="submit" :disabled="form.processing" data-tour="connection-submit">
                            <Icon name="check" :size="16" /> {{ form.processing ? 'Saving...' : 'Create connection' }}
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <Card class="h-fit">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">How it works</CardTitle>
                </CardHeader>
                <CardContent>
                    <ol class="space-y-4 text-xs text-muted-foreground">
                        <li class="flex gap-3">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-accent/10 text-[10px] font-bold text-accent">1</span>
                            Register credentials or endpoints here. Secrets are stored encrypted.
                        </li>
                        <li class="flex gap-3">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-accent/10 text-[10px] font-bold text-accent">2</span>
                            Build a pipeline that reads from this source.
                        </li>
                        <li class="flex gap-3">
                            <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-accent/10 text-[10px] font-bold text-accent">3</span>
                            Data lands in a canonical dataset and powers your insights.
                        </li>
                    </ol>
                </CardContent>
            </Card>
        </form>
    </AppShell>
</template>