<script setup>
import { Head, Link } from '@inertiajs/vue3';
import LandingLayout from '@/Layouts/LandingLayout.vue';
import FinalCta from '@/Components/Landing/FinalCta.vue';

defineProps({
    fromPrice: { type: Number, required: true },
});

/**
 * Every line here is a description of how the product works today. If the code
 * changes, this page changes with it — a security page that overstates is worse
 * than no security page.
 */
const sections = [
    {
        key: 'isolation',
        title: 'Isolation',
        body: 'Every connection, pipeline, dataset and insight belongs to one workspace, and every user belongs to one workspace. Nothing is shared between workspaces, including the copilot’s view of your data.',
    },
    {
        key: 'credentials',
        title: 'Credentials',
        body: 'Connection credentials you supply are used only to reach the source you configured and for no other purpose. You can revoke a connection at any time, which stops further access. A read-only account on your side is enough — Syntexis does not need write access to your systems.',
    },
    {
        key: 'ai',
        title: 'AI processing',
        body: 'Answering a copilot question sends relevant excerpts of your data to an AI provider. A workspace can configure its own provider, and then only that provider is used. If it does not, the workspace uses Syntexis’s managed provider under a daily request cap, unless an admin turns managed AI off. With neither available the copilot is unavailable rather than quietly failing.',
    },
    {
        key: 'payments',
        title: 'Payments',
        body: 'Card details go to Stripe. We store plan and subscription status, not card numbers.',
    },
    {
        key: 'audit',
        title: 'Audit',
        body: 'Admins can see an audit log of actions on connections and pipelines, plus AI usage reporting per workspace.',
    },
];
</script>

<template>
    <Head title="Security">
        <meta
            name="description"
            content="How Syntexis handles your data: workspace isolation, connection credentials, AI processing and payments."
        />
    </Head>

    <LandingLayout>
        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-20 sm:px-8 sm:py-24">
                <h1 class="max-w-3xl text-[34px] leading-[1.05] font-extrabold tracking-[-0.04em] sm:text-[46px]">
                    How we handle your data.
                </h1>
                <p class="mt-5 max-w-xl text-[15px] leading-relaxed text-muted-foreground">
                    The short version: your data stays in your workspace, your credentials reach only
                    the source you pointed them at, and anything we send to an AI provider is chosen
                    by you.
                </p>
            </div>
        </section>

        <section class="border-b border-border">
            <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
                <div class="grid grid-cols-1 gap-10 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)] lg:gap-16">
                    <div>
                        <h2 class="text-[28px] leading-[1.1] font-extrabold tracking-[-0.035em] sm:text-[34px]">
                            What is true today.
                        </h2>
                        <p class="mt-4 text-[14.5px] leading-relaxed text-muted-foreground">
                            Written plainly, including the part we do not have yet — a security page
                            that only lists strengths is a page nobody should trust.
                        </p>
                    </div>

                    <dl class="divide-y divide-border border-y border-border">
                        <div
                            v-for="section in sections"
                            :key="section.key"
                            class="grid grid-cols-1 gap-2 py-6 sm:grid-cols-[minmax(0,10rem)_minmax(0,1fr)] sm:gap-6"
                        >
                            <dt class="text-[14px] font-bold tracking-[-0.015em]">{{ section.title }}</dt>
                            <dd class="max-w-xl text-[13.5px] leading-relaxed text-muted-foreground">
                                {{ section.body }}
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="mt-10 flex flex-col gap-4 border-t border-border pt-6 sm:flex-row sm:items-center sm:justify-between">
                    <p class="max-w-xl text-[13.5px] leading-relaxed text-muted-foreground">
                        <span class="font-semibold text-foreground">Reporting a concern.</span>
                        We do not hold SOC 2 or ISO 27001 yet. When we do, this page will say so.
                        Until then, ask us directly and we answer in writing.
                    </p>
                    <Link
                        :href="route('contact.show')"
                        class="inline-flex h-9 shrink-0 items-center justify-center rounded-md border border-border px-4 text-[13px] font-semibold transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                    >
                        Ask a security question
                    </Link>
                </div>
            </div>
        </section>

        <FinalCta :from-price="fromPrice" />
    </LandingLayout>
</template>
