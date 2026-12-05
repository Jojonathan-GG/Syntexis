<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';

defineProps({
    fromPrice: { type: Number, required: true },
});
</script>

<template>
    <section class="finale-surface relative isolate overflow-clip">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
            <div class="max-w-2xl">
                <h2 class="finale-head text-[30px] leading-[1.08] font-extrabold tracking-[-0.04em] sm:text-[40px]">
                    Your data is already telling you something.
                </h2>
                <p class="finale-lede mt-4 text-[15px] leading-relaxed">
                    Connect one source and see what Syntexis finds. It takes about four minutes,
                    and the free plan does not ask for a card.
                </p>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <a
                        :href="route('register')"
                        class="inline-flex h-11 items-center justify-center rounded-md bg-accent px-6 text-[14.5px] font-semibold text-accent-foreground transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-foreground focus-visible:outline-none"
                    >
                        Start free
                    </a>
                    <Link
                        :href="route('contact.show')"
                        class="finale-ghost inline-flex h-11 items-center justify-center gap-2 rounded-md border px-6 text-[14.5px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-foreground focus-visible:outline-none"
                    >
                        Talk to us
                        <Icon name="chevron-right" :size="14" />
                    </Link>
                </div>

                <p class="finale-foot mt-5 text-[12.5px]">
                    Paid plans from ${{ fromPrice }}/month. Cancel whenever.
                </p>
            </div>
        </div>
    </section>
</template>

<style scoped>
.finale-surface {
    background: var(--foreground);
    color: var(--background);
}

.finale-head {
    color: var(--background);
}

.finale-lede {
    color: color-mix(in oklab, var(--background) 66%, transparent);
}

.finale-foot {
    color: color-mix(in oklab, var(--background) 50%, transparent);
}

.finale-ghost {
    border-color: color-mix(in oklab, var(--background) 26%, transparent);
    color: var(--background);
}

.finale-ghost:hover {
    border-color: color-mix(in oklab, var(--background) 46%, transparent);
    background: color-mix(in oklab, var(--background) 8%, transparent);
}
</style>
