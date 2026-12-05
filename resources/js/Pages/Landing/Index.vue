<script setup>
import { Head, Link } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';
import HeroNumberField from '@/Components/Landing/HeroNumberField.vue';
import HowItWorks from '@/Components/Landing/HowItWorks.vue';
import WhatYouGet from '@/Components/Landing/WhatYouGet.vue';
import PricingTiers from '@/Components/Landing/PricingTiers.vue';
import FinalCta from '@/Components/Landing/FinalCta.vue';
import Icon from '@/Components/Ui/Icon.vue';

defineProps({
    plans: { type: Array, required: true },
});
</script>

<template>
    <Head title="Insights, not dashboards" />

    <LandingLayout>
        <!-- Hero: the headline carries the promise, the number field carries the proof. -->
        <section class="relative overflow-hidden">
            <div class="mx-auto grid w-full max-w-6xl grid-cols-1 items-center gap-12 px-5 py-16 sm:px-8 sm:py-20 lg:grid-cols-[minmax(0,1fr)_auto] lg:gap-16 lg:py-24">
                <div class="max-w-xl">
                    <h1 class="text-[38px] leading-[1.04] font-extrabold tracking-[-0.045em] sm:text-[52px] lg:text-[58px]">
                        Insights,
                        <br class="hidden sm:block" />
                        not dashboards.
                    </h1>

                    <p class="mt-5 max-w-lg text-[15.5px] leading-relaxed text-muted-foreground">
                        Syntexis connects your data sources, runs your pipelines, and surfaces what
                        matters — automatically.
                    </p>

                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <a
                            :href="route('register')"
                            class="inline-flex h-11 items-center justify-center rounded-md bg-primary px-6 text-[14.5px] font-semibold text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                        >
                            Start free
                        </a>
                        <Link
                            :href="route('contact.show')"
                            class="inline-flex h-11 items-center justify-center gap-2 rounded-md border border-border px-6 text-[14.5px] font-semibold transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                        >
                            Talk to us
                            <Icon name="chevron-right" :size="14" class="text-muted-foreground" />
                        </Link>
                    </div>

                    <p class="mt-4 text-[12.5px] text-muted-foreground">
                        Free forever, no card. Paid plans from $19/mo.
                    </p>
                </div>

                <div class="relative lg:justify-self-end">
                    <HeroNumberField />
                </div>
            </div>
        </section>

        <HowItWorks />
        <WhatYouGet />
        <PricingTiers :plans="plans" />
        <FinalCta />
    </LandingLayout>
</template>
