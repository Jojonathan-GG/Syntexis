<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Perpetual strata of digits for the landing hero: layers of digit quads
 * stack upward, settle, and the bottom layer sinks below a floor and fades.
 *
 * It is the hero's background, not a decoration inside it: the product's
 * claim is that it finds structure in a mess, so the sediment is what you
 * land on. Three is lazy-imported so only the landing page pays for it.
 */
const host = ref(null);
const stage = ref(null);

const SPAWN_INTERVAL_MS = 1600;
const DROP_DURATION_MS = 900;
const LAYER_COUNT = 12;

let three = null;
let renderer = null;
let scene = null;
let camera = null;
let observer = null;
let frame = 0;
let rafActive = false;
let stopped = false;
let disposed = false;
let lastSpawnAt = 0;
let layers = [];
let tokens = { ink: '#fafaf8', ground: '#14161a' };

/**
 * Read the Ledger tokens off the stage so light and dark agree.
 *
 * @param {HTMLElement} element
 * @returns {{ ink: string, ground: string }}
 */
const readTokens = (element) => {
    const styles = getComputedStyle(element);

    // On the inverted hero, the "ink" is the page background colour.
    return {
        ink: styles.getPropertyValue('--background').trim() || '#fafaf8',
        ground: styles.getPropertyValue('--foreground').trim() || '#14161a',
    };
};

/**
 * Build the scene: low-oblique camera looking across the future stack, fog
 * fading the far end into the hero's own ground colour.
 *
 * @param {number} width
 * @param {number} height
 * @returns {void}
 */
const buildScene = (width, height) => {
    scene = new three.Scene();
    scene.fog = new three.Fog(tokens.ground, 12, 34);

    camera = new three.PerspectiveCamera(38, width / Math.max(1, height), 0.1, 100);
    camera.position.set(0, 4.2, 9.5);
    camera.lookAt(0, 1.2, 0);

    renderer = new three.WebGLRenderer({ alpha: true, antialias: true });
    renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
    renderer.setSize(width, height);
    stage.value.appendChild(renderer.domElement);
};

/**
 * Fit the renderer to the host element.
 *
 * @returns {void}
 */
const resize = () => {
    if (!renderer || !camera || !host.value) {
        return;
    }

    const width = Math.max(1, host.value.clientWidth);
    const height = Math.max(1, host.value.clientHeight);

    camera.aspect = width / Math.max(1, height);
    camera.updateProjectionMatrix();
    renderer.setSize(width, height);
};

/**
 * Advance the stack one frame. Task 2 fills the layer machinery in.
 *
 * @param {number} timestamp
 * @returns {void}
 */
const tick = (timestamp) => {
    if (stopped || disposed) {
        return;
    }

    updateStack(timestamp);
    renderer.render(scene, camera);

    frame = requestAnimationFrame(tick);
};

/**
 * Spawn, settle, sink and fade the digit layers. Filled in by the stack
 * animation task; the skeleton keeps a no-op so the loop contract holds.
 *
 * @param {number} _timestamp
 * @returns {void}
 */
const updateStack = (_timestamp) => {};

/**
 * Render a single settled frame (reduced motion / hidden-tab resume).
 *
 * @returns {void}
 */
const renderStaticFrame = () => {
    updateStack(performance.now());
    renderer.render(scene, camera);
};

/**
 * @returns {void}
 */
const startLoop = () => {
    if (stopped || disposed || rafActive) {
        return;
    }

    rafActive = true;
    lastSpawnAt = performance.now() - SPAWN_INTERVAL_MS;
    frame = requestAnimationFrame(tick);
};

/**
 * @returns {void}
 */
const stopLoop = () => {
    rafActive = false;
    cancelAnimationFrame(frame);
};

/** @returns {void} */
const handleVisibility = () => {
    if (document.hidden) {
        stopLoop();

        return;
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        renderStaticFrame();

        return;
    }

    startLoop();
};

onMounted(async () => {
    if (!host.value || !stage.value) {
        return;
    }

    tokens = readTokens(stage.value);
    stopped = false;

    // Lazy: only the landing page pays for three.
    three = await import('three');

    if (disposed) {
        return;
    }

    buildScene(Math.max(1, host.value.clientWidth), Math.max(1, host.value.clientHeight));

    observer = new ResizeObserver(resize);
    observer.observe(host.value);

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        renderStaticFrame();

        return;
    }

    startLoop();
    document.addEventListener('visibilitychange', handleVisibility);
});

onBeforeUnmount(() => {
    disposed = true;
    stopped = true;
    stopLoop();
    observer?.disconnect();
    document.removeEventListener('visibilitychange', handleVisibility);
    renderer?.dispose();
});
</script>

<template>
    <div ref="host" class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <div ref="stage" class="absolute inset-0" />
    </div>
</template>
