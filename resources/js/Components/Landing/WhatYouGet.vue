<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';

/**
 * Three things Syntexis takes off your plate. The copy pane is pinned and swaps
 * as you scroll the fragments beside it.
 *
 * The pin is plain CSS, so it works in every browser; only the swap needs
 * observation. An IntersectionObserver decides which fragment owns the pane —
 * no scroll listener, and the static stacked layout remains the base case for
 * narrow screens and reduced motion.
 */
const items = [
    {
        key: 'reading',
        title: 'Reading the data',
        body: 'Ask in plain language. The copilot answers from your own connections, pipelines and metrics — and names which ones it used.',
        icon: 'sparkles',
    },
    {
        key: 'widgets',
        title: 'Choosing the widgets',
        body: 'The dashboard proposes a layout for the shape your data actually has, then revises it as the data moves. You approve or dismiss.',
        icon: 'grid',
    },
    {
        key: 'breakage',
        title: 'Watching for breakage',
        body: 'Failed runs and anomalous metrics arrive as named events with an owner and a suggested fix — not a red dot you go hunting for.',
        icon: 'bell',
    },
];

const root = ref(null);
const activeIndex = ref(0);

let observer = null;

/**
 * The fragment nearest the middle of the viewport owns the pinned copy.
 *
 * @type {IntersectionObserverCallback}
 */
const handleIntersections = (entries) => {
    const visible = entries
        .filter((entry) => entry.isIntersecting)
        .sort((a, b) => b.intersectionRatio - a.intersectionRatio);

    if (visible.length > 0) {
        activeIndex.value = Number(visible[0].target.dataset.index ?? 0);
    }
};

onMounted(() => {
    const element = root.value;

    if (!element) {
        return;
    }

    observer = new IntersectionObserver(handleIntersections, {
        root: null,
        // A narrow band across the middle: the fragment crossing it is the active one.
        rootMargin: '-42% 0px -42% 0px',
        threshold: [0, 0.25, 0.5, 0.75, 1],
    });

    element.querySelectorAll('[data-index]').forEach((pane) => observer.observe(pane));
});

onBeforeUnmount(() => {
    observer?.disconnect();
});

const activeKey = computed(() => items[activeIndex.value]?.key ?? items[0].key);
</script>

<template>
    <section ref="root" class="flow">
        <div class="mx-auto w-full max-w-6xl px-5 sm:px-8">
            <div class="flow__grid">
                <div class="flow__copy">
                    <div class="flow__sticky">
                        <h2 class="flow__head text-[28px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[34px]">
                            Once the data is flowing, three things stop being your job.
                        </h2>

                        <div class="flow__items">
                            <article
                                v-for="(item, index) in items"
                                :key="item.key"
                                class="flow__item"
                                :class="{ 'is-active': activeIndex === index }"
                                :aria-hidden="activeIndex !== index ? 'true' : undefined"
                            >
                                <Icon :name="item.icon" :size="18" class="text-accent" />
                                <h3 class="mt-4 text-[18px] leading-snug font-bold tracking-[-0.015em]">
                                    {{ item.title }}
                                </h3>
                                <p class="mt-2 max-w-sm text-[14.5px] leading-relaxed text-muted-foreground">
                                    {{ item.body }}
                                </p>
                                <Link
                                    v-if="item.key === 'breakage'"
                                    :href="route('security.index')"
                                    class="mt-3 inline-block text-[13px] font-semibold text-accent hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                                >
                                    How we handle your data
                                </Link>
                            </article>
                        </div>

                        <!-- Position marker: which of the three is speaking. -->
                        <div class="flow__marker" aria-hidden="true">
                            <span
                                v-for="(item, index) in items"
                                :key="item.key"
                                class="flow__tick"
                                :class="{ 'is-active': activeIndex === index }"
                            />
                        </div>
                    </div>
                </div>

                <div class="flow__panes">
                    <figure class="flow__pane" :class="{ 'is-active': activeIndex === 0 }" data-index="0">
                        <div class="rounded-md border border-border bg-card p-4">
                            <p class="text-[11.5px] font-semibold text-muted-foreground">You asked</p>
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

                    <figure class="flow__pane" :class="{ 'is-active': activeIndex === 1 }" data-index="1">
                        <div class="rounded-md border border-border bg-card p-4">
                            <p class="text-[11.5px] font-semibold text-muted-foreground">Proposed layout</p>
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

                    <figure class="flow__pane" :class="{ 'is-active': activeIndex === 2 }" data-index="2">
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
    </section>
</template>

<style scoped>
/*
 * Base: the complete static page — copy, then the three fragments. This is what
 * narrow screens and reduced-motion visitors get, with no pin and no swap.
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
    gap: 2.5rem;
    margin-top: 2rem;
}

.flow__panes {
    display: grid;
    gap: 2.5rem;
    padding-bottom: 5rem;
}

.flow__marker {
    display: none;
}

@media (min-width: 64rem) {
    .flow__grid {
        grid-template-columns: minmax(0, 6fr) minmax(0, 6fr);
        gap: 4rem;
    }
}

/* The pin: plain CSS, so it works without any modern timeline support. */
@media (min-width: 64rem) and (prefers-reduced-motion: no-preference) {
    .flow {
        min-height: 220vh;
    }

    /*
     * The copy column must stretch to the full row height, or the sticky child
     * inside it has no distance to travel and never pins. Never align-items:
     * start on this grid.
     */
    .flow__copy {
        align-self: stretch;
        grid-row: 1;
    }

    .flow__sticky {
        position: sticky;
        top: 0;
        display: flex;
        min-height: 100vh;
        flex-direction: column;
        justify-content: center;
        padding-block: 4rem;
    }

    /* One cell each, stacked on top of one another, swapping by opacity. */
    .flow__items {
        display: grid;
        margin-top: 2.5rem;
        min-height: 11rem;
    }

    .flow__item {
        grid-area: 1 / 1;
        opacity: 0;
        transform: translateY(10px);
        transition:
            opacity 0.45s ease,
            transform 0.45s ease;
        pointer-events: none;
    }

    .flow__item.is-active {
        opacity: 1;
        transform: none;
        pointer-events: auto;
    }

    .flow__marker {
        display: flex;
        gap: 0.375rem;
        margin-top: 1.75rem;
    }

    .flow__tick {
        width: 1.5rem;
        height: 2px;
        background: var(--border);
        transition: background-color 0.45s ease;
    }

    .flow__tick.is-active {
        background: var(--accent);
    }

    .flow__panes {
        display: grid;
        gap: 0;
        padding-block: 30vh;
    }

    .flow__pane {
        display: flex;
        min-height: 62vh;
        flex-direction: column;
        justify-content: center;
        opacity: 0.4;
        transition: opacity 0.5s ease;
    }

    .flow__pane.is-active {
        opacity: 1;
    }
}

/* The fragment the pane is currently describing reads at full strength. */
</style>
