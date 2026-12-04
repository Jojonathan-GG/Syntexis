<script setup>
import { computed, ref } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
    modelValue: { type: String, default: '' },
    meta: { type: Object, default: null },
    initial: { type: Object, default: null },
    accept: { type: String, default: '.csv,.txt' },
    maxKb: { type: Number, default: 10240 },
});

const emit = defineEmits(['update:modelValue', 'update:meta']);

const state = ref(props.modelValue ? 'ready' : 'idle');
const dragging = ref(false);
const error = ref('');
const file = ref(props.initial ?? (props.meta ?? null));
const input = ref(null);

const isReady = computed(() => state.value === 'ready' && file.value !== null);

const sizeLabel = computed(() => {
    const bytes = file.value?.size;

    if (!bytes) {
        return '';
    }

    return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
});

const visibleColumns = computed(() => (file.value?.columns ?? []).slice(0, 8));
const hiddenColumnCount = computed(() => Math.max(0, (file.value?.columns ?? []).length - 8));

function browse() {
    if (state.value === 'uploading') {
        return;
    }

    input.value?.click();
}

function onPicked(event) {
    const picked = event.target.files?.[0];

    if (picked) {
        upload(picked);
    }

    event.target.value = '';
}

function onDrop(event) {
    dragging.value = false;
    const dropped = event.dataTransfer?.files?.[0];

    if (dropped) {
        upload(dropped);
    }
}

async function upload(candidate) {
    state.value = 'uploading';
    error.value = '';

    const body = new FormData();
    body.append('file', candidate);

    try {
        const xsrfToken = document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.split('=')[1];

        const response = await fetch(route('connections.uploads.store'), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                ...(xsrfToken ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrfToken) } : {}),
            },
            credentials: 'same-origin',
            body,
        });

        const payload = await response.json();

        if (!response.ok) {
            throw new Error(payload.message ?? 'That file could not be read.');
        }

        file.value = payload;
        state.value = 'ready';
        emit('update:modelValue', payload.path);
        emit('update:meta', payload);
    } catch (uploadError) {
        file.value = null;
        state.value = 'error';
        error.value = uploadError.message;
        emit('update:modelValue', '');
        emit('update:meta', null);
    }
}

function remove() {
    file.value = null;
    error.value = '';
    state.value = 'idle';
    emit('update:modelValue', '');
    emit('update:meta', null);
}
</script>

<template>
    <div>
        <input ref="input" type="file" class="sr-only" :accept="accept" @change="onPicked" />

        <!-- Idle / uploading -->
        <button
            v-if="!isReady"
            type="button"
            class="flex w-full flex-col items-center justify-center gap-2 rounded-md border border-dashed px-4 py-8 text-center transition focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            :class="dragging ? 'border-accent bg-accent/5' : 'border-border hover:border-accent/60'"
            :disabled="state === 'uploading'"
            aria-describedby="dropzone-hint"
            @click="browse"
            @dragover.prevent="dragging = true"
            @dragenter.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <Icon name="file" :size="20" :class="state === 'uploading' ? 'text-muted-foreground' : 'text-accent'" />
            <span class="text-sm font-semibold">
                {{ state === 'uploading' ? 'Reading file…' : dragging ? 'Drop to upload' : 'Drop a CSV here or browse' }}
            </span>
            <span id="dropzone-hint" class="text-[11px] text-muted-foreground">
                CSV or TXT, up to {{ Math.round(maxKb / 1024) }} MB
            </span>
        </button>

        <!-- Ready -->
        <div v-else class="rounded-md border border-border p-4">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-success/10 text-success">
                    <Icon name="check" :size="16" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold">{{ file.original_name }}</p>
                    <p class="text-[11px] text-muted-foreground">
                        {{ file.rows?.toLocaleString() }} rows
                        <template v-if="sizeLabel"> · {{ sizeLabel }}</template>
                    </p>
                </div>
                <div class="flex shrink-0 gap-1">
                    <button type="button" class="rounded-md px-2 py-1 text-xs font-semibold text-accent hover:bg-muted" @click="browse">
                        Replace
                    </button>
                    <button type="button" class="rounded-md px-2 py-1 text-xs font-semibold text-destructive hover:bg-muted" @click="remove">
                        Remove
                    </button>
                </div>
            </div>

            <div v-if="visibleColumns.length" class="mt-3 flex flex-wrap items-center gap-1">
                <span
                    v-for="column in visibleColumns"
                    :key="column"
                    class="rounded-sm bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground"
                >
                    {{ column }}
                </span>
                <span v-if="hiddenColumnCount" class="text-[10px] text-muted-foreground">+{{ hiddenColumnCount }} more</span>
            </div>
        </div>

        <!-- Error -->
        <p v-if="state === 'error'" role="alert" class="mt-2 text-xs text-destructive">
            {{ error }}
        </p>
    </div>
</template>
