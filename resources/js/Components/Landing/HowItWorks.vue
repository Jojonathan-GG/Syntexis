<script setup>
import Icon from '@/Components/Ui/Icon.vue';

const steps = [
    {
        number: '01',
        title: 'Connect',
        body: 'Point Syntexis at the systems you already run — Postgres, Stripe, Salesforce, a CSV on someone’s desktop. Schema is inferred on the way in.',
        icon: 'plug',
    },
    {
        number: '02',
        title: 'Pipeline',
        body: 'Schedule the runs that keep the data current. Every run records what it pulled, what it dropped, and whether it failed.',
        icon: 'workflow',
    },
    {
        number: '03',
        title: 'Insight',
        body: 'Syntexis reads the shape of that data and tells you what changed and what it means — before you think to look.',
        icon: 'sparkles',
    },
];
</script>

<template>
    <section id="how" class="border-t border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
            <div class="max-w-2xl">
                <h2 class="text-[26px] leading-[1.15] font-extrabold tracking-[-0.03em] sm:text-[32px]">
                    Three steps between your data and an answer.
                </h2>
                <p class="mt-3 max-w-xl text-[14.5px] leading-relaxed text-muted-foreground">
                    The same three words you’ll see in the product, in the same order.
                </p>
            </div>

            <ol class="mt-12 grid grid-cols-1 gap-x-8 gap-y-10 md:grid-cols-3">
                <li v-for="step in steps" :key="step.number" class="relative flex flex-col">
                    <div class="flex items-center gap-3">
                        <span class="font-mono text-[12px] font-bold text-accent">{{ step.number }}</span>
                        <span class="h-px flex-1 bg-border" aria-hidden="true" />
                        <Icon :name="step.icon" :size="16" class="text-muted-foreground" />
                    </div>

                    <h3 class="mt-4 text-[17px] font-bold tracking-[-0.015em]">{{ step.title }}</h3>
                    <p class="mt-2 text-[13.5px] leading-relaxed text-muted-foreground">{{ step.body }}</p>

                    <!-- Real UI fragment: each step shows the surface it produces. -->
                    <div class="mt-5 rounded-md border border-border bg-card p-3">
                        <template v-if="step.number === '01'">
                            <div class="flex items-center gap-2.5">
                                <span class="grid size-6 shrink-0 place-items-center rounded-[4px] bg-secondary text-muted-foreground">
                                    <Icon name="database" :size="12" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-mono text-[11px] font-semibold">warehouse_prod</p>
                                    <p class="text-[10.5px] text-muted-foreground">PostgreSQL · 14 tables</p>
                                </div>
                                <span class="inline-flex items-center gap-1 rounded-[4px] bg-success/12 px-1.5 py-0.5 text-[10px] font-semibold text-success">
                                    <span class="size-1 rounded-full bg-success" aria-hidden="true" />
                                    Live
                                </span>
                            </div>
                        </template>

                        <template v-else-if="step.number === '02'">
                            <div class="flex items-center justify-between gap-2">
                                <p class="font-mono text-[11px] font-semibold">nightly_sync</p>
                                <span class="text-[10.5px] font-medium text-muted-foreground">03:00</span>
                            </div>
                            <div class="mt-2.5 space-y-1.5">
                                <div class="flex items-center gap-1.5 text-[10.5px] text-muted-foreground">
                                    <Icon name="check" :size="10" class="text-success" />
                                    <span>Aug 12 · 42,109 rows</span>
                                </div>
                                <div class="flex items-center gap-1.5 text-[10.5px] text-muted-foreground">
                                    <Icon name="check" :size="10" class="text-success" />
                                    <span>Aug 11 · 41,880 rows</span>
                                </div>
                            </div>
                        </template>

                        <template v-else>
                            <div class="flex items-start gap-2">
                                <span class="mt-1 size-1.5 shrink-0 rounded-full bg-accent" aria-hidden="true" />
                                <div>
                                    <p class="text-[11.5px] leading-snug font-semibold">Churn rose 8% in the West</p>
                                    <p class="mt-0.5 text-[10.5px] text-muted-foreground">Detected 14 minutes ago</p>
                                </div>
                            </div>
                        </template>
                    </div>
                </li>
            </ol>
        </div>
    </section>
</template>
