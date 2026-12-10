<script setup>
import { Head } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';

defineProps({
    plans: { type: Array, required: true },
    fromPrice: { type: Number, required: true },
    trialDays: { type: Number, default: 30 },
    authUser: { type: Boolean, default: false },
    currentPlan: { type: String, default: null },
    trialActive: { type: Boolean, default: false },
    canManageBilling: { type: Boolean, default: false },
    subscribed: { type: Boolean, default: false },
});
</script>

<template>
    <Head title="Pricing" />

    <LandingLayout>
        <section class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-28">
            <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-muted-foreground">Pricing</p>
            <h1 class="mt-4 max-w-2xl text-[34px] leading-[1.05] font-extrabold tracking-[-0.04em] sm:text-[46px]">
                Priced per workspace, not per seat.
            </h1>
            <p class="mt-5 max-w-xl text-[15px] leading-relaxed text-muted-foreground">
                Every workspace starts with {{ trialDays }} days of Pro. No card, no catch.
            </p>
            <p class="mt-6 font-mono text-[12px] text-muted-foreground">
                {{ plans.length }} plans · from ${{ fromPrice }}/mo
            </p>
        </section>
    </LandingLayout>
</template>
