<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { brandmarks } from './brandmarks.js';

/**
 * The data systems Syntexis actually connects to, scrolling continuously.
 *
 * Every mark corresponds to a connector in app/Services/ConnectorCatalog.php
 * or a system those connectors reach — the strip says "these are the shapes
 * your data already has", not "these companies endorse us".
 */
const brands = [
    { name: 'Stripe', slug: 'stripe' },
    { name: 'PostgreSQL', slug: 'postgresql' },
    { name: 'MySQL', slug: 'mysql' },
    { name: 'Snowflake', slug: 'snowflake' },
    { name: 'BigQuery', slug: 'googlebigquery' },
    { name: 'Looker', slug: 'looker' },
    { name: 'HubSpot', slug: 'hubspot' },
    { name: 'Airtable', slug: 'airtable' },
    { name: 'Notion', slug: 'notion' },
].filter((brand) => brandmarks[brand.slug]);

/*
 * A single copy of the list is only ~1400px wide, so on larger viewports the
 * old track simply ran out — the loop showed its end. The fix is the standard
 * duplicate-track technique, hardened: the track is two identical halves, and
 * each half repeats the set enough times to be at least one viewport wide.
 * Translating the track by exactly -50% then always lands on the start of the
 * second half, so the loop is seamless on any screen. The repetition count is
 * measured at runtime (one set is a fixed unit), and the duration scales with
 * it so the scroll speed stays constant. No JS runs per frame — the loop is a
 * single GPU-composited CSS animation.
 */
const repeats = ref(1);
const firstCopy = ref(null);

const measure = () => {
    const copyWidth = firstCopy.value?.offsetWidth;

    if (! copyWidth) {
        return;
    }

    const setWidth = copyWidth / repeats.value;

    if (! setWidth) {
        return;
    }

    const needed = Math.max(1, Math.ceil(window.innerWidth / setWidth));

    if (needed !== repeats.value) {
        repeats.value = needed;
    }
};

let frame = 0;

const scheduleMeasure = () => {
    cancelAnimationFrame(frame);
    frame = window.requestAnimationFrame(measure);
};

onMounted(() => {
    measure();
    window.addEventListener('resize', scheduleMeasure);
    // The first measurement can run on fallback font metrics before Inter
    // arrives; re-measure once the real webfont is ready, or the strip could
    // under-fill on wide viewports.
    document.fonts?.ready.then(scheduleMeasure);
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', scheduleMeasure);
    window.cancelAnimationFrame(frame);
});
</script>

<template>
    <section class="connector-band" aria-label="Systems Syntexis connects to">
        <div class="marquee" aria-hidden="true">
            <div class="marquee__track" :style="{ 'animation-duration': `${repeats * 44}s` }">
                <div
                    v-for="copy in 2"
                    :key="copy"
                    :ref="copy === 1 ? (element) => (firstCopy = element) : undefined"
                    class="marquee__copy"
                >
                    <div v-for="set in repeats" :key="set" class="marquee__set">
                        <div
                            v-for="brand in brands"
                            :key="brand.slug"
                            class="marquee__item"
                        >
                            <span class="marquee__mark">
                                <svg viewBox="0 0 24 24" fill="currentColor" role="img">
                                    <title>{{ brandmarks[brand.slug].title }}</title>
                                    <path :d="brandmarks[brand.slug].path" />
                                </svg>
                            </span>
                            <span class="marquee__name">{{ brand.name }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <ul class="sr-only">
            <li v-for="brand in brands" :key="brand.slug">{{ brand.name }}</li>
        </ul>
    </section>
</template>

<style scoped>
/*
 * The strip is a quiet continuation of the hero: same page surface, one rule
 * underneath, so it does not split the light page in two.
 */
.connector-band {
    background: var(--background);
    color: var(--foreground);
    border-bottom: 1px solid var(--border);
}

.marquee {
    overflow: hidden;
    /* Fade the ends so items enter and leave rather than being cut off. */
    mask-image: linear-gradient(90deg, transparent, black 6rem, black calc(100% - 6rem), transparent);
    padding-block: 1.75rem 2rem;
}

.marquee__track {
    display: flex;
    width: max-content;
    will-change: transform;
    animation: marquee-scroll 44s linear infinite;
}

.marquee__copy {
    display: flex;
    min-width: max-content;
}

.marquee__set {
    display: flex;
    align-items: center;
    gap: 3.5rem;
    /* The gap lives inside the set (plus this trailing padding), so every set
       is an identical, exact unit and -50% of the track is a whole number of
       sets — the seam is mathematically invisible. */
    padding-right: 3.5rem;
}

.marquee__item {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    color: var(--muted-foreground);
}

.marquee__mark {
    display: grid;
    place-items: center;
    width: 1.25rem;
    height: 1.25rem;
}

.marquee__mark svg {
    width: 100%;
    height: 100%;
}

.marquee__name {
    font-size: 14.5px;
    font-weight: 600;
    letter-spacing: -0.015em;
    white-space: nowrap;
}

@keyframes marquee-scroll {
    /* Each half is a whole number of identical sets, so -50% is seamless. */
    from {
        transform: translate3d(0, 0, 0);
    }

    to {
        transform: translate3d(-50%, 0, 0);
    }
}

/* Reduced motion: no scrolling. Show one set, wrapped and centered so no
   mark is clipped on small viewports. The list is already announced in the
   sr-only list above, so nothing is lost. */
@media (prefers-reduced-motion: reduce) {
    .marquee__track {
        animation: none;
        width: auto;
        justify-content: center;
    }

    .marquee__copy:nth-child(2) {
        display: none;
    }

    .marquee__copy:first-child {
        flex-wrap: wrap;
        justify-content: center;
    }

    .marquee__copy:first-child .marquee__set:not(:first-child) {
        display: none;
    }

    .marquee__copy:first-child .marquee__set {
        flex-wrap: wrap;
        justify-content: center;
        row-gap: 1rem;
        padding-right: 0;
    }

    .marquee {
        mask-image: none;
    }
}
</style>
