<script setup>
import { computed } from 'vue';
import { useReveal } from '@/lib/motion';

const props = defineProps({
    trialDays: { type: Number, default: 30 },
    proLimits: { type: Object, required: true },
});

function format(value) {
    return value === null || value === undefined ? 'Unlimited' : new Intl.NumberFormat('en-US').format(value);
}

const steps = computed(() => [
    {
        tag: 'Day 0',
        title: 'Pro, on the house',
        body: `The full Pro limits: ${format(props.proLimits.connections)} connections, ${format(props.proLimits.pipelines)} pipelines, ${format(props.proLimits.records)} records and ${format(props.proLimits.runs_per_month)} runs a month.`,
    },
    {
        tag: `Day ${props.trialDays}`,
        title: 'You choose',
        body: 'Subscribe to keep Pro, or continue on Free. Nothing is charged unless you subscribe.',
    },
    {
        tag: 'After',
        title: 'Free keeps your data',
        body: "Existing connections, pipelines and records stay. You just can't add beyond Free limits, and runs pause once you pass the monthly cap.",
    },
]);

const { el, revealed } = useReveal();
</script>

<template>
    <section class="border-b border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
            <div
                ref="el"
                class="reveal"
                :class="{ 'is-revealed': revealed }"
            >
                <h2 class="text-[24px] leading-[1.1] font-extrabold tracking-[-0.03em] sm:text-[30px]">
                    How the trial works
                </h2>
                <p class="mt-3 max-w-xl text-[14px] leading-relaxed text-muted-foreground">
                    {{ trialDays }} days of the real thing - not a locked-down demo.
                </p>

                <ol class="relative mt-10 grid grid-cols-1 gap-10 sm:grid-cols-3 sm:gap-8">
                    <div
                        class="absolute top-[7px] right-0 left-0 hidden h-px origin-left bg-border transition-transform duration-700 sm:block"
                        :class="revealed ? 'scale-x-100' : 'scale-x-0'"
                        aria-hidden="true"
                    />
                    <li
                        v-for="(step, index) in steps"
                        :key="step.title"
                        class="relative"
                        :style="{ '--reveal-delay': `${index * 120}ms` }"
                    >
                        <span
                            class="relative z-10 block size-[15px] rounded-full border-2 border-accent transition-colors duration-500"
                            :class="revealed ? 'bg-accent' : 'bg-background'"
                            aria-hidden="true"
                        />
                        <p class="mt-4 font-mono text-[11px] font-semibold uppercase tracking-widest text-accent">
                            {{ step.tag }}
                        </p>
                        <h3 class="mt-1.5 text-[15px] font-bold tracking-[-0.01em]">{{ step.title }}</h3>
                        <p class="mt-2 max-w-xs text-[13px] leading-relaxed text-muted-foreground">
                            {{ step.body }}
                        </p>
                    </li>
                </ol>
            </div>
        </div>
    </section>
</template>
