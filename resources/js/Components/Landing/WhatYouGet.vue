<script setup>
import Icon from '@/Components/Ui/Icon.vue';
</script>

<template>
    <section class="border-b border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-28">
            <h2 class="max-w-xl text-[28px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[34px]">
                Once the data is flowing, three things stop being your job.
            </h2>

            <div class="mt-12 grid grid-cols-1 gap-x-10 gap-y-10 md:grid-cols-3">
                <article class="border-t-2 border-accent pt-5">
                    <Icon name="sparkles" :size="18" class="text-accent" />
                    <h3 class="mt-4 text-[15px] leading-snug font-bold tracking-[-0.015em]">
                        Reading the data
                    </h3>
                    <p class="mt-2 text-[13.5px] leading-relaxed text-muted-foreground">
                        Ask in plain language. The copilot answers from your own connections,
                        pipelines and metrics, and names what it used.
                    </p>
                </article>

                <article class="border-t-2 border-border pt-5">
                    <Icon name="grid" :size="18" class="text-muted-foreground" />
                    <h3 class="mt-4 text-[15px] leading-snug font-bold tracking-[-0.015em]">
                        Choosing the widgets
                    </h3>
                    <p class="mt-2 text-[13.5px] leading-relaxed text-muted-foreground">
                        The dashboard proposes a layout for the shape your data actually has, and
                        revises it as the data moves.
                    </p>
                </article>

                <article class="border-t-2 border-border pt-5">
                    <Icon name="bell" :size="18" class="text-muted-foreground" />
                    <h3 class="mt-4 text-[15px] leading-snug font-bold tracking-[-0.015em]">
                        Watching for breakage
                    </h3>
                    <p class="mt-2 text-[13.5px] leading-relaxed text-muted-foreground">
                        Failed runs and anomalous metrics arrive as named events with an owner, not
                        as a red dot you have to go hunting for.
                    </p>
                </article>
            </div>

            <!-- The copilot exchange, at scale: the one place the product speaks. -->
            <figure class="mt-14 border-l-2 border-accent pl-6 sm:pl-8">
                <blockquote class="max-w-2xl text-[19px] leading-[1.45] font-medium tracking-[-0.015em] sm:text-[22px]">
                    Two regions fell last month: West by 8.2% and DACH by 3.1%. West tracks a billing
                    failure on the 11th; DACH is seasonal and will recover in September.
                </blockquote>
                <figcaption class="mt-4 text-[12.5px] text-muted-foreground">
                    Syntexis copilot, asked <span class="font-medium text-foreground">“which regions lost revenue last month?”</span>
                </figcaption>
            </figure>
        </div>
    </section>
</template>
