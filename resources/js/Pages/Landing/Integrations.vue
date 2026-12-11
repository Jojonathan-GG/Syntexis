<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';
import Icon from '@/Components/Ui/Icon.vue';
import FinalCta from '@/Components/Landing/FinalCta.vue';

const props = defineProps({
    connectors: { type: Array, required: true },
    fromPrice: { type: Number, required: true },
});

/**
 * Connectors grouped by the category the catalog gives them, in the order the
 * catalog lists them — never re-sorted here, so the page follows the app.
 */
const groups = computed(() => {
    const byCategory = new Map();

    for (const connector of props.connectors) {
        if (!byCategory.has(connector.category)) {
            byCategory.set(connector.category, []);
        }

        byCategory.get(connector.category).push(connector);
    }

    return [...byCategory].map(([category, connectors]) => ({ category, connectors }));
});
</script>

<template>
    <Head title="Integrations">
        <meta
            name="description"
            content="Connect REST/JSON APIs, PostgreSQL, MySQL, CSV uploads, SFTP, webhooks, Salesforce and Stripe. Schema is inferred on the way in."
        />
    </Head>

    <LandingLayout>
        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
                <h1 class="max-w-3xl text-[34px] leading-[1.05] font-extrabold tracking-[-0.04em] sm:text-[46px]">
                    Point it at what you already run.
                </h1>
                <p class="mt-5 max-w-xl text-[15px] leading-relaxed text-muted-foreground">
                    {{ connectors.length }} source types, and every one of them infers its schema on
                    the way in — so a new connection lands as readable records instead of a mapping
                    project.
                </p>
            </div>
        </section>

        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
                <div class="space-y-12">
                    <div v-for="group in groups" :key="group.category">
                        <div class="flex items-baseline gap-3">
                            <h2 class="text-[15px] font-bold tracking-[-0.015em]">{{ group.category }}</h2>
                            <span class="font-mono text-[11.5px] text-muted-foreground tabular-nums">
                                {{ group.connectors.length }}
                            </span>
                        </div>

                        <ul class="mt-4 divide-y divide-border border-y border-border">
                            <li
                                v-for="connector in group.connectors"
                                :key="connector.type"
                                class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 py-4 sm:grid-cols-[auto_minmax(0,10rem)_minmax(0,1fr)] sm:items-baseline sm:gap-x-6"
                            >
                                <Icon :name="connector.icon" :size="13" class="mt-0.5 text-muted-foreground sm:mt-0" />

                                <h3 class="text-[14px] font-semibold tracking-[-0.01em]">{{ connector.label }}</h3>

                                <p class="col-span-2 mt-1 text-[13px] leading-relaxed text-muted-foreground sm:col-span-1 sm:mt-0">
                                    {{ connector.description }}
                                </p>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="mt-12 flex flex-col gap-4 border-t border-border pt-6 sm:flex-row sm:items-center sm:justify-between">
                    <p class="max-w-xl text-[13.5px] leading-relaxed text-muted-foreground">
                        <span class="font-semibold text-foreground">Not on the list?</span>
                        A REST/JSON connection with a bearer token reaches most systems that do not
                        have a dedicated connector.
                    </p>
                    <Link
                        :href="route('contact.show')"
                        class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-border px-4 text-[13px] font-semibold transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        Tell us what you run
                    </Link>
                </div>
            </div>
        </section>

        <FinalCta :from-price="fromPrice" />
    </LandingLayout>
</template>
