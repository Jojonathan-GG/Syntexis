<script setup>
import { Head } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';
import FinalCta from '@/Components/Landing/FinalCta.vue';

defineProps({
    entries: { type: Array, required: true },
    fromPrice: { type: Number, required: true },
});

/**
 * Dates are ship dates, so they read as day-precision only, never as a timeline
 * padded to look older than the product is.
 */
const formatDate = (iso) =>
    new Date(`${iso}T00:00:00Z`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
</script>

<template>
    <Head title="Changelog">
        <meta name="description" content="What shipped in Syntexis, dated the day it landed." />
    </Head>

    <LandingLayout>
        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
                <h1 class="max-w-3xl text-[34px] leading-[1.05] font-extrabold tracking-[-0.04em] sm:text-[46px]">
                    What shipped.
                </h1>
                <p class="mt-5 max-w-xl text-[15px] leading-relaxed text-muted-foreground">
                    Every entry is dated the day the work landed. Nothing here is backfilled to make
                    the product look older than it is.
                </p>
            </div>
        </section>

        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
                <ol v-if="entries.length > 0" class="divide-y divide-border border-y border-border">
                    <li
                        v-for="entry in entries"
                        :key="entry.date + entry.title"
                        class="grid grid-cols-1 gap-3 py-7 sm:grid-cols-[9rem_minmax(0,1fr)] sm:gap-6"
                    >
                        <p class="font-mono text-[12px] leading-none text-muted-foreground tabular-nums sm:pt-0.5">
                            {{ formatDate(entry.date) }}
                        </p>

                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <h2 class="text-[16px] font-bold tracking-[-0.015em]">{{ entry.title }}</h2>
                                <span class="text-[11.5px] font-semibold text-accent">{{ entry.tag }}</span>
                            </div>

                            <p class="mt-2 max-w-xl text-[13.5px] leading-relaxed text-muted-foreground">
                                {{ entry.summary }}
                            </p>

                            <ul v-if="entry.items.length > 0" class="mt-3 space-y-1.5">
                                <li
                                    v-for="item in entry.items"
                                    :key="item"
                                    class="flex items-start gap-2 text-[13px] leading-relaxed text-muted-foreground"
                                >
                                    <span class="mt-2 size-1 shrink-0 rounded-full bg-border" aria-hidden="true" />
                                    <span>{{ item }}</span>
                                </li>
                            </ul>
                        </div>
                    </li>
                </ol>

                <p v-else class="border-y border-border py-8 text-[13.5px] text-muted-foreground">
                    Nothing has shipped since this page went up.
                </p>
            </div>
        </section>

        <FinalCta :from-price="fromPrice" />
    </LandingLayout>
</template>
