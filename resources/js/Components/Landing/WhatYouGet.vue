<script setup>
import Icon from '@/Components/Ui/Icon.vue';

const features = [
    {
        title: 'An AI copilot that reads your data, not the internet',
        body: 'Ask a question in plain language. The copilot answers from your connections, pipelines, and metrics — and shows which ones it used.',
        icon: 'sparkles',
    },
    {
        title: 'A dashboard that rearranges itself',
        body: 'Instead of you choosing widgets, Syntexis proposes a layout for what your data actually looks like, and revises it as the data moves.',
        icon: 'grid',
    },
    {
        title: 'Alerts that say what broke, not just that it broke',
        body: 'Failed runs, anomalous metrics, and gaps in ingestion surface as named events with an owner and a fix, not a red dot.',
        icon: 'bell',
    },
];
</script>

<template>
    <section class="border-t border-border bg-secondary/40">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
            <h2 class="max-w-2xl text-[26px] leading-[1.15] font-extrabold tracking-[-0.03em] sm:text-[32px]">
                What you get once the data is flowing.
            </h2>

            <div class="mt-12 grid grid-cols-1 gap-5 md:grid-cols-3">
                <article
                    v-for="feature in features"
                    :key="feature.title"
                    class="flex flex-col rounded-md border border-border bg-card p-5"
                >
                    <span class="grid size-8 place-items-center rounded-[5px] bg-secondary text-accent">
                        <Icon :name="feature.icon" :size="16" />
                    </span>
                    <h3 class="mt-4 text-[15px] leading-snug font-bold tracking-[-0.015em]">
                        {{ feature.title }}
                    </h3>
                    <p class="mt-2 text-[13.5px] leading-relaxed text-muted-foreground">{{ feature.body }}</p>
                </article>
            </div>

            <!-- The copilot exchange, as the one real fragment in this section. -->
            <div class="mt-5 rounded-md border border-border bg-card p-5 sm:p-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:gap-6">
                    <div class="flex-1">
                        <p class="text-[11px] font-semibold text-muted-foreground">You asked</p>
                        <p class="mt-1.5 text-[14px] font-medium">
                            Which regions lost revenue last month, and by how much?
                        </p>
                    </div>
                    <div class="hidden h-12 w-px bg-border sm:block" aria-hidden="true" />
                    <div class="flex-1">
                        <p class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                            <Icon name="sparkles" :size="11" class="text-accent" />
                            Copilot
                        </p>
                        <p class="mt-1.5 text-[14px] leading-relaxed">
                            Two regions fell: <span class="font-semibold">West −8.2%</span> and
                            <span class="font-semibold">DACH −3.1%</span>. West tracks a billing failure on
                            Aug 11; DACH is seasonal.
                        </p>
                        <p class="mt-2.5 flex flex-wrap items-center gap-x-3 gap-y-1 font-mono text-[10.5px] text-muted-foreground">
                            <span>metrics.revenue</span>
                            <span aria-hidden="true">·</span>
                            <span>pipelines.stripe_sync</span>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
