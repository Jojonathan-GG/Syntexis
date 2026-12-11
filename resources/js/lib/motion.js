import { onBeforeUnmount, ref, watch } from 'vue';
import { useIntersectionObserver, usePreferredReducedMotion } from '@vueuse/core';

/**
 * Standard ease-out curve: fast start, gentle landing.
 */
export function easeOutCubic(t) {
    return 1 - (1 - t) ** 3;
}

/**
 * The number a count-up shows after `elapsed` ms of animating 0 → target.
 */
export function countAt(target, elapsed, duration) {
    const progress = Math.min(1, Math.max(0, elapsed / duration));

    return Math.round(target * easeOutCubic(progress));
}

/**
 * Reveal an element the first time it scrolls into view.
 *
 * @param {IntersectionObserverInit} options
 * @returns {{ el: import('vue').Ref<HTMLElement|null>, revealed: import('vue').Ref<boolean> }}
 */
export function useReveal(options = {}) {
    const el = ref(null);
    const prefersReducedMotion = usePreferredReducedMotion();
    const revealed = ref(prefersReducedMotion.value === 'reduce');

    const { stop } = useIntersectionObserver(
        el,
        ([entry]) => {
            if (entry?.isIntersecting) {
                revealed.value = true;
                stop();
            }
        },
        { threshold: 0.15, ...options },
    );

    return { el, revealed };
}

/**
 * Animate 0 → target() once `start` flips true. Reduced motion snaps.
 *
 * @param {() => number} target
 * @param {{ start: import('vue').Ref<boolean>, duration?: number }} options
 * @returns {import('vue').Ref<number>}
 */
export function useCountUp(target, { start, duration = 900 }) {
    const value = ref(0);
    const prefersReducedMotion = usePreferredReducedMotion();
    let frame = null;

    watch(
        start,
        (visible) => {
            if (!visible) {
                return;
            }

            const to = target();

            if (prefersReducedMotion.value === 'reduce') {
                value.value = to;

                return;
            }

            const beganAt = performance.now();

            const step = (now) => {
                const elapsed = now - beganAt;
                value.value = countAt(to, elapsed, duration);

                if (elapsed < duration) {
                    frame = requestAnimationFrame(step);
                }
            };

            frame = requestAnimationFrame(step);
        },
        { immediate: true },
    );

    onBeforeUnmount(() => {
        if (frame !== null) {
            cancelAnimationFrame(frame);
        }
    });

    return value;
}
