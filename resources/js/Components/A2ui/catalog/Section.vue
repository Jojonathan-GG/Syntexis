<script setup>
defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <section class="min-w-0 space-y-4">
        <h2 class="text-[11px] font-semibold uppercase tracking-[0.08em] text-muted-foreground">
            {{ node.props.title }}
        </h2>
        <div class="grid min-w-0 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <slot />
        </div>
    </section>
</template>
