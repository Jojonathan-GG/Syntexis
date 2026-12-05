<script setup>
import Icon from '@/Components/Ui/Icon.vue';

/**
 * Three things Syntexis takes off your plate. The copy pane is pinned and swaps
 * as you scroll the fragments beside it — the content is a sequence, so it earns
 * the page's one scroll choreography (static and stacked without support).
 */
const items = [
    {
        key: 'reading',
        title: 'Reading the data',
        body: 'Ask in plain language. The copilot answers from your own connections, pipelines and metrics — and names which ones it used.',
        icon: 'sparkles',
        accordion: false,
    },
    {
        key: 'widgets',
        title: 'Choosing the widgets',
        body: 'The dashboard proposes a layout for the shape your data actually has, then revises it as the data moves. You approve or dismiss.',
        icon: 'grid',
        accordion: false,
    },
    {
        key: 'breakage',
        title: 'Watching for breakage',
        body: 'Failed runs and anomalous metrics arrive as named events with an owner and a suggested fix — not a red dot you go hunting for.',
        icon: 'bell',
        accordion: false,
    },
];
</script>

<template>
    <section class="flow" data-flow>
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <div class="flow__pin">
                <div class="flow__grid">
                    <!-- Pinned copy: one item visible at a time once choreography applies. -->
                    <div class="flow__copy">
                        <h2 class="flow__head text-[28px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[34px]">
                            Once the data is flowing, three things stop being your job.
                        </h2>

                        <div class="flow__items">
                            <article
                                v-for="(item, index) in items"
                                :key="item.key"
                                class="flow__item"
                                :class="`flow__item--${index + 1}`"
                            >
                                <Icon :name="item.icon" :size="18" class="text-accent" />
                                <h3 class="mt-4 text-[17px] leading-snug font-bold tracking-[-0.015em]">
                                    {{ item.title }}
                                </h3>
                                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted-foreground">
                                    {{ item.body }}
                                </p>
                            </article>
                        </div>
                    </div>

                    <!-- Scrolling fragments: what each claim looks like in the product. -->
                    <div class="flow__panes">
                        <figure class="flow__pane">
                            <div class="rounded-md border border-border bg-card p-4">
                                <p class="text-[11.5px] font-semibold text-muted-foreground">
                                    You asked
                                </p>
                                <p class="mt-1.5 text-[14px] font-medium">
                                    Which regions lost revenue last month, and by how much?
                                </p>

                                <div class="mt-4 border-l-2 border-accent pl-4">
                                    <p class="text-[13.5px] leading-relaxed">
                                        Two regions fell: <span class="font-semibold">West −8.2%</span> and
                                        <span class="font-semibold">DACH −3.1%</span>. West tracks a billing
                                        failure on Aug 11; DACH is seasonal.
                                    </p>
                                    <p class="mt-2.5 font-mono text-[10.5px] text-muted-foreground">
                                        metrics.revenue · pipelines.stripe_sync
                                    </p>
                                </div>
                            </div>
                            <figcaption class="mt-3 text-[12px] text-muted-foreground">
                                The copilot answers from your data and cites what it read.
                            </figcaption>
                        </figure>

                        <figure class="flow__pane">
                            <div class="rounded-md border border-border bg-card p-4">
                                <p class="text-[11.5px] font-semibold text-muted-foreground">
                                    Proposed layout
                                </p>
                                <div class="mt-3 grid grid-cols-3 gap-2">
                                    <div class="col-span-3 rounded-[4px] border border-border px-2.5 py-2">
                                        <p class="font-mono text-[10.5px] text-muted-foreground">revenue_by_region</p>
                                    </div>
                                    <div class="col-span-2 rounded-[4px] border border-accent/40 bg-accent/[0.04] px-2.5 py-2">
                                        <p class="font-mono text-[10.5px]">churn_trend</p>
                                    </div>
                                    <div class="rounded-[4px] border border-border px-2.5 py-2">
                                        <p class="font-mono text-[10.5px] text-muted-foreground">run_health</p>
                                    </div>
                                </div>
                                <div class="mt-3 flex items-center gap-2">
                                    <span class="rounded-[4px] bg-primary px-2 py-1 text-[10.5px] font-semibold text-primary-foreground">
                                        Accept
                                    </span>
                                    <span class="rounded-[4px] border border-border px-2 py-1 text-[10.5px] font-semibold text-muted-foreground">
                                        Dismiss
                                    </span>
                                </div>
                            </div>
                            <figcaption class="mt-3 text-[12px] text-muted-foreground">
                                The dashboard suggests a shape for your data. You decide.
                            </figcaption>
                        </figure>

                        <figure class="flow__pane">
                            <div class="rounded-md border border-border bg-card p-4">
                                <p class="text-[11.5px] font-semibold text-muted-foreground">Open alerts</p>

                                <div class="mt-3 space-y-3">
                                    <div class="border-l-2 border-destructive pl-3">
                                        <p class="text-[12.5px] leading-snug font-semibold">
                                            stripe_sync failed: auth token expired
                                        </p>
                                        <p class="mt-1 text-[11px] text-muted-foreground">
                                            Reconnect the Stripe key — owner: Dana
                                        </p>
                                    </div>
                                    <div class="border-l-2 border-warning pl-3">
                                        <p class="text-[12.5px] leading-snug font-semibold">
                                            Churn anomalous in West (+8% vs. 30-day mean)
                                        </p>
                                        <p class="mt-1 text-[11px] text-muted-foreground">
                                            Correlated with the Aug 11 billing failure
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <figcaption class="mt-3 text-[12px] text-muted-foreground">
                                Every breakage arrives named, with an owner and a next step.
                            </figcaption>
                        </figure>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
/*
 * Base (no view-timeline, reduced motion, or narrow screens): the complete
 * static page — copy stacked above the three fragments. The choreography only
 * ever replaces this with the same content, never with less of it.
 */
.flow {
    border-bottom: 1px solid var(--border);
}

.flow__grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 3rem;
}

.flow__items {
    display: grid;
    gap: 2rem;
    margin-top: 2rem;
}

.flow__panes {
    display: grid;
    gap: 2.5rem;
    padding-bottom: 5rem;
}

@media (min-width: 64rem) {
    .flow__grid {
        grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
        gap: 4rem;
    }
}

@supports (animation-timeline: view()) {
    @media (prefers-reduced-motion: no-preference) and (min-width: 64rem) {
        /* The tall track owns the timeline the pinned copy consumes. */
        .flow {
            view-timeline: --flow block;
            min-height: 240vh;
        }

        .flow__pin {
            position: sticky;
            top: 4.5rem;
            display: flex;
            align-items: center;
            min-height: 100vh;
            padding-block: 4rem;
        }

        /* Copy pane: three items share one cell and swap on the track's timeline. */
        .flow__items {
            display: grid;
            margin-top: 2.5rem;
        }

        .flow__item {
            grid-area: 1 / 1;
            animation-timing-function: linear;
            animation-fill-mode: both;
            animation-timeline: --flow;
            animation-range: contain 0% contain 100%;
        }

        .flow__item--1 {
            animation-name: flow-first;
        }

        .flow__item--2 {
            animation-name: flow-middle;
        }

        .flow__item--3 {
            animation-name: flow-last;
        }

        /* Fragments scroll past the pinned copy, fading in on their own timeline. */
        .flow__panes {
            padding-block: 22vh;
        }

        .flow__pane {
            min-height: 56vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            animation: flow-pane-in linear both;
            animation-timeline: view();
            animation-range: entry 5% cover 32%;
        }
    }
}

@keyframes flow-first {
    0%,
    26% {
        opacity: 1;
        transform: none;
    }

    34%,
    100% {
        opacity: 0;
        transform: translateY(-10px);
    }
}

@keyframes flow-middle {
    0%,
    26% {
        opacity: 0;
        transform: translateY(10px);
    }

    34%,
    58% {
        opacity: 1;
        transform: none;
    }

    66%,
    100% {
        opacity: 0;
        transform: translateY(-10px);
    }
}

@keyframes flow-last {
    0%,
    58% {
        opacity: 0;
        transform: translateY(10px);
    }

    66%,
    100% {
        opacity: 1;
        transform: none;
    }
}

@keyframes flow-pane-in {
    from {
        opacity: 0.35;
        transform: translateY(16px);
    }

    to {
        opacity: 1;
        transform: none;
    }
}
</style>
