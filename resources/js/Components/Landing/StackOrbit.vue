<script setup>
import TechOrbit from '@/Components/Landing/TechOrbit.vue';
</script>

<template>
    <section id="stack" class="stack-section relative isolate scroll-mt-20 overflow-hidden" aria-labelledby="stack-title">
        <div class="stack-glow" aria-hidden="true" />

        <div class="relative mx-auto w-full max-w-6xl px-5 pt-16 sm:px-8 sm:pt-20">
            <h2 id="stack-title" class="stack-title">
                Data pipelines &amp; databases<span class="stack-cursor" aria-hidden="true">|</span>
            </h2>

            <p class="stack-lede">
                Built on the stack you already run. Nothing to rip out.
            </p>
        </div>

        <TechOrbit />

        <p class="sr-only">
            Systems shown: Stripe, PostgreSQL, MySQL, Snowflake, Google BigQuery, Looker, HubSpot,
            Airtable, and Notion.
        </p>
    </section>
</template>

<style scoped>
/*
 * The stage now sits on the page surface. Depth still works because marks fade
 * into the same paper colour, but every ink is derived from the theme tokens
 * so the section follows light and dark without a second palette.
 */
.stack-section {
    background: var(--background);
    color: var(--foreground);
    border-bottom: 1px solid var(--border);
    padding-bottom: clamp(2.5rem, 6vw, 4.5rem);
}

.stack-glow {
    position: absolute;
    top: 34%;
    left: 50%;
    width: min(70vw, 760px);
    aspect-ratio: 1;
    transform: translate(-50%, -50%);
    border-radius: 50%;
    background: radial-gradient(circle, color-mix(in srgb, var(--accent) 10%, transparent), transparent 62%);
    filter: blur(10px);
    pointer-events: none;
}

.stack-title {
    max-width: 22ch;
    font-size: clamp(1.9rem, 4.4vw, 3.1rem);
    font-weight: 800;
    letter-spacing: -0.045em;
    line-height: 1.03;
    color: var(--foreground);
}

.stack-cursor {
    display: inline-block;
    margin-left: 0.06em;
    color: var(--accent);
    animation: stack-blink 1.05s steps(2, start) infinite;
}

.stack-lede {
    margin-top: 1.1rem;
    max-width: 34rem;
    font-size: 15.5px;
    line-height: 1.65;
    color: var(--muted-foreground);
}

@keyframes stack-blink {
    to {
        visibility: hidden;
    }
}

@media (prefers-reduced-motion: reduce) {
    .stack-cursor {
        animation: none;
    }
}
</style>
