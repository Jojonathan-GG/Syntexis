<script setup>
/**
 * A full-page loading skeleton shown while a slow navigation is in flight.
 *
 * It deliberately mimics no specific page: it sketches the shape every page
 * shares — a top bar, a title, a lede, and a content grid — using only theme
 * tokens, so it reads as "the next page is forming" in both light and dark.
 */
</script>

<template>
    <div class="skeleton-page" aria-hidden="true">
        <div class="skeleton-page__bar">
            <span class="skeleton-page__logo" />
            <span class="skeleton-page__nav" />
        </div>

        <div class="skeleton-page__body">
            <span class="skeleton-page__eyebrow" />
            <span class="skeleton-page__title" />
            <span class="skeleton-page__lede" />
            <span class="skeleton-page__lede skeleton-page__lede--short" />

            <div class="skeleton-page__grid">
                <span
                    v-for="index in 6"
                    :key="index"
                    class="skeleton-page__card"
                    :style="{ 'animation-delay': `${index * 90}ms` }"
                />
            </div>
        </div>
    </div>
</template>

<style scoped>
.skeleton-page {
    position: fixed;
    inset: 0;
    z-index: 80;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
    background: var(--background);
}

.skeleton-page__bar {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 1rem 1.5rem;
    border-bottom: 1px solid var(--border);
}

.skeleton-page__logo,
.skeleton-page__nav,
.skeleton-page__eyebrow,
.skeleton-page__title,
.skeleton-page__lede,
.skeleton-page__card {
    background: var(--muted);
    border-radius: var(--radius);
    animation: skeleton-pulse 1.4s ease-in-out infinite;
}

.skeleton-page__logo {
    width: 1.75rem;
    height: 1.75rem;
    border-radius: 5px;
}

.skeleton-page__nav {
    width: 22rem;
    max-width: 55%;
    height: 0.75rem;
}

.skeleton-page__body {
    display: flex;
    flex-direction: column;
    width: 100%;
    max-width: 48rem;
    margin-inline: auto;
    padding: clamp(2.5rem, 8vh, 5rem) 1.5rem 3rem;
}

.skeleton-page__eyebrow {
    width: 7rem;
    height: 0.625rem;
}

.skeleton-page__title {
    width: min(24rem, 80%);
    height: 2.25rem;
    margin-top: 1.25rem;
}

.skeleton-page__lede {
    width: min(34rem, 90%);
    height: 0.875rem;
    margin-top: 1.5rem;
}

.skeleton-page__lede--short {
    width: min(22rem, 70%);
    margin-top: 0.625rem;
}

.skeleton-page__grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr));
    gap: 1rem;
    margin-top: 2.75rem;
}

.skeleton-page__card {
    height: 7.5rem;
}

@keyframes skeleton-pulse {
    0%,
    100% {
        opacity: 1;
    }

    50% {
        opacity: 0.45;
    }
}

@media (prefers-reduced-motion: reduce) {
    .skeleton-page__logo,
    .skeleton-page__nav,
    .skeleton-page__eyebrow,
    .skeleton-page__title,
    .skeleton-page__lede,
    .skeleton-page__card {
        animation: none;
    }
}
</style>
