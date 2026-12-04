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
import { Card, CardContent } from '@/Components/Ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/Ui/select';

const props = defineProps({
    connection: { type: Object, required: true },
    catalog: { type: Array, required: true },
});

const form = useForm({
    name: props.connection.name,
    type: props.connection.type,
    status: props.connection.status,
    config: { ...(props.connection.config ?? {}) },
});

// Existing uploads show their name; row counts appear after a Replace.
const initialFile = computed(() => {
    const path = props.connection.config?.path;

    if (!path) {
        return null;
    }

    return {
        path,
        original_name: props.connection.config?.original_name ?? path.split('/').pop(),
        rows: null,
        columns: [],
    };
});

const definition = computed(() => props.catalog.find((item) => item.type === form.type));

watch(
    () => form.type,
    (type) => {
        const selected = props.catalog.find((item) => item.type === type);

        for (const field of selected?.fields ?? []) {
            if (form.config[field.key] === undefined) {
                form.config[field.key] = '';
            }
        }
    }
);

function submit() {
    form.put(route('connections.update', props.connection.id));
}
</script>

<template>
    <AppShell>
        <PageHeader eyebrow="Connectivity" title="Edit connection" :subtitle="connection.name">
            <template #actions>
                <Button variant="outline" as-child>
                    <Link :href="route('connections.index')"><Icon name="x" :size="15" /> Cancel</Link>
                </Button>
            </template>
        </PageHeader>

        <form class="max-w-3xl" @submit.prevent="submit">
            <Card>
                <CardContent class="p-6">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="name">Display name</Label>
                            <Input id="name" v-model="form.name" type="text" />
                            <p v-if="form.errors.name" class="mt-1 text-xs text-destructive">{{ form.errors.name }}</p>
                        </div>
                        <div>
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="type">Connector type</Label>
                            <Select id="type" v-model="form.type">
                                <SelectTrigger>
                                    <SelectValue placeholder="Select a connector" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem v-for="item in catalog" :key="item.type" :value="item.type">{{ item.label }}</SelectItem>
                                </SelectContent>
                            </Select>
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

                    <div v-if="definition" class="mt-6 grid gap-4 border-t border-border pt-5 sm:grid-cols-2">
                        <div v-for="field in definition.fields" :key="field.key">
                            <Label class="mb-2 block text-xs font-semibold text-muted-foreground" :for="`field-${field.key}`">{{ field.label }}</Label>
                            <FileDropzone
                                v-if="field.type === 'file'"
                                :id="`field-${field.key}`"
                                :model-value="form.config[field.key] ?? ''"
                                :initial="initialFile"
                                @update:model-value="(value) => (form.config[field.key] = value)"
                                @update:meta="(value) => (form.config.original_name = value?.original_name ?? '')"
                            />
                            <Input v-else :id="`field-${field.key}`" v-model="form.config[field.key]" :type="field.type" />
                            <p v-if="form.errors[`config.${field.key}`]" class="mt-1 text-xs text-destructive">
                                {{ form.errors[`config.${field.key}`] }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end gap-2 border-t border-border pt-5">
                        <Button variant="outline" as-child>
                            <Link :href="route('connections.index')">Cancel</Link>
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