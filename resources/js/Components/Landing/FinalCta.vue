<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <section class="border-t border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                <p class="max-w-md text-[19px] leading-snug font-bold tracking-[-0.02em] sm:text-[21px]">
                    Your data is already telling you something.
                </p>

                <div class="flex shrink-0 items-center gap-2.5">
                    <a
                        :href="route('register')"
                        class="inline-flex h-10 items-center justify-center rounded-md bg-primary px-5 text-[14px] font-semibold text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        Start free
                    </a>
                    <Link
                        :href="route('contact.show')"
                        class="inline-flex h-10 items-center justify-center rounded-md border border-border px-5 text-[14px] font-semibold transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        Talk to us
                    </Link>
                </div>
            </div>
        </div>
    </section>
</template>
