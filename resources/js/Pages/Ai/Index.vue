<script setup>
import AppShell from '../../Layouts/AppShell.vue';

defineProps({
    configured: { type: Boolean, default: false },
});
</script>

<template>
    <AppShell>
        <div class="mx-auto max-w-3xl py-10">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">AI Copilot</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ configured ? 'Copilot is ready.' : 'AI is not configured yet. Ask an admin to set it up in the Admin console.' }}
            </p>
        </div>
    </AppShell>
</template>
