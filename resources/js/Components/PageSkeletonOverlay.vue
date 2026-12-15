<script setup>
import { usePageTransition } from '@/lib/usePageTransition';
import PageSkeleton from '@/Components/Ui/PageSkeleton.vue';

/**
 * Renders the skeleton page above the app while a slow navigation is running.
 *
 * It sits beside the Inertia App in the root render tree (see app.js) rather
 * than wrapping it: replacing the App while a visit is in flight would tear
 * down and re-initialise the router bindings, so an overlay is the safe shape.
 * The state proxy is read in the template (`transition.showSkeleton`), never
 * destructured — destructuring a reactive object snapshots the value and the
 * overlay would never render.
 *
 * There is deliberately no leave fade: the overlay must be gone from the DOM
 * before the browser captures the View Transition's "new" snapshot, or the
 * snapshot shows the skeleton and the real page appears as a hard cut.
 */
const transition = usePageTransition();
</script>

<template>
    <Transition name="skeleton-overlay">
        <div
            v-if="transition.showSkeleton"
            class="skeleton-overlay"
            role="status"
            aria-label="Loading page"
        >
            <PageSkeleton />
        </div>
    </Transition>
</template>

<style scoped>
.skeleton-overlay {
    position: fixed;
    inset: 0;
    z-index: 80;
}

.skeleton-overlay-enter-active {
    transition: opacity 180ms ease;
}

.skeleton-overlay-enter-from {
    opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
    .skeleton-overlay-enter-active {
        transition: none;
    }
}
</style>
