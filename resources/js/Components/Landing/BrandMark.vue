<script setup>
defineProps({
    size: { type: [Number, String], default: 36 },
    glow: { type: Boolean, default: false },
});
</script>

<template>
    <span
        class="relative inline-flex shrink-0 items-center justify-center rounded-[0.7rem] bg-gradient-to-br from-indigo-500 via-indigo-600 to-violet-600 text-white ring-1 ring-inset ring-white/25"
        :class="glow ? 'shadow-[0_10px_30px_-8px_rgba(99,102,241,0.9)]' : 'shadow-[0_8px_24px_-12px_rgba(99,102,241,0.8)]'"
        :style="{ width: `${size}px`, height: `${size}px` }"
    >
        <svg
            :width="Number(size) * 0.62"
            :height="Number(size) * 0.62"
            viewBox="0 0 32 32"
            fill="none"
            aria-hidden="true"
        >
            <path d="M16 4.5 27 10l-11 5.5L5 10l11-5.5Z" fill="currentColor" fill-opacity="0.95" />
            <path d="M5 15.5 16 21l11-5.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" opacity="0.72" />
            <path d="M5 21 16 26.5 27 21" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" opacity="0.42" />
        </svg>
    </span>
</template>
