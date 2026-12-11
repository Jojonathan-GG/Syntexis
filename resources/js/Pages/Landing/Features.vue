<script setup>
import { Head, Link } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';
import Icon from '@/Components/Ui/Icon.vue';
import FinalCta from '@/Components/Landing/FinalCta.vue';

defineProps({
    fromPrice: { type: Number, required: true },
});

/**
 * The surfaces the product actually has, in the order work moves through them.
 * Every line here describes something that ships today — if a surface changes,
 * this list changes with it.
 */
const capabilities = [
    {
        key: 'connections',
        step: '01',
        title: 'Connections',
        icon: 'plug',
        body: 'Eight source types: REST/JSON APIs, PostgreSQL, MySQL, CSV uploads, SFTP, inbound webhooks, Salesforce and Stripe. Schema is inferred on the way in, so nobody writes a mapping by hand.',
        fragment: {
            title: 'warehouse_prod',
            meta: 'PostgreSQL · 14 tables · live',
        },
    },
    {
        key: 'pipelines',
        step: '02',
        title: 'Pipelines',
        icon: 'workflow',
        body: 'Schedule a run over a connection and Syntexis keeps it current. Every run records what it pulled, what it dropped, and whether it failed — and you can run it by hand or pause it.',
        fragment: {
            title: 'nightly_sync',
            meta: '03:00',
            note: '42,109 rows · passed',
        },
    },
    {
        key: 'datasets',
        step: '03',
        title: 'Datasets',
        icon: 'layers',
        body: 'Records land canonically, with the schema inferred and every column profiled: type, range, nullability. That profile is what lets later steps reason about the data instead of guessing.',
        fragment: {
            title: 'orders',
            meta: '12 columns',
            rows: [
                { key: 'customer_id', value: 'text' },
                { key: 'total', value: 'numeric' },
                { key: 'created_at', value: 'timestamp' },
            ],
        },
    },
    {
        key: 'insights',
        step: '04',
        title: 'Insights',
        icon: 'sparkles',
        body: 'Metrics, anomaly alerts you can acknowledge, and a weekly digest by email. The alert arrives with the measure that moved and the rows behind it, not just a red dot.',
        fragment: {
            title: 'Churn rose 8% in the West',
            note: 'Found 14 minutes ago',
        },
    },
    {
        key: 'copilot',
        step: '05',
        title: 'Copilot',
        icon: 'command',
        body: 'Ask in plain language and get an answer built from your own workspace through read-only tools — streaming for a conversation, one-shot for a single question. It names which connections and datasets it read.',
        fragment: {
            title: 'Where did churn move last month?',
            note: 'Answered from orders + subscriptions',
        },
    },
    {
        key: 'dashboard',
        step: '06',
        title: 'Adaptive dashboard',
        icon: 'grid',
        body: 'The dashboard proposes widgets and an arrangement for the shape your data actually has. You accept, dismiss, or rearrange — and it revises when the data moves.',
        fragment: {
            title: '3 widgets proposed',
            note: 'Accept · Dismiss',
        },
    },
];
</script>

<template>
    <Head title="Features">
        <meta
            name="description"
            content="Everything between a source and an answer: connections, pipelines, datasets, insights, a copilot and an adaptive dashboard."
        />
    </Head>

    <LandingLayout>
        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
                <h1 class="max-w-3xl text-[34px] leading-[1.05] font-extrabold tracking-[-0.04em] sm:text-[46px]">
                    Everything between a source and an answer.
                </h1>
                <p class="mt-5 max-w-xl text-[15px] leading-relaxed text-muted-foreground">
                    Six surfaces, one sequence: connect a source, land the records, run the
                    pipeline, get told what changed. Each one does a job the others depend on.
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <a
                        :href="route('register')"
                        class="inline-flex h-10 items-center justify-center rounded-md bg-primary px-5 text-[13.5px] font-semibold text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        Start free
                    </a>
                    <Link
                        :href="route('integrations.index')"
                        class="inline-flex h-10 items-center justify-center rounded-md border border-border px-5 text-[13.5px] font-semibold transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        See every source
                    </Link>
                </div>
            </div>
        </section>

        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
                <ol class="divide-y divide-border border-y border-border">
                    <li
                        v-for="capability in capabilities"
                        :key="capability.key"
                        class="grid grid-cols-1 gap-6 py-8 lg:grid-cols-[minmax(0,1fr)_18rem] lg:items-start lg:gap-12"
                    >
                        <div class="min-w-0">
                            <div class="flex items-center gap-2.5">
                                <Icon :name="capability.icon" :size="14" class="text-accent" />
                                <span class="font-mono text-[12px] font-bold text-muted-foreground tabular-nums">
                                    {{ capability.step }}
                                </span>
                                <h2 class="text-[17px] font-bold tracking-[-0.02em]">{{ capability.title }}</h2>
                            </div>
                            <p class="mt-2.5 max-w-xl text-[13.5px] leading-relaxed text-muted-foreground">
                                {{ capability.body }}
                            </p>
                        </div>

                        <!-- The surface the capability produces, not an illustration of one. -->
                        <div class="rounded-[5px] border border-border bg-card px-3 py-3">
                            <div class="flex items-baseline justify-between gap-2">
                                <span class="truncate text-[11.5px] font-semibold">{{ capability.fragment.title }}</span>
                                <span
                                    v-if="capability.fragment.meta"
                                    class="shrink-0 font-mono text-[10.5px] text-muted-foreground"
                                >
                                    {{ capability.fragment.meta }}
                                </span>
                            </div>

                            <dl v-if="capability.fragment.rows" class="mt-2 space-y-1">
                                <div
                                    v-for="row in capability.fragment.rows"
                                    :key="row.key"
                                    class="flex items-baseline justify-between gap-2 font-mono text-[10.5px]"
                                >
                                    <dt class="truncate text-foreground">{{ row.key }}</dt>
                                    <dd class="shrink-0 text-muted-foreground">{{ row.value }}</dd>
                                </div>
                            </dl>

                            <p v-if="capability.fragment.note" class="mt-1.5 text-[10.5px] text-muted-foreground">
                                {{ capability.fragment.note }}
                            </p>
                        </div>
                    </li>
                </ol>

                <p class="mt-8 text-[13px] text-muted-foreground">
                    Need a source that is not on the list?
                    <Link :href="route('contact.show')" class="font-semibold text-accent hover:underline">
                        Tell us what you run
                    </Link>
                    — a REST/JSON connection covers most of them today.
                </p>
            </div>
        </section>

        <FinalCta :from-price="fromPrice" />
    </LandingLayout>
</template>
