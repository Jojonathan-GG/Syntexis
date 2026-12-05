<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';

defineProps({
    plans: { type: Array, required: true },
});
</script>

<template>
    <section id="pricing" class="border-t border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div class="max-w-xl">
                    <h2 class="text-[26px] leading-[1.15] font-extrabold tracking-[-0.03em] sm:text-[32px]">
                        Priced per workspace, not per seat.
                    </h2>
                    <p class="mt-3 text-[14.5px] leading-relaxed text-muted-foreground">
                        Start on Free and stay there if it fits. Move up when you need more connections,
                        more records, or more runs.
                    </p>
                </div>

                <p class="inline-flex shrink-0 items-center gap-2 rounded-[4px] border border-border bg-card px-2.5 py-1.5">
                    <Icon name="check" :size="12" class="text-success" />
                    <span class="text-[12px] font-semibold">Free forever, no card.</span>
                </p>
            </div>

            <div class="mt-10 grid grid-cols-1 gap-4 md:grid-cols-3">
                <article
                    v-for="(plan, index) in plans"
                    :key="plan.key"
                    class="flex flex-col rounded-md border bg-card p-5"
                    :class="index === 1 ? 'border-accent/45 ring-1 ring-accent/15' : 'border-border'"
                >
                    <div class="flex items-baseline justify-between gap-2">
                        <h3 class="text-[15px] font-bold tracking-[-0.015em]">{{ plan.label }}</h3>
                        <span
                            v-if="index === 1"
                            class="rounded-[4px] bg-accent/10 px-1.5 py-0.5 text-[10px] font-bold text-accent"
                        >
                            Most picked
                        </span>
                    </div>

                    <p class="mt-3 flex items-baseline gap-1">
                        <span class="font-mono text-[30px] leading-none font-bold tracking-[-0.04em] tabular-nums">
                            ${{ plan.monthly }}
                        </span>
                        <span class="text-[12px] font-medium text-muted-foreground">/mo</span>
                    </p>

                    <ul class="mt-5 flex-1 space-y-2">
                        <li
                            v-for="feature in plan.features"
                            :key="feature"
                            class="flex items-start gap-2 text-[13px] leading-snug text-muted-foreground"
                        >
                            <Icon name="check" :size="13" class="mt-0.5 text-success" />
                            <span>{{ feature }}</span>
                        </li>
                    </ul>

                    <a
                        :href="route('register')"
                        class="mt-6 inline-flex h-9 items-center justify-center rounded-md px-4 text-[13.5px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                        :class="
                            index === 1
                                ? 'bg-accent text-accent-foreground hover:bg-accent/90'
                                : 'border border-border bg-background text-foreground hover:bg-secondary'
                        "
                    >
                        Start free
                    </a>
                </article>
            </div>

            <div class="mt-5 flex flex-col gap-3 rounded-md border border-border bg-secondary/50 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <p class="text-[13.5px] font-semibold">Running something bigger?</p>
                    <p class="mt-0.5 text-[12.5px] text-muted-foreground">
                        Enterprise covers unlimited workspaces, SSO, and a support agreement — quoted per team.
                    </p>
                </div>
                <Link
                    :href="route('contact.show')"
                    class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-border bg-background px-4 text-[13.5px] font-semibold transition-colors hover:bg-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                >
                    Talk to us
                </Link>
            </div>
        </div>
    </section>
</template>
