<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useTour } from '../../lib/useTour';
import TourCard from './TourCard.vue';
import TourCursor from './TourCursor.vue';

const tour = useTour();

const rect = ref(null);
const cursor = ref({ x: 0, y: 0 });
const cursorVisible = ref(false);
const clicking = ref(false);
const waiting = ref(false);
const cardStyle = ref({});
const cardRef = ref(null);
const cardReady = ref(false);
const pageUrl = ref(typeof window === 'undefined' ? '/' : `${window.location.pathname}${window.location.search}`);

let tracker = null;
let waitTimer = null;
let clickTimer = null;
let selectorTimer = null;
let reloadTimer = null;
let actionHandler = null;
let offNavigate = null;
let reloads = 0;
let scrolled = false;

const step = computed(() => tour.current.value);

const path = computed(() => {
    try {
        return new URL(pageUrl.value, window.location.origin).pathname;
    } catch {
        return pageUrl.value;
    }
});

function clearTimers() {
    clearTimeout(waitTimer);
    clearTimeout(clickTimer);
    clearInterval(selectorTimer);
    clearTimeout(reloadTimer);
    waitTimer = null;
    clickTimer = null;
    selectorTimer = null;
    reloadTimer = null;
    clearActionListener();
}

function clearActionListener() {
    if (actionHandler !== null) {
        document.removeEventListener('click', actionHandler, true);
        actionHandler = null;
    }
}

function pulseClick() {
    clearTimeout(clickTimer);
    clicking.value = false;
    clickTimer = setTimeout(() => {
        clicking.value = true;
        clickTimer = setTimeout(() => (clicking.value = false), 1000);
    }, 480);
}

function markWaiting() {
    if (waitTimer !== null || waiting.value) {
        return;
    }

    waitTimer = setTimeout(() => {
        waiting.value = true;
        waitTimer = null;
    }, 1100);
}

function targetElement() {
    if (!step.value?.target) {
        return null;
    }

    const nodes = document.querySelectorAll(step.value.target);

    for (const node of nodes) {
        const bounds = node.getBoundingClientRect();

        if (bounds.width > 0 && bounds.height > 0) {
            return node;
        }
    }

    return nodes[0] ?? null;
}

function trackTarget() {
    if (!tour.state.open) {
        return;
    }

    const element = targetElement();

    if (element) {
        const bounds = element.getBoundingClientRect();

        if (bounds.width || bounds.height) {
            if (!scrolled) {
                scrolled = true;

                if (bounds.top < 90 || bounds.bottom > window.innerHeight - 90) {
                    element.scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
            }

            const next = {
                x: bounds.left - 6,
                y: bounds.top - 6,
                w: bounds.width + 12,
                h: bounds.height + 12,
            };

            if (
                !rect.value ||
                Math.abs(rect.value.x - next.x) > 0.5 ||
                Math.abs(rect.value.y - next.y) > 0.5 ||
                Math.abs(rect.value.w - next.w) > 0.5 ||
                Math.abs(rect.value.h - next.h) > 0.5
            ) {
                rect.value = next;
            }

            clearTimeout(waitTimer);
            waitTimer = null;
            waiting.value = false;

            if (!cursorVisible.value) {
                cursorVisible.value = true;
                pulseClick();
            }

            cursor.value = { x: next.x + next.w / 2, y: next.y + next.h / 2 };
        } else {
            markWaiting();
        }
    } else {
        rect.value = null;
        cursorVisible.value = false;

        if (step.value?.target) {
            markWaiting();
        } else {
            clearTimeout(waitTimer);
            waitTimer = null;
            waiting.value = false;
        }
    }
}

function startTracking() {
    trackTarget();

    if (tracker === null) {
        tracker = setInterval(trackTarget, 110);
    }
}

function stopTracking() {
    if (tracker !== null) {
        clearInterval(tracker);
        tracker = null;
    }
}

function cardTransition() {
    return cardReady.value
        ? 'left 380ms cubic-bezier(0.22, 1, 0.36, 1), top 380ms cubic-bezier(0.22, 1, 0.36, 1)'
        : 'none';
}

function placeCard() {
    const margin = 16;
    const gap = 18;
    const viewportWidth = window.innerWidth;
    const viewportHeight = window.innerHeight;
    const width = Math.min(364, viewportWidth - margin * 2);
    const height = cardRef.value?.$el?.offsetHeight ?? 250;

    if (!rect.value) {
        cardStyle.value = {
            left: `${Math.max(margin, (viewportWidth - width) / 2)}px`,
            top: `${Math.max(margin, (viewportHeight - height) / 2)}px`,
            width: `${width}px`,
            transition: cardTransition(),
        };

        cardReady.value = true;

        return;
    }

    const target = rect.value;
    const right = target.x + target.w;
    const bottom = target.y + target.h;
    const spaces = {
        right: viewportWidth - right - gap - margin,
        left: target.x - gap - margin,
        bottom: viewportHeight - bottom - gap - margin,
        top: target.y - gap - margin,
    };

    const preference = { right: 'right', left: 'left', bottom: 'bottom', top: 'top' }[step.value?.placement] ?? 'bottom';
    const order = [preference, 'right', 'bottom', 'left', 'top'];

    let left = (viewportWidth - width) / 2;
    let top = viewportHeight - height - margin;

    for (const side of order) {
        if (side === 'right' && spaces.right >= width) {
            left = right + gap;
            top = target.y + target.h / 2 - height / 2;
            break;
        }

        if (side === 'left' && spaces.left >= width) {
            left = target.x - gap - width;
            top = target.y + target.h / 2 - height / 2;
            break;
        }

        if (side === 'bottom' && spaces.bottom >= height) {
            left = target.x + target.w / 2 - width / 2;
            top = bottom + gap;
            break;
        }

        if (side === 'top' && spaces.top >= height) {
            left = target.x + target.w / 2 - width / 2;
            top = target.y - gap - height;
            break;
        }
    }

    cardStyle.value = {
        left: `${Math.min(Math.max(left, margin), viewportWidth - width - margin)}px`,
        top: `${Math.min(Math.max(top, margin), viewportHeight - height - margin)}px`,
        width: `${width}px`,
        transition: cardTransition(),
    };

    cardReady.value = true;
}

function startReloadPolling(selector) {
    clearTimeout(reloadTimer);
    reloads = 0;

    const attempt = () => {
        if (!tour.state.open || reloads >= 6) {
            return;
        }

        if (reloads > 0 && document.querySelector(selector)) {
            tour.state.pending = null;

            return;
        }

        reloads += 1;
        // A same-page reload that waits for the step's DOM is not a navigation:
        // opt out of the global view transition so it never cross-fades.
        router.reload({ preserveScroll: true, viewTransition: false });
        reloadTimer = setTimeout(attempt, 2200);
    };

    reloadTimer = setTimeout(attempt, 1400);
}

function bindActionTrigger() {
    clearActionListener();

    const advance = step.value?.advanceOn;

    if (!advance?.reload) {
        return;
    }

    const selector = step.value?.target;

    actionHandler = (event) => {
        if (!selector || !(event.target instanceof Element) || !event.target.closest(selector)) {
            return;
        }

        tour.state.pending = advance.selector;
        startReloadPolling(advance.selector);
    };

    document.addEventListener('click', actionHandler, true);
}

function watchAdvance() {
    clearInterval(selectorTimer);
    clearTimeout(reloadTimer);
    reloads = 0;

    const advance = step.value?.advanceOn;

    if (!advance || !tour.state.open) {
        return;
    }

    if (advance.url) {
        const matcher = advance.url instanceof RegExp ? advance.url : new RegExp(advance.url);
        const armed = tour.state.armedPath ?? path.value;

        if (path.value !== armed && matcher.test(path.value)) {
            tour.next();

            return;
        }
    }

    if (advance.selector) {
        const alreadyPresent = document.querySelector(advance.selector) !== null;
        let advanced = false;

        const check = () => {
            if (!tour.state.open || advanced) {
                return;
            }

            const present = document.querySelector(advance.selector) !== null;

            if (present && (!alreadyPresent || tour.state.pending)) {
                advanced = true;
                clearInterval(selectorTimer);
                clearTimeout(reloadTimer);
                tour.state.pending = null;
                tour.next();
            }
        };

        check();
        selectorTimer = setInterval(check, 350);
        bindActionTrigger();

        if (tour.state.pending === advance.selector) {
            startReloadPolling(advance.selector);
        }
    }
}

function onKeydown(event) {
    if (!tour.state.open) {
        return;
    }

    if (event.key === 'Escape') {
        tour.dismiss();
    } else if (event.key === 'ArrowRight') {
        tour.next();
    } else if (event.key === 'ArrowLeft') {
        tour.prev();
    }
}

function onResize() {
    placeCard();
}

function navigateToStep() {
    if (!tour.state.open || !step.value) {
        return;
    }

    const href = step.value.href?.();

    if (!href) {
        return;
    }

    try {
        const destination = new URL(href, window.location.origin).pathname;
        const advance = step.value.advanceOn;

        if (advance?.url) {
            const matcher = advance.url instanceof RegExp ? advance.url : new RegExp(advance.url);

            if (matcher.test(path.value)) {
                return;
            }
        }

        if (destination !== path.value) {
            router.visit(href, { preserveScroll: true, preserveState: true });
        }
    } catch {
        // Ignore malformed hrefs and keep the tour on the current page.
    }
}

watch(
    () => step.value?.id,
    async () => {
        const hasTarget = Boolean(step.value?.target);

        if (!hasTarget) {
            rect.value = null;
            cursorVisible.value = false;
        }

        waiting.value = false;
        clicking.value = false;
        scrolled = false;
        reloads = 0;
        clearTimers();

        if (tour.state.open) {
            if (tour.state.pending && tour.state.pending !== step.value?.advanceOn?.selector) {
                tour.state.pending = null;
            }

            startTracking();
            navigateToStep();
            watchAdvance();
        }

        await nextTick();
        placeCard();

        if (hasTarget) {
            pulseClick();
        }
    },
    { immediate: true }
);

watch(rect, async () => {
    await nextTick();
    placeCard();
});

watch(waiting, async () => {
    await nextTick();
    placeCard();
});

watch(
    () => tour.state.open,
    (open) => {
        if (open) {
            startTracking();
            navigateToStep();
            watchAdvance();
            nextTick(placeCard);
        } else {
            stopTracking();
            clearTimers();
            cardReady.value = false;
        }
    },
    { immediate: true }
);

watch(
    () => pageUrl.value,
    () => {
        watchAdvance();
    }
);

onMounted(() => {
    offNavigate = router.on('navigate', (event) => {
        const url = event?.detail?.page?.url;

        if (typeof url === 'string') {
            pageUrl.value = url;
        }
    });

    pageUrl.value = `${window.location.pathname}${window.location.search}`;
    window.addEventListener('keydown', onKeydown);
    window.addEventListener('resize', onResize);
});

onBeforeUnmount(() => {
    if (typeof offNavigate === 'function') {
        offNavigate();
        offNavigate = null;
    }

    window.removeEventListener('keydown', onKeydown);
    window.removeEventListener('resize', onResize);
    stopTracking();
    clearTimers();
});
</script>

<template>
    <Teleport to="body">
        <div v-if="tour.state.open && step" class="pointer-events-none fixed inset-0 z-[90]">
            <div
                v-if="rect"
                class="absolute rounded-[10px] border-2 border-white/70"
                :style="{
                    left: `${rect.x}px`,
                    top: `${rect.y}px`,
                    width: `${rect.w}px`,
                    height: `${rect.h}px`,
                    boxShadow: '0 0 0 9999px rgba(9, 9, 11, 0.58)',
                    transition:
                        'left 320ms cubic-bezier(0.22, 1, 0.36, 1), top 320ms cubic-bezier(0.22, 1, 0.36, 1), width 320ms cubic-bezier(0.22, 1, 0.36, 1), height 320ms cubic-bezier(0.22, 1, 0.36, 1)',
                    willChange: 'left, top, width, height',
                }"
            />
            <div v-else class="absolute inset-0 bg-black/60" />

            <TourCursor
                :x="cursor.x"
                :y="cursor.y"
                :visible="cursorVisible"
                :clicking="clicking"
            />

            <TourCard
                ref="cardRef"
                :step="step"
                :index="tour.state.index"
                :total="tour.total"
                :is-last="tour.isLast.value"
                :waiting="waiting"
                :style="cardStyle"
                @next="tour.next()"
                @prev="tour.prev()"
                @dismiss="tour.dismiss()"
            />
        </div>
    </Teleport>
</template>
