<script setup>
import { Head } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';
import HeroPanel from '@/Components/Landing/HeroPanel.vue';
import StackOrbit from '@/Components/Landing/StackOrbit.vue';
import LogoCarousel from '@/Components/Landing/LogoCarousel.vue';
import HowItWorks from '@/Components/Landing/HowItWorks.vue';
import WhatYouGet from '@/Components/Landing/WhatYouGet.vue';
import PricingTiers from '@/Components/Landing/PricingTiers.vue';
import FinalCta from '@/Components/Landing/FinalCta.vue';

defineProps({
    plans: { type: Array, required: true },
    fromPrice: { type: Number, required: true },
});
</script>

<template>
    <Head title="Insights, not dashboards" />

    <LandingLayout>
        <HeroPanel :from-price="fromPrice" />
        <LogoCarousel />
        <StackOrbit />
        <HowItWorks />
        <WhatYouGet />
        <PricingTiers :plans="plans" />
        <FinalCta :from-price="fromPrice" />
    </LandingLayout>
</template>
