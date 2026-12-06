<script setup>
import { Link } from '@inertiajs/vue3';
import HeroNumberField from '@/Components/Landing/HeroNumberField.vue';

defineProps({
    /** Lowest paid monthly price, from config — never hardcoded here. */
    fromPrice: { type: Number, required: true },
});
</script>

<template>
    <section class="hero-surface relative isolate overflow-clip">
        <HeroNumberField :on-dark="false" />

        <!-- Legibility scrim: the field stays visible on the right, the copy sits on ink. -->
        <div class="hero-scrim absolute inset-0" aria-hidden="true" />

        <div class="relative mx-auto flex w-full max-w-6xl flex-col justify-center px-5 py-20 sm:px-8 sm:py-24 lg:min-h-[560px] lg:py-28">
            <div class="max-w-[34rem]">
                <h1 class="hero-head text-[42px] leading-[1.02] font-extrabold tracking-[-0.045em] sm:text-[58px] lg:text-[66px]">
                    Insights,<br />
                    not dashboards.
                </h1>

                <p class="hero-lede mt-6 max-w-md text-[16px] leading-relaxed">
                    Connect your sources. Run your pipelines. Syntexis surfaces what matters before
                    you think to look.
                </p>

                <div class="mt-9 flex flex-wrap items-center gap-3">
                    <a
                        :href="route('register')"
                        class="inline-flex h-11 items-center justify-center rounded-md bg-accent px-6 text-[14.5px] font-semibold text-accent-foreground transition-opacity hover:opacity-90 focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-foreground focus-visible:outline-none"
                    >
                        Start free
                    </a>
                    <Link
                        :href="route('contact.show')"
                        class="hero-ghost inline-flex h-11 items-center justify-center rounded-md border px-6 text-[14.5px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-foreground focus-visible:outline-none"
                    >
                        Talk to us
                    </Link>
                </div>

                <p class="hero-foot mt-5 text-[12.5px]">
                    Free forever, no card. Paid plans from ${{ fromPrice }}/month.
                </p>
            </div>
        </div>
    </section>
</template>

<style scoped>
/*
 * The hero sits on the page surface and lets the digit field carry the
 * contrast, so it reads as the opening of the same light page rather than a
 * separate dark block.
 */
.hero-surface {
    background: var(--background);
    color: var(--foreground);
}

.hero-scrim {
    background: linear-gradient(
        100deg,
        var(--background) 0%,
        var(--background) 34%,
        color-mix(in oklab, var(--background) 88%, transparent) 52%,
        color-mix(in oklab, var(--background) 22%, transparent) 78%,
        transparent 100%
    );
}

.hero-head {
    color: var(--foreground);
}

.hero-lede {
    color: var(--muted-foreground);
}

.hero-foot {
    color: var(--muted-foreground);
}

.hero-ghost {
    border-color: var(--border);
    color: var(--foreground);
}

.hero-ghost:hover {
    border-color: color-mix(in oklab, var(--foreground) 34%, transparent);
    background: color-mix(in oklab, var(--foreground) 5%, transparent);
}

/*
 * On phones the field would run straight through the lede and the buttons, so
 * it is fenced into the upper right: the copy below reads on clean paper.
 */
@media (max-width: 639px) {
    .hero-scrim {
        background:
            linear-gradient(180deg, transparent 0%, transparent 30%, var(--background) 58%, var(--background) 100%),
            linear-gradient(100deg, var(--background) 0%, var(--background) 42%, transparent 94%);
    }
}
</style>
