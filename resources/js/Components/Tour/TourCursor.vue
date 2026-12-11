<script setup>
defineProps({
    x: { type: Number, default: 0 },
    y: { type: Number, default: 0 },
    visible: { type: Boolean, default: false },
    clicking: { type: Boolean, default: false },
});
</script>

<template>
    <div
        class="pointer-events-none fixed z-[96]"
        :style="{
            left: `${x}px`,
            top: `${y}px`,
            opacity: visible ? 1 : 0,
            transition:
                'left 640ms cubic-bezier(0.22, 1, 0.36, 1), top 640ms cubic-bezier(0.22, 1, 0.36, 1), opacity 220ms ease',
            willChange: 'left, top',
        }"
        aria-hidden="true"
    >
        <span class="absolute -left-2.5 -top-2.5 h-6 w-6 rounded-full bg-accent/25 blur-[3px]" />

        <span
            v-if="clicking"
            class="absolute -left-3.5 -top-3.5 h-8 w-8 animate-ping rounded-full border-2 border-accent/70"
        />

        <svg
            width="30"
            height="30"
            viewBox="0 0 24 24"
            class="relative -ml-[3px] -mt-[1px] drop-shadow-[0_3px_6px_rgba(0,0,0,0.35)]"
        >
            <path
                d="M3.5 1.8 3.5 20.2 8.9 15.2 12.4 22.2 15.6 20.6 12.1 13.8 19.2 13.2 Z"
                fill="#ffffff"
                stroke="#111827"
                stroke-width="1.3"
                stroke-linejoin="round"
            />
        </svg>
    </div>
</template>
