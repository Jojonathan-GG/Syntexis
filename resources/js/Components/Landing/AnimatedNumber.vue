<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    value: { type: Number, required: true },
    decimals: { type: Number, default: 0 },
    prefix: { type: String, default: '' },
    suffix: { type: String, default: '' },
    duration: { type: Number, default: 1100 },
});

const element = ref(null);
const current = ref(0);
const hasStarted = ref(false);
let observer;
let frame;

const formatted = computed(() =>
    new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: props.decimals,
        maximumFractionDigits: props.decimals,
    }).format(current.value)
);

function animate() {
    const start = performance.now();
    const from = 0;
    const to = props.value;

    function tick(now) {
        const progress = Math.min((now - start) / props.duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        current.value = from + (to - from) * eased;

        if (progress < 1) {
            frame = requestAnimationFrame(tick);
        } else {
            current.value = to;
        }
    }

    frame = requestAnimationFrame(tick);
}

onMounted(() => {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        current.value = props.value;
        return;
    }

    observer = new IntersectionObserver(
        (entries) => {
            if (entries[0]?.isIntersecting && !hasStarted.value) {
                hasStarted.value = true;
                animate();
                observer.disconnect();
            }
        },
        { threshold: 0.4 }
    );

    if (element.value) {
        observer.observe(element.value);
    }
});

onBeforeUnmount(() => {
    observer?.disconnect();
    cancelAnimationFrame(frame);
});
</script>

<template>
    <span ref="element" class="tabular-nums">{{ prefix }}{{ formatted }}{{ suffix }}</span>
</template>
