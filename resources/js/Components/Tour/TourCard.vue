<script setup>
import Icon from '../Ui/Icon.vue';

const props = defineProps({
    step: { type: Object, required: false, default: null },
    index: { type: Number, default: 0 },
    total: { type: Number, default: 0 },
    isLast: { type: Boolean, default: false },
    waiting: { type: Boolean, default: false },
    style: { type: Object, default: () => ({}) },
});

defineEmits(['next', 'prev', 'dismiss']);

const primaryLabel = () => {
    if (props.isLast) {
        return 'Tutup tur';
    }

    return props.step?.nextLabel ?? 'Lanjut';
};
</script>

<template>
    <div
        v-if="step"
        class="pointer-events-auto fixed z-[97] overflow-hidden rounded-xl border border-border bg-card text-foreground shadow-[0_24px_60px_-12px_rgba(0,0,0,0.45)]"
        :style="style"
        role="dialog"
        aria-live="polite"
        aria-label="Panduan pemakaian"
    >
        <div class="h-1 w-full bg-muted">
            <div
                class="h-1 bg-accent transition-[width] duration-500"
                :style="{ width: `${Math.round(((index + 1) / total) * 100)}%` }"
            />
        </div>

        <div :key="step.id" class="tour-card-body p-5">
            <div class="flex items-start justify-between gap-3">
                <p class="font-mono text-[10px] font-semibold uppercase tracking-[0.18em] text-muted-foreground">
                    Langkah {{ index + 1 }} / {{ total }}
                </p>
                <button
                    type="button"
                    class="-mr-1 -mt-1 rounded-md p-1 text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    aria-label="Tutup panduan"
                    @click="$emit('dismiss')"
                >
                    <Icon name="x" :size="15" />
                </button>
            </div>

            <h2 class="mt-2 text-base font-bold tracking-[-0.02em]">
                {{ step.title }}
            </h2>

            <p class="mt-2 text-[13px] leading-relaxed text-muted-foreground">
                {{ step.body }}
            </p>

            <template v-if="waiting">
                <p class="mt-3 flex items-start gap-2 text-[11px] font-medium text-accent">
                    <span class="mt-1 h-1.5 w-1.5 shrink-0 animate-pulse rounded-full bg-accent" />
                    {{ step.waitingHint ?? 'Elemen untuk langkah ini belum muncul di halaman.' }}
                </p>
                <p class="mt-1.5 pl-3.5 text-[11px] leading-relaxed text-muted-foreground">
                    Klik <span class="font-semibold text-foreground">Lanjut</span> untuk melewati langkah ini,
                    atau <span class="font-semibold text-foreground">Kembali</span> untuk mengulang langkah sebelumnya.
                </p>
            </template>

            <p
                v-else-if="step.advanceOn"
                class="mt-3 text-[11px] font-medium text-muted-foreground"
            >
                <span class="flex items-center gap-2">
                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-accent" />
                    Lakukan langkah di atas — tur lanjut otomatis.
                </span>
                <span class="mt-1.5 block pl-3.5 text-[11px] font-normal leading-relaxed">
                    Tidak bisa melakukan langkahnya? Klik
                    <span class="font-semibold text-foreground">Lanjut</span> untuk melewati.
                </span>
            </p>

            <div class="mt-4 flex items-center justify-between gap-2">
                <button
                    type="button"
                    class="text-xs font-medium text-muted-foreground transition hover:text-foreground"
                    @click="$emit('dismiss')"
                >
                    Lewati tur
                </button>

                <div class="flex items-center gap-2">
                    <button
                        v-if="index > 0"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-md border border-border px-2.5 py-1.5 text-xs font-medium transition hover:bg-muted"
                        @click="$emit('prev')"
                    >
                        <Icon name="chevron-left" :size="13" /> Kembali
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-md bg-primary px-3 py-1.5 text-xs font-semibold text-primary-foreground transition hover:opacity-90"
                        @click="$emit('next')"
                    >
                        {{ primaryLabel() }}
                        <Icon v-if="!isLast" name="chevron-right" :size="13" />
                        <Icon v-else name="check" :size="13" />
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.tour-card-body {
    animation: tour-card-in 240ms cubic-bezier(0.22, 1, 0.36, 1) both;
}

@keyframes tour-card-in {
    from {
        opacity: 0;
        transform: translateY(6px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>
