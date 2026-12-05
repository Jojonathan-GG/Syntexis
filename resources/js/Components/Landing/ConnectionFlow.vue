<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { brandmarks } from './brandmarks.js';

/**
 * The systems from the marquee above, arranged as sources feeding one schema.
 *
 * It picks up exactly where the strip leaves off: the same marks, now with the
 * connections actually forming. Scroll pins the pane and advances three stages
 * — sources appear, paths draw to the hub, data starts flowing.
 *
 * No stage is required to understand the section: the static layout already
 * shows sources wired to the hub, and reduced motion shows the finished state.
 */
const systems = [
    { slug: 'stripe', name: 'Stripe' },
    { slug: 'postgresql', name: 'PostgreSQL' },
    { slug: 'mysql', name: 'MySQL' },
    { slug: 'snowflake', name: 'Snowflake' },
    { slug: 'googlebigquery', name: 'BigQuery' },
    { slug: 'looker', name: 'Looker' },
    { slug: 'hubspot', name: 'HubSpot' },
    { slug: 'airtable', name: 'Airtable' },
    { slug: 'notion', name: 'Notion' },
].filter((system) => brandmarks[system.slug]);

/** Virtual canvas the geometry is defined in; the SVG scales from here. */
const VIEW_W = 640;
const VIEW_H = 400;
const SOURCE_X = 104;
const HUB_X = 468;
const HUB_Y = 200;

/**
 * One source per row, evenly spaced down the virtual canvas.
 *
 * @type {Array<{slug: string, name: string, x: number, y: number, d: string}>}
 */
const sources = systems.map((system, index) => {
    const y = 26 + index * ((VIEW_H - 52) / Math.max(1, systems.length - 1));

    return {
        ...system,
        x: SOURCE_X,
        y,
        // A gentle S-curve, so the nine paths read as a bundle rather than a fan.
        d: `M ${SOURCE_X} ${y} C ${SOURCE_X + 130} ${y}, ${HUB_X - 150} ${HUB_Y}, ${HUB_X} ${HUB_Y}`,
    };
});

/**
 * Percentage placement from the virtual canvas, for the absolutely positioned chips.
 *
 * @param {number} x
 * @param {number} y
 * @returns {{ left: string, top: string }}
 */
const place = (x, y) => ({
    left: `${(x / VIEW_W) * 100}%`,
    top: `${(y / VIEW_H) * 100}%`,
});

const stage = ref(0);
const root = ref(null);

let observer = null;

/**
 * Each marker owns a band of the pinned track; the last one seen wins.
 *
 * @type {IntersectionObserverCallback}
 */
const handleIntersections = (entries) => {
    const seen = entries
        .filter((entry) => entry.isIntersecting)
        .map((entry) => Number(entry.target.dataset.stage ?? 0));

    if (seen.length > 0) {
        stage.value = Math.max(...seen);
    }
};

onMounted(() => {
    if (!root.value) {
        return;
    }

    observer = new IntersectionObserver(handleIntersections, {
        root: null,
        rootMargin: '-45% 0px -45% 0px',
        threshold: [0, 0.5, 1],
    });

    root.value.querySelectorAll('[data-stage]').forEach((marker) => observer.observe(marker));
});

onBeforeUnmount(() => {
    observer?.disconnect();
});

const captions = [
    'Nine sources, each with its own shape.',
    'Mapped into one canonical schema.',
    'And kept current by your pipelines.',
];
</script>

<template>
    <section ref="root" class="conn">
        <div class="conn__track mx-auto w-full max-w-6xl px-5 sm:px-8">
            <!--
                Stage markers: invisible triggers in the scrolling track. They must
                NOT live inside the sticky pin, or they travel with it and never
                cross the observer's band.
            -->
            <span data-stage="0" class="conn__marker" />
            <span data-stage="1" class="conn__marker" />
            <span data-stage="2" class="conn__marker" />

            <div class="conn__pin">
                <div class="conn__head">
                    <h2 class="text-[26px] leading-[1.12] font-extrabold tracking-[-0.035em] sm:text-[32px]">
                        All of it arriving as one readable stream.
                    </h2>
                    <p class="mt-3 max-w-md text-[14.5px] leading-relaxed text-muted-foreground">
                        The same systems you just saw. Syntexis reconciles their schemas on the way in,
                        so a Stripe charge and a Postgres row land in the same shape.
                    </p>
                </div>

                <div class="conn__stage" :data-active-stage="stage">
                    <svg
                        class="conn__wires"
                        :viewBox="`0 0 ${VIEW_W} ${VIEW_H}`"
                        fill="none"
                        aria-hidden="true"
                    >
                        <path
                            v-for="(source, index) in sources"
                            :id="`conn-wire-${index}`"
                            :key="`wire-${source.slug}`"
                            :d="source.d"
                            class="conn__wire"
                            :style="{ transitionDelay: `${index * 70}ms` }"
                        />

                        <!--
                            Packets travelling the wires, the mark of a connection
                            actually carrying data. Created only at stage 2, so SMIL
                            begins then rather than on page load.
                        -->
                        <template v-if="stage >= 2">
                            <circle
                                v-for="(source, index) in sources"
                                :key="`pulse-${source.slug}`"
                                class="conn__pulse"
                                r="2.6"
                            >
                                <animateMotion
                                    :dur="`${2.4 + (index % 3) * 0.3}s`"
                                    repeatCount="indefinite"
                                    :begin="`${index * 0.22}s`"
                                    keyPoints="0;1"
                                    keyTimes="0;1"
                                    calcMode="linear"
                                >
                                    <mpath :href="`#conn-wire-${index}`" />
                                </animateMotion>
                            </circle>
                        </template>
                    </svg>

                    <!-- Source chips: the marquee's marks, now as endpoints. -->
                    <div
                        v-for="(source, index) in sources"
                        :key="`node-${source.slug}`"
                        class="conn__node"
                        :style="{ ...place(source.x, source.y), transitionDelay: `${index * 55}ms` }"
                    >
                        <span class="conn__mark">
                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path :d="brandmarks[source.slug].path" />
                            </svg>
                        </span>
                        <span class="conn__name">{{ source.name }}</span>
                    </div>

                    <!-- The hub: what everything lands in. -->
                    <div
                        class="conn__hub"
                        :style="place(HUB_X, HUB_Y)"
                    >
                        <span class="conn__hub-dot" aria-hidden="true" />
                        <span class="conn__hub-label">syntexis</span>
                    </div>
                </div>

                <p class="conn__caption" aria-live="polite">
                    {{ captions[stage] }}
                </p>

                <div class="conn__ticks" aria-hidden="true">
                    <span
                        v-for="(caption, index) in captions"
                        :key="caption"
                        class="conn__tick"
                        :class="{ 'is-active': stage >= index }"
                    />
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
/*
 * Base: a complete, legible diagram with no choreography. The stage attribute
 * only ever brightens what is already there, so nothing is hidden from anyone
 * without observer support, without motion, or on a narrow screen.
 */
.conn {
    border-bottom: 1px solid var(--border);
}

.conn__pin {
    display: flex;
    flex-direction: column;
    gap: 2rem;
    padding-block: 5rem;
}

.conn__marker {
    display: none;
}

.conn__head {
    max-width: 42rem;
}

.conn__stage {
    position: relative;
    width: 100%;
    aspect-ratio: 16 / 10;
    max-height: 26rem;
}

.conn__wires {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
}

.conn__wire {
    stroke: var(--border);
    stroke-width: 1;
    transition: stroke 0.6s ease;
}

.conn__pulse {
    fill: var(--accent);
    opacity: 0;
}

.conn__node {
    position: absolute;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transform: translateY(-50%);
    transition:
        opacity 0.5s ease,
        transform 0.5s ease;
    opacity: 0.45;
    transform: translateY(-50%) translateX(-6px);
}

.conn__mark {
    display: grid;
    place-items: center;
    width: 0.95rem;
    height: 0.95rem;
    color: var(--muted-foreground);
    transition: color 0.5s ease;
}

.conn__mark svg {
    width: 100%;
    height: 100%;
}

.conn__name {
    font-size: 12px;
    font-weight: 600;
    letter-spacing: -0.01em;
    color: var(--muted-foreground);
    white-space: nowrap;
    transition: color 0.5s ease;
}

.conn__hub {
    position: absolute;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    transform: translate(-50%, -50%);
    padding: 0.4rem 0.7rem;
    border: 1px solid var(--border);
    border-radius: 5px;
    background: var(--card);
    transition:
        border-color 0.6s ease,
        box-shadow 0.6s ease;
}

.conn__hub-dot {
    width: 0.4rem;
    height: 0.4rem;
    border-radius: 999px;
    background: var(--muted-foreground);
    transition: background-color 0.6s ease;
}

.conn__hub-label {
    font-family: var(--font-mono);
    font-size: 11.5px;
    font-weight: 600;
    letter-spacing: -0.01em;
    color: var(--foreground);
}

.conn__caption {
    font-size: 13.5px;
    font-weight: 500;
    color: var(--foreground);
    min-height: 1.4em;
}

.conn__ticks {
    display: flex;
    gap: 0.375rem;
}

.conn__tick {
    width: 1.5rem;
    height: 2px;
    background: var(--border);
    transition: background-color 0.4s ease;
}

.conn__tick.is-active {
    background: var(--accent);
}

/* Stage 0 → sources present themselves. */
.conn__stage[data-active-stage='0'] .conn__node,
.conn__stage[data-active-stage='1'] .conn__node,
.conn__stage[data-active-stage='2'] .conn__node {
    opacity: 1;
    transform: translateY(-50%);
}

.conn__stage[data-active-stage='0'] .conn__mark,
.conn__stage[data-active-stage='1'] .conn__mark,
.conn__stage[data-active-stage='2'] .conn__mark {
    color: var(--foreground);
}

/* Stages 1 and 2 → the wires are live and the hub acknowledges them. */
.conn__stage[data-active-stage='1'] .conn__wire,
.conn__stage[data-active-stage='2'] .conn__wire {
    stroke: var(--accent);
    opacity: 0.55;
}

.conn__stage[data-active-stage='1'] .conn__hub,
.conn__stage[data-active-stage='2'] .conn__hub {
    border-color: color-mix(in oklab, var(--accent) 45%, transparent);
    box-shadow: 0 0 0 3px color-mix(in oklab, var(--accent) 12%, transparent);
}

.conn__stage[data-active-stage='1'] .conn__hub-dot,
.conn__stage[data-active-stage='2'] .conn__hub-dot {
    background: var(--accent);
}

/* Stage 2 → data is flowing (SMIL drives the packets, created at that stage). */
.conn__pulse {
    opacity: 0.95;
}

/* The pin: plain CSS, so it works without scroll-timeline support. */
@media (min-width: 64rem) and (prefers-reduced-motion: no-preference) {
    /*
     * The track height belongs to the sticky element's DIRECT parent. Putting it
     * on an outer wrapper leaves the parent exactly as tall as the pin, so the
     * pin has no distance to travel and never sticks.
     */
    .conn__track {
        position: relative;
        min-height: 210vh;
    }

    .conn__pin {
        position: sticky;
        top: 0;
        display: flex;
        min-height: 100vh;
        flex-direction: column;
        justify-content: center;
        gap: 1.75rem;
        padding-block: 3rem;
    }

    /* Thirds of the track, each tall enough to own a slice of the pin. */
    .conn__marker {
        display: block;
        position: absolute;
        left: 0;
        width: 1px;
        height: 33.33%;
    }

    .conn__marker[data-stage='0'] {
        top: 0;
    }

    .conn__marker[data-stage='1'] {
        top: 33.33%;
    }

    .conn__marker[data-stage='2'] {
        top: 66.66%;
    }
}

@media (max-width: 40rem) {
    /* Below the pin, the diagram stacks: sources list, then the hub. */
    .conn__stage {
        aspect-ratio: 4 / 5;
    }

    .conn__name {
        font-size: 11px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .conn__pulse {
        display: none;
    }

    .conn__node,
    .conn__wire,
    .conn__hub {
        transition: none;
    }
}
</style>
