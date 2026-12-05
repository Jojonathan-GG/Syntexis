<script setup>
import { Head } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';

defineProps({
    title: { type: String, required: true },
    updated: { type: String, required: true },
});
</script>

<template>
    <Head :title="title" />

    <LandingLayout>
        <section class="mx-auto w-full max-w-3xl px-5 py-16 sm:px-8 sm:py-20">
            <div class="mb-8 flex items-start gap-2.5 rounded-md border border-warning/40 bg-warning/[0.07] px-4 py-3">
                <p class="text-[13px] leading-relaxed">
                    <span class="font-semibold">Draft — pending review.</span>
                    This document is a template awaiting legal review and is not yet a binding
                    agreement.
                </p>
            </div>

            <h1 class="text-[30px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[36px]">
                {{ title }}
            </h1>
            <p class="mt-2 text-[12.5px] text-muted-foreground">Last updated {{ updated }}</p>

            <div class="legal mt-8">
                <slot />
            </div>
        </section>
    </LandingLayout>
</template>

<style scoped>
.legal :deep(h2) {
    margin-top: 2.25rem;
    font-size: 16px;
    font-weight: 700;
    letter-spacing: -0.015em;
}

.legal :deep(h2:first-child) {
    margin-top: 0;
}

.legal :deep(p) {
    margin-top: 0.75rem;
    font-size: 14px;
    line-height: 1.7;
    color: var(--muted-foreground);
}

.legal :deep(ul) {
    margin-top: 0.75rem;
    padding-left: 1.25rem;
    list-style: disc;
}

.legal :deep(li) {
    margin-top: 0.4rem;
    font-size: 14px;
    line-height: 1.7;
    color: var(--muted-foreground);
}

.legal :deep(strong) {
    color: var(--foreground);
    font-weight: 600;
}
</style>
