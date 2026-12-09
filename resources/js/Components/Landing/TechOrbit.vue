<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { techStack } from './techStack.js';

/**
 * Elliptical 3D orbit for the databases and pipelines in the Syntexis stack.
 *
 * Positions are written straight to the DOM from a requestAnimationFrame loop
 * instead of through Vue state: ten nodes at 60fps should not queue ten
 * reactive renders per frame. Only hover/focus and drag are reactive.
 */

const TILT = (-7 * Math.PI) / 180;
const AUTO_SPEED = 0.22; // radians per second
const DRAG_SENSITIVITY = 0.0055; // radians per pixel dragged
const FRAME_MS = 1000 / 60;

const stage = ref(null);
const hovered = ref(-1);
const dragging = ref(false);
const failedIcons = ref([]);

const itemElements = [];
let radiusX = 360;
let radiusY = 110;
let angle = -0.35;
let autoWeight = 1;
let velocity = 0;
let lastTime = 0;
let frame = 0;
let pointerId = null;
let lastPointerX = 0;
let lastPointerAt = 0;
let reducedMotion = false;
let resizeObserver = null;

const setItemElement = (element, index) => {
    itemElements[index] = element;
};

const markFailed = (index) => {
    failedIcons.value[index] = true;
};

const initials = (name) => name.replace(/[^A-Za-z]/g, '').slice(0, 2).toUpperCase();

const paint = () => {
    const cosTilt = Math.cos(TILT);
    const sinTilt = Math.sin(TILT);

    itemElements.forEach((element, index) => {
        if (! element) {
            return;
        }

        const theta = angle + (index / techStack.length) * Math.PI * 2;
        const cos = Math.cos(theta);
        const sin = Math.sin(theta);

        // Rotate the ellipse in 2D; the marks themselves stay upright.
        const x = cos * radiusX * cosTilt - sin * radiusY * sinTilt;
        const y = cos * radiusX * sinTilt + sin * radiusY * cosTilt;

        const depth = (sin + 1) / 2;
        const isHovered = hovered.value === index;
        // The back of the ring should recede almost completely: a gentle linear
        // fade still reads as a solid ring, so weight the depth curve.
        const fade = Math.pow(depth, 1.9);
        const scale = 0.6 + 0.55 * depth + (isHovered ? 0.12 : 0);
        const opacity = 0.04 + 0.96 * fade;

        element.style.transform = `translate(-50%, -50%) translate3d(${x.toFixed(2)}px, ${y.toFixed(2)}px, 0) scale(${scale.toFixed(3)})`;
        element.style.opacity = opacity.toFixed(3);
        // The active node and its tooltip must clear every other node, not just
        // the ones behind it, or a front neighbour clips the badge.
        element.style.zIndex = String(isHovered ? 200 : Math.round(depth * 100));
    });
};

const layout = () => {
    const element = stage.value;

    if (! element) {
        return;
    }

    const width = element.clientWidth;

    radiusX = Math.max(118, Math.min(width * 0.36, 420));
    // Flatter than a true circle: the vertical radius follows the horizontal
    // one, so the ring keeps the same perspective at every viewport width. The
    // floor keeps the front node clear of the center label on phones, where the
    // whole ring is only ~250px wide.
    radiusY = Math.max(54, Math.min(radiusX * 0.27, 104));

    element.style.setProperty('--orbit-rx', `${radiusX.toFixed(1)}px`);
    element.style.setProperty('--orbit-ry', `${radiusY.toFixed(1)}px`);

    paint();
};

const tick = (now) => {
    const elapsed = lastTime ? Math.min(48, now - lastTime) : FRAME_MS;
    lastTime = now;

    if (! document.hidden && ! dragging.value) {
        const targetWeight = hovered.value >= 0 || reducedMotion ? 0 : 1;
        autoWeight += (targetWeight - autoWeight) * Math.min(1, elapsed / 180);

        // Inertia is an offset on top of the auto rotation, never a separate
        // mode. Switching modes when the fling decayed made the ring stall at
        // near-zero and then snap back to auto speed — the visible "break".
        angle += (AUTO_SPEED * autoWeight + velocity) * (elapsed / 1000);

        if (velocity !== 0) {
            velocity *= Math.pow(0.94, elapsed / FRAME_MS);

            if (Math.abs(velocity) < 0.002) {
                velocity = 0;
            }
        }

        paint();
    }

    frame = window.requestAnimationFrame(tick);
};

const handlePointerDown = (event) => {
    if (event.button !== undefined && event.button !== 0) {
        return;
    }

    dragging.value = true;
    pointerId = event.pointerId;
    lastPointerX = event.clientX;
    lastPointerAt = performance.now();
    velocity = 0;

    try {
        stage.value?.setPointerCapture(event.pointerId);
    } catch {
        // Pointer capture is best-effort; dragging still works without it.
    }
};

const handlePointerMove = (event) => {
    if (! dragging.value || event.pointerId !== pointerId) {
        return;
    }

    const now = performance.now();
    const deltaX = event.clientX - lastPointerX;
    const elapsed = Math.max(1, now - lastPointerAt);
    const deltaAngle = deltaX * DRAG_SENSITIVITY;

    angle += deltaAngle;
    velocity = Math.max(-8, Math.min(8, (deltaAngle / elapsed) * 1000));

    lastPointerX = event.clientX;
    lastPointerAt = now;

    paint();
};

const handlePointerUp = (event) => {
    if (event.pointerId !== pointerId) {
        return;
    }

    dragging.value = false;
    pointerId = null;

    // A flick that has been held still for a moment should not launch when the
    // finger lifts; decay the last measured velocity by the idle time.
    const idle = performance.now() - lastPointerAt;

    if (idle > 90) {
        velocity = 0;
    } else {
        velocity *= Math.max(0, 1 - idle / 90);
    }

    try {
        stage.value?.releasePointerCapture(event.pointerId);
    } catch {
        // Already released.
    }
};

const pause = (index) => {
    hovered.value = index;
};

const resume = () => {
    hovered.value = -1;
};

onMounted(() => {
    reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    layout();

    resizeObserver = new ResizeObserver(layout);

    if (stage.value) {
        resizeObserver.observe(stage.value);
    }

    lastTime = 0;
    frame = window.requestAnimationFrame(tick);
});

onBeforeUnmount(() => {
    window.cancelAnimationFrame(frame);
    resizeObserver?.disconnect();
});
</script>

<template>
    <div
        ref="stage"
        class="orbit-stage"
        :class="{ 'is-dragging': dragging }"
        role="group"
        aria-label="Databases and data pipelines in the Syntexis stack. Drag horizontally to rotate."
        @pointerdown="handlePointerDown"
        @pointermove="handlePointerMove"
        @pointerup="handlePointerUp"
        @pointercancel="handlePointerUp"
        @mouseleave="resume"
    >
        <div class="orbit-halo" aria-hidden="true" />
        <div class="orbit-ring" aria-hidden="true" />

        <div class="orbit-center" aria-hidden="true">
            <p class="orbit-center-title">Data <span>Stack</span></p>
        </div>

        <div
            v-for="(item, index) in techStack"
            :key="item.name"
            :ref="(element) => setItemElement(element, index)"
            class="orbit-item"
            :class="{ 'is-active': hovered === index }"
            :style="{ '--glow': item.glow }"
            :aria-label="`${item.fullName} — ${item.role}`"
            tabindex="0"
            @pointerenter="pause(index)"
            @pointerleave="resume"
            @focus="pause(index)"
            @blur="resume"
        >
            <span class="orbit-mark">
                <img
                    v-if="! failedIcons[index]"
                    :src="item.icon"
                    :alt="item.name"
                    :class="{ 'is-inverted': item.invert }"
                    draggable="false"
                    decoding="async"
                    @error="markFailed(index)"
                />
                <span v-else class="orbit-fallback">{{ initials(item.name) }}</span>
            </span>

            <span class="orbit-name">{{ item.name }}</span>
            <span class="orbit-role" role="tooltip">{{ item.fullName }} — {{ item.role }}</span>
        </div>
    </div>
</template>

<style scoped>
.orbit-stage {
    --orbit-line: color-mix(in oklab, var(--foreground) 16%, transparent);
    --orbit-ink: var(--foreground);
    --orbit-ink-soft: color-mix(in oklab, var(--foreground) 62%, transparent);
    position: relative;
    width: 100%;
    max-width: 1080px;
    height: clamp(250px, 30vw, 380px);
    margin: 2rem auto 0;
    cursor: grab;
    touch-action: pan-y;
    user-select: none;
    -webkit-user-select: none;
}

.orbit-stage.is-dragging {
    cursor: grabbing;
}

.orbit-halo {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 54%;
    aspect-ratio: 1;
    transform: translate(-50%, -50%);
    border-radius: 50%;
    background: radial-gradient(circle, color-mix(in srgb, var(--accent) 10%, transparent), transparent 68%);
    filter: blur(18px);
    pointer-events: none;
}

.orbit-ring {
    position: absolute;
    top: 50%;
    left: 50%;
    width: calc(var(--orbit-rx, 360px) * 2);
    height: calc(var(--orbit-ry, 110px) * 2);
    transform: translate(-50%, -50%) rotate(-7deg);
    border: 1px solid var(--orbit-line);
    border-radius: 50%;
    box-shadow:
        0 0 0 1px color-mix(in oklab, var(--foreground) 2%, transparent),
        0 0 60px color-mix(in srgb, var(--accent) 5%, transparent);
    pointer-events: none;
}

.orbit-center {
    position: absolute;
    top: 50%;
    left: 50%;
    z-index: 150;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.4rem;
    transform: translate(-50%, -50%);
    pointer-events: none;
    text-align: center;
}

.orbit-center-title {
    font-size: clamp(1.75rem, 3.4vw, 2.6rem);
    font-weight: 800;
    letter-spacing: -0.045em;
    line-height: 1;
    white-space: nowrap;
    color: var(--orbit-ink);
}

.orbit-center-title span {
    color: var(--accent);
}

.orbit-item {
    position: absolute;
    top: 50%;
    left: 50%;
    display: flex;
    flex-direction: column;
    align-items: center;
    width: max-content;
    max-width: 11rem;
    transform-origin: center;
    will-change: transform, opacity;
    outline: none;
}

.orbit-mark {
    display: grid;
    width: 52px;
    height: 52px;
    place-items: center;
    border: 1px solid transparent;
    border-radius: 15px;
    background: rgba(255, 255, 255, 0);
    transition:
        background 220ms ease,
        border-color 220ms ease,
        box-shadow 220ms ease;
}

.orbit-mark img {
    width: 38px;
    height: 38px;
    object-fit: contain;
    filter: drop-shadow(0 6px 14px rgba(20, 22, 26, 0.16));
    transition: filter 220ms ease;
}

.orbit-mark img.is-inverted {
    filter: drop-shadow(0 6px 14px rgba(20, 22, 26, 0.16));
}

:global(.dark) .orbit-mark img.is-inverted {
    filter: invert(1) drop-shadow(0 6px 14px rgba(0, 0, 0, 0.45));
}

.orbit-fallback {
    font-family: 'JetBrains Mono', ui-monospace, monospace;
    font-size: 14px;
    font-weight: 700;
    letter-spacing: 0.02em;
    color: var(--orbit-ink-soft);
}

.orbit-name {
    margin-top: 0.35rem;
    font-size: 12.5px;
    font-weight: 600;
    letter-spacing: -0.015em;
    white-space: nowrap;
    color: color-mix(in oklab, var(--foreground) 84%, transparent);
    text-shadow: 0 1px 10px var(--background);
    transition: color 220ms ease;
}

.orbit-role {
    position: absolute;
    top: calc(100% + 0.45rem);
    left: 50%;
    padding: 0.3rem 0.55rem;
    transform: translate(-50%, -4px);
    border: 1px solid color-mix(in srgb, var(--glow) 35%, var(--border));
    border-radius: 999px;
    background: var(--card);
    box-shadow:
        0 10px 30px color-mix(in oklab, var(--foreground) 14%, transparent),
        0 0 22px color-mix(in srgb, var(--glow) 16%, transparent);
    font-size: 10.5px;
    font-weight: 500;
    letter-spacing: 0.01em;
    white-space: nowrap;
    color: var(--card-foreground);
    opacity: 0;
    pointer-events: none;
    transition:
        opacity 180ms ease,
        transform 220ms ease;
}

.orbit-item.is-active .orbit-mark {
    border-color: color-mix(in srgb, var(--glow) 45%, var(--border));
    background: color-mix(in oklab, var(--foreground) 4%, transparent);
    box-shadow:
        0 0 0 1px color-mix(in srgb, var(--glow) 26%, transparent),
        0 0 30px color-mix(in srgb, var(--glow) 28%, transparent);
}

.orbit-item.is-active .orbit-mark img {
    filter: drop-shadow(0 0 14px color-mix(in srgb, var(--glow) 75%, transparent));
}

.orbit-item.is-active .orbit-mark img.is-inverted {
    filter: drop-shadow(0 0 14px color-mix(in srgb, var(--glow) 75%, transparent));
}

:global(.dark) .orbit-item.is-active .orbit-mark img.is-inverted {
    filter: invert(1) drop-shadow(0 0 14px color-mix(in srgb, var(--glow) 75%, transparent));
}

.orbit-item.is-active .orbit-name {
    color: var(--foreground);
}

.orbit-item.is-active .orbit-role {
    transform: translate(-50%, 0);
    opacity: 1;
}

.orbit-item:focus-visible .orbit-mark {
    border-color: rgba(233, 105, 79, 0.7);
    box-shadow: 0 0 0 3px rgba(233, 105, 79, 0.25);
}

@media (max-width: 640px) {
    .orbit-stage {
        height: 250px;
        margin-top: 1.5rem;
    }

    .orbit-mark {
        width: 42px;
        height: 42px;
        border-radius: 12px;
    }

    .orbit-mark img {
        width: 30px;
        height: 30px;
    }

    .orbit-name {
        font-size: 11px;
    }

    .orbit-role {
        font-size: 10px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .orbit-mark,
    .orbit-mark img,
    .orbit-name,
    .orbit-role {
        transition: none;
    }
}
</style>
