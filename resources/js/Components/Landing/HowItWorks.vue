<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';

const steps = [
    {
        step: '01',
        title: 'Connect',
        body: 'Point Syntexis at the systems you already run. Schema is inferred on the way in, so nobody has to write a mapping by hand.',
        icon: 'plug',
    },
    {
        step: '02',
        title: 'Pipeline',
        body: 'Schedule the runs that keep it current. Every run records what it pulled, what it dropped, and whether it failed.',
        icon: 'workflow',
    },
    {
        step: '03',
        title: 'Insight',
        body: 'Syntexis reads the shape of the data and tells you what changed and what it means — unprompted.',
        icon: 'sparkles',
    },
];
</script>

<template>
    <section id="how" class="border-b border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-28">
            <div class="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)] lg:gap-16">
                <div>
                    <h2 class="text-[28px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[34px]">
                        Three steps between your data and an answer.
                    </h2>
                    <p class="mt-4 text-[14.5px] leading-relaxed text-muted-foreground">
                        The same three words you see in the product, in the same order — because it
                        really is that sequence, not a marketing diagram of one.
                    </p>
                </div>

                <!-- One surface, divided by rules: a sequence, not three competing boxes. -->
                <ol class="divide-y divide-border border-y border-border">
                    <li
                        v-for="step in steps"
                        :key="step.step"
                        class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-5 py-6 sm:grid-cols-[auto_minmax(0,1fr)_13rem] sm:items-center sm:gap-x-6"
                    >
                        <span class="font-mono text-[13px] leading-none font-bold text-accent tabular-nums">
                            {{ step.step }}
                        </span>

                        <div class="min-w-0">
                            <h3 class="text-[16px] font-bold tracking-[-0.015em]">{{ step.title }}</h3>
                            <p class="mt-1.5 max-w-md text-[13.5px] leading-relaxed text-muted-foreground">
                                {{ step.body }}
                            </p>
                        </div>

                        <!-- Real fragment: the surface each step produces. -->
                        <div class="col-span-2 mt-4 sm:col-span-1 sm:mt-0">
                            <div v-if="step.step === '01'" class="rounded-[5px] border border-border bg-card px-3 py-2.5">
                                <div class="flex items-center gap-2">
                                    <Icon name="database" :size="12" class="text-muted-foreground" />
                                    <span class="truncate font-mono text-[11px] font-semibold">warehouse_prod</span>
                                </div>
                                <p class="mt-1 text-[10.5px] text-muted-foreground">PostgreSQL · 14 tables · live</p>
                            </div>

                            <div v-else-if="step.step === '02'" class="rounded-[5px] border border-border bg-card px-3 py-2.5">
                                <div class="flex items-baseline justify-between gap-2">
                                    <span class="truncate font-mono text-[11px] font-semibold">nightly_sync</span>
                                    <span class="shrink-0 font-mono text-[10.5px] text-muted-foreground">03:00</span>
                                </div>
                                <p class="mt-1 text-[10.5px] text-muted-foreground">42,109 rows · passed</p>
                            </div>

                            <div v-else class="rounded-[5px] border border-border bg-card px-3 py-2.5">
                                <p class="text-[11px] leading-snug font-semibold">Churn rose 8% in the West</p>
                                <p class="mt-1 text-[10.5px] text-muted-foreground">Found 14 minutes ago</p>
                            </div>
                        </div>
                    </li>
                </ol>

                <p class="mt-6 text-[13px] text-muted-foreground">
                    Want the detail behind each step?
                    <Link
                        :href="route('features.index')"
                        class="font-semibold text-accent hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        See what each one produces
                    </Link>
                </p>
            </div>
        </div>
    </section>
</template>
