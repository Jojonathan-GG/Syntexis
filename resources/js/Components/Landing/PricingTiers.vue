<script setup>
import { Link } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';

defineProps({
    plans: { type: Array, required: true },
});
</script>

<template>
    <section id="pricing" class="border-b border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-28">
            <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)] lg:gap-16">
                <div>
                    <h2 class="text-[28px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[34px]">
                        Priced per workspace, not per seat.
                    </h2>
                    <p class="mt-4 text-[14.5px] leading-relaxed text-muted-foreground">
                        Free fits a single person and always will. Move up when you need more
                        connections, more records, or more runs.
                    </p>
                    <p class="mt-6 inline-flex items-center gap-2 rounded-[4px] border border-border px-2.5 py-1.5">
                        <Icon name="check" :size="12" class="text-success" />
                        <span class="text-[12px] font-semibold">Free forever, no card.</span>
                    </p>
                </div>

                <!-- Price as the structural element: three sizes of the same number. -->
                <div class="grid grid-cols-1 gap-px overflow-hidden rounded-md border border-border bg-border sm:grid-cols-3">
                    <article
                        v-for="plan in plans"
                        :key="plan.key"
                        class="flex flex-col bg-card p-5"
                    >
                        <h3 class="text-[13px] font-bold tracking-[-0.01em]">{{ plan.label }}</h3>

                        <p class="mt-4 flex items-baseline gap-1">
                            <span class="font-mono text-[34px] leading-none font-bold tracking-[-0.045em] tabular-nums">
                                ${{ plan.monthly }}
                            </span>
                            <span class="text-[11.5px] font-medium text-muted-foreground">/mo</span>
                        </p>

                        <ul class="mt-5 flex-1 space-y-2">
                            <li
                                v-for="feature in plan.features"
                                :key="feature"
                                class="flex items-start gap-2 text-[12.5px] leading-snug text-muted-foreground"
                            >
                                <Icon name="check" :size="12" class="mt-0.5 shrink-0 text-success" />
                                <span>{{ feature }}</span>
                            </li>
                        </ul>

                        <a
                            :href="route('register')"
                            class="mt-6 inline-flex h-9 items-center justify-center rounded-md text-[13px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                            :class="
                                plan.key === 'pro_plus'
                                    ? 'bg-accent text-accent-foreground hover:opacity-90'
                                    : 'border border-border hover:bg-secondary'
                            "
                        >
                            Start free
                        </a>
                    </article>
                </div>
            </div>

            <div class="mt-10 flex flex-col gap-4 border-t border-border pt-6 sm:flex-row sm:items-center sm:justify-between">
                <p class="max-w-xl text-[13.5px] leading-relaxed text-muted-foreground">
                    <span class="font-semibold text-foreground">Running something bigger?</span>
                    Enterprise covers unlimited workspaces, SSO, and a support agreement — quoted
                    per team.
                </p>
                <div class="flex shrink-0 flex-wrap items-center gap-2.5 self-start">
                    <Link
                        :href="route('pricing.index')"
                        class="inline-flex h-9 items-center justify-center rounded-md bg-primary px-4 text-[13px] font-semibold text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        Compare all plans
                    </Link>
                    <Link
                        :href="route('contact.show')"
                        class="inline-flex h-9 items-center justify-center rounded-md border border-border px-4 text-[13px] font-semibold transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        Talk to us
                    </Link>
                </div>
            </div>
        </div>
    </section>
</template>
