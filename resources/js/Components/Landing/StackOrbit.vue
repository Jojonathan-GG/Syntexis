<script setup>
import TechOrbit from '@/Components/Landing/TechOrbit.vue';
</script>

<template>
    <section id="stack" class="stack-section relative isolate scroll-mt-20 overflow-hidden" aria-labelledby="stack-title">
        <div class="stack-grid" aria-hidden="true" />
        <div class="stack-glow" aria-hidden="true" />

        <div class="relative mx-auto w-full max-w-6xl px-5 pt-16 sm:px-8 sm:pt-20">
            <p class="stack-eyebrow">Data &amp; infrastructure</p>

            <h2 id="stack-title" class="stack-title">
                Data pipelines &amp; databases<span class="stack-cursor" aria-hidden="true">|</span>
            </h2>

            <p class="stack-lede">
                Syntexis sits on top of the stack you already run — databases, warehouses,
                streams, and the tools that move data between them. Nothing to rip out.
            </p>
        </div>

        <TechOrbit />

        <p class="sr-only">
            Technologies shown: PostgreSQL, Apache Kafka, Apache Airflow, Apache Spark, MongoDB,
            Redis, Google BigQuery, Elasticsearch, Docker, and Python.
        </p>
    </section>
</template>

<style scoped>
/*
 * A deliberate dark stage, independent of the theme: the orbit's depth effect
 * depends on marks fading into ink, which a light surface would invert.
 */
.stack-section {
    background: #0a0a0c;
    color: #f2f1ee;
    padding-bottom: clamp(2.5rem, 6vw, 4.5rem);
}

.stack-grid {
    position: absolute;
    inset: 0;
    background-image:
        linear-gradient(to right, rgba(255, 255, 255, 0.045) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(255, 255, 255, 0.045) 1px, transparent 1px);
    background-size: 46px 46px;
    mask-image: radial-gradient(ellipse 80% 70% at 50% 55%, black 35%, transparent 78%);
    pointer-events: none;
}

.stack-glow {
    position: absolute;
    top: 34%;
    left: 50%;
    width: min(70vw, 760px);
    aspect-ratio: 1;
    transform: translate(-50%, -50%);
    border-radius: 50%;
    background: radial-gradient(circle, rgba(249, 115, 22, 0.14), transparent 62%);
    filter: blur(10px);
    pointer-events: none;
}

.stack-eyebrow {
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-size: 11px;
    font-weight: 500;
    letter-spacing: 0.24em;
    text-transform: uppercase;
    color: rgba(242, 241, 238, 0.5);
}

.stack-title {
    margin-top: 0.75rem;
    max-width: 22ch;
    font-size: clamp(1.9rem, 4.4vw, 3.1rem);
    font-weight: 800;
    letter-spacing: -0.045em;
    line-height: 1.03;
    color: #f2f1ee;
}

.stack-cursor {
    display: inline-block;
    margin-left: 0.06em;
    color: #f97316;
    animation: stack-blink 1.05s steps(2, start) infinite;
}

.stack-lede {
    margin-top: 1.1rem;
    max-width: 34rem;
    font-size: 15.5px;
    line-height: 1.65;
    color: rgba(242, 241, 238, 0.62);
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
