<script setup>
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
</script>

<template>
    <section class="connector-band">
        <div class="mx-auto w-full max-w-6xl px-5 pt-10 pb-2 sm:px-8 sm:pt-12">
            <p class="connector-label">
                Connects to the systems your data already lives in.
            </p>
        </div>

        <div class="marquee" aria-hidden="true">
            <!-- The track is duplicated so the loop is seamless; only one copy is announced. -->
            <div class="marquee__track">
                <template v-for="copy in 2" :key="copy">
                    <div
                        v-for="brand in brands"
                        :key="`${copy}-${brand.slug}`"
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
                </template>
            </div>
        </div>

        <ul class="sr-only">
            <li v-for="brand in brands" :key="brand.slug">{{ brand.name }}</li>
        </ul>
    </section>
</template>

<style scoped>
/*
 * The connector strip continues the hero instead of interrupting it: it reuses
 * the same inverted surface, so hero -> logos -> dark stack reads as one dark
 * opening chapter rather than a light island between two blacks.
 */
.connector-band {
    background: var(--foreground);
    color: var(--background);
    border-bottom: 1px solid color-mix(in oklab, var(--background) 10%, transparent);
}

.connector-label {
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-size: 10.5px;
    font-weight: 500;
    letter-spacing: 0.18em;
    text-transform: uppercase;
    color: color-mix(in oklab, var(--background) 46%, transparent);
}

.marquee {
    overflow: hidden;
    /* Fade the ends so items enter and leave rather than being cut off. */
    mask-image: linear-gradient(90deg, transparent, black 6rem, black calc(100% - 6rem), transparent);
    padding-block: 0.5rem 2rem;
}

.marquee__track {
    display: flex;
    width: max-content;
    align-items: center;
    gap: 3.5rem;
    animation: marquee-scroll 44s linear infinite;
}

.marquee__item {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    color: color-mix(in oklab, var(--background) 55%, transparent);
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
    /* Half the track width is one full copy of the list. */
    from {
        transform: translate3d(0, 0, 0);
    }

    to {
        transform: translate3d(-50%, 0, 0);
    }
}

/* Reduced motion: no scrolling. The list is already visible, so nothing is lost. */
@media (prefers-reduced-motion: reduce) {
    .marquee__track {
        animation: none;
        flex-wrap: wrap;
        width: auto;
        justify-content: center;
        gap: 1.5rem 2.5rem;
    }

    .marquee {
        mask-image: none;
    }
}
</style>
