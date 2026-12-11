<script setup>
import { Head, Link } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';

/**
 * Three moves, in the order they happened: the problem we kept hitting, the bet
 * that followed, and the build decisions the bet forced. No dates, no names, no
 * places — the only identity fact here is that we are a small group of students.
 */
const moves = [
    {
        step: '01',
        title: 'A dashboard tells you where to look',
        body: 'Not what happened. You open it, scan the panels, and do the noticing yourself — and noticing is the one part of the job that cannot be scheduled or delegated. It is also the part that gets skipped on a busy week.',
    },
    {
        step: '02',
        title: 'So the product should do the noticing',
        body: 'Syntexis reads the shape of your data and says what changed, in a sentence, before you think to ask. It names the measure that moved and the rows behind it, so the claim can be checked instead of trusted.',
    },
    {
        step: '03',
        title: 'And that decided how it had to be built',
        body: 'Schema inference, because a person writing column mappings by hand will not connect a second source. Read-only copilot tools, because an answer built from your own workspace should not be able to change it. Insights with an owner, because an alert nobody owns is a red dot.',
    },
];
</script>

<template>
    <Head title="About">
        <meta
            name="description"
            content="Why Syntexis exists: a small group of students building a product that tells you what changed instead of handing you another dashboard."
        />
    </Head>

    <LandingLayout>
        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
                <h1 class="max-w-3xl text-[34px] leading-[1.05] font-extrabold tracking-[-0.04em] sm:text-[46px]">
                    Built because a dashboard is not an answer.
                </h1>
                <p class="mt-5 max-w-xl text-[15px] leading-relaxed text-muted-foreground">
                    Syntexis started from a small irritation that would not go away: the tools built
                    to explain our data still left the actual explaining to us.
                </p>
            </div>
        </section>

        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
                <ol class="divide-y divide-border border-y border-border">
                    <li
                        v-for="move in moves"
                        :key="move.step"
                        class="grid grid-cols-1 gap-3 py-7 sm:grid-cols-[auto_minmax(0,1fr)] sm:gap-x-6 lg:grid-cols-[auto_minmax(0,18rem)_minmax(0,1fr)]"
                    >
                        <span class="font-mono text-[13px] leading-none font-bold text-accent tabular-nums">
                            {{ move.step }}
                        </span>

                        <h2 class="text-[16px] font-bold tracking-[-0.015em]">{{ move.title }}</h2>

                        <div class="min-w-0">
                            <p class="text-[13.5px] leading-relaxed text-muted-foreground">
                                {{ move.body }}
                            </p>
                        </div>
                    </li>
                </ol>
            </div>
        </section>

        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
                <div class="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)] lg:gap-16">
                    <div>
                        <h2 class="text-[28px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[34px]">
                            Who we are.
                        </h2>
                        <p class="mt-4 text-[14.5px] leading-relaxed text-muted-foreground">
                            A small group of students building Syntexis. That is the whole of it for
                            now — when there is more worth saying, it goes here.
                        </p>
                    </div>

                    <div class="rounded-md border border-border bg-card p-6">
                        <h3 class="text-[15px] font-bold tracking-[-0.015em]">Tell us what your data should be telling you.</h3>
                        <p class="mt-2 max-w-lg text-[13.5px] leading-relaxed text-muted-foreground">
                            If you have a source we do not support, a report you rebuild by hand
                            every month, or a metric nobody trusts, that is the most useful thing you
                            could send us.
                        </p>
                        <Link
                            :href="route('contact.show')"
                            class="mt-5 inline-flex h-9 items-center justify-center rounded-md border border-border px-4 text-[13px] font-semibold transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                        >
                            Get in touch
                        </Link>
                    </div>
                </div>
            </div>
        </section>
    </LandingLayout>
</template>
