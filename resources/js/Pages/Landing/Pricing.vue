<script setup>
import { Head } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';
import Icon from '@/Components/Ui/Icon.vue';
import PlanCard from '@/Components/Pricing/PlanCard.vue';
import LimitsTable from '@/Components/Pricing/LimitsTable.vue';
import TrialTimeline from '@/Components/Pricing/TrialTimeline.vue';
import FaqAccordion from '@/Components/Pricing/FaqAccordion.vue';
import FinalCta from '@/Components/Landing/FinalCta.vue';
import { useReveal } from '@/lib/motion';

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

const { el: heroEl, revealed: heroRevealed } = useReveal();
</script>

<template>
    <Head title="Pricing" />

    <LandingLayout>
        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-28">
                <div
                    ref="heroEl"
                    class="reveal"
                    :class="{ 'is-revealed': heroRevealed }"
                >
                    <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-muted-foreground">Pricing</p>
                    <h1 class="mt-4 max-w-2xl text-[34px] leading-[1.05] font-extrabold tracking-[-0.04em] sm:text-[46px]">
                        Priced per workspace, not per seat.
                    </h1>
                    <p class="mt-5 max-w-xl text-[15px] leading-relaxed text-muted-foreground">
                        Every workspace starts with {{ trialDays }} days of Pro. No card, no catch - see
                        what the product does with your real data before you pay anything.
                    </p>
                    <p class="mt-6 inline-flex items-center gap-2 rounded-[4px] border border-border px-2.5 py-1.5">
                        <Icon name="check" :size="12" class="text-success" />
                        <span class="text-[12px] font-semibold">{{ trialDays }} days of Pro · No card required</span>
                    </p>
                    <p class="mt-3 text-[12.5px] text-muted-foreground">
                        Free forever, no card. Paid plans from ${{ fromPrice }}/month.
                    </p>
                </div>

                <div
                    class="mt-12 grid grid-cols-1 gap-px overflow-hidden rounded-md border border-border bg-border sm:grid-cols-2 lg:grid-cols-4"
                >
                    <PlanCard
                        v-for="(plan, index) in plans"
                        :key="plan.key"
                        :plan="plan"
                        :featured="plan.key === 'pro'"
                        :current="currentPlan === plan.key"
                        :trial-active="trialActive"
                        :auth-user="authUser"
                        :subscribed="subscribed"
                        :can-manage-billing="canManageBilling"
                        :trial-days="trialDays"
                        :style="{ '--reveal-delay': `${index * 70}ms` }"
                    />
                </div>
            </div>
        </section>

        <TrialTimeline :trial-days="trialDays" :pro-limits="plans.find((plan) => plan.key === 'pro').limits" />

        <LimitsTable :plans="plans" />

        <FaqAccordion :trial-days="trialDays" />

        <FinalCta :from-price="fromPrice" />
    </LandingLayout>
</template>
