<script setup>
import { reactive, watch } from 'vue';
import { toast } from 'vue-sonner';
import { applyPatch } from './dataModel';
import SurfaceView from './SurfaceView.vue';

const props = defineProps({
    surface: { type: Object, required: true },
});

const emit = defineEmits(['invoke']);

// The data model is the renderer's own state: actions patch it in place
// rather than forcing an Inertia visit.
const model = reactive({ ...(props.surface.data ?? {}) });

watch(
    () => props.surface.data,
    (next) => {
        Object.keys(model).forEach((key) => {
            delete model[key];
        });
        Object.assign(model, next ?? {});
    },
);

function actionUrl(name) {
    if (typeof route === 'function') {
        return route('dashboard.actions.invoke', name);
    }

    return `/dashboard/actions/${encodeURIComponent(name)}`;
}

function xsrfToken() {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function handleInvoke(event) {
    emit('invoke', event);

    const name = event?.function;
    const target = event?.target;

    if (!name || target === undefined || target === null) {
        return;
    }

    try {
        const response = await fetch(actionUrl(name), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ target }),
        });

        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            reportFailure(payload?.message);

            return;
        }

        if (payload?.patch) {
            applyPatch(model, payload.patch);
        }
    } catch {
        reportFailure();
    }
}

function reportFailure(message) {
    try {
        toast.error(message || 'That action could not be completed.');
    } catch {
        // A missing toast host must not break the surface.
    }
}

defineExpose({ model });
</script>

<template>
    <SurfaceView
        :tree="surface.tree"
        :data="model"
        :bindings="surface.bindings ?? {}"
        @invoke="handleInvoke"
    />
</template>
