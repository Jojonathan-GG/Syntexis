<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
});
</script>

<template>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p v-if="eyebrow" class="mb-1 text-[10px] font-bold uppercase tracking-[0.16em] text-accent">
                {{ eyebrow }}
            </p>
            <h1 class="text-2xl font-extrabold leading-tight tracking-[-0.03em] text-foreground">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1 text-sm text-muted-foreground">{{ subtitle }}</p>
        </div>
        <div class="flex items-center gap-2">
            <slot name="actions" />
        </div>
    </div>
</template>