<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LandingLayout from '@/Layouts/LandingLayout.vue';
import Icon from '@/Components/Ui/Icon.vue';

defineProps({
    needs: { type: Array, required: true },
});

const page = usePage();
const flashSuccess = computed(() => page.props.flash?.success ?? null);

const form = useForm({
    name: '',
    email: '',
    company: '',
    need: 'quote',
    message: '',
});

/**
 * @returns {void}
 */
const submit = () => {
    form.post(route('contact.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset('name', 'company', 'message'),
    });
};
</script>

<template>
    <Head title="Talk to us" />

    <LandingLayout>
        <section class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
            <div class="grid grid-cols-1 gap-12 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)] lg:gap-16">
                <div>
                    <h1 class="text-[32px] leading-[1.08] font-extrabold tracking-[-0.04em] sm:text-[40px]">
                        Tell us what you need.
                    </h1>
                    <p class="mt-4 text-[14.5px] leading-relaxed text-muted-foreground">
                        Teams get a written quote. If you're setting up a single workspace, say so
                        and we'll point you at the plan that fits rather than the biggest one.
                    </p>

                    <ul class="mt-8 space-y-3 border-t border-border pt-6">
                        <li class="flex items-start gap-3 text-[13.5px] text-muted-foreground">
                            <Icon name="check" :size="14" class="mt-0.5 shrink-0 text-success" />
                            A person replies, not an autoresponder.
                        </li>
                        <li class="flex items-start gap-3 text-[13.5px] text-muted-foreground">
                            <Icon name="check" :size="14" class="mt-0.5 shrink-0 text-success" />
                            Quotes are scoped to your actual sources, not a tier sheet.
                        </li>
                        <li class="flex items-start gap-3 text-[13.5px] text-muted-foreground">
                            <Icon name="check" :size="14" class="mt-0.5 shrink-0 text-success" />
                            No call required to get pricing.
                        </li>
                    </ul>
                </div>

                <div>
                    <div
                        v-if="flashSuccess"
                        class="mb-6 flex items-start gap-2.5 rounded-md border border-success/30 bg-success/[0.06] px-4 py-3"
                    >
                        <Icon name="check" :size="15" class="mt-0.5 shrink-0 text-success" />
                        <p class="text-[13.5px]">{{ flashSuccess }}</p>
                    </div>

                    <form class="space-y-5" @submit.prevent="submit">
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div>
                                <label for="name" class="mb-1.5 block text-[12.5px] font-semibold">
                                    Your name
                                </label>
                                <input
                                    id="name"
                                    v-model="form.name"
                                    type="text"
                                    autocomplete="name"
                                    class="h-10 w-full rounded-md border border-input bg-card px-3 text-[14px] transition-colors focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 focus-visible:outline-none"
                                    :class="form.errors.name ? 'border-destructive' : ''"
                                />
                                <p v-if="form.errors.name" class="mt-1 text-[12px] text-destructive">
                                    {{ form.errors.name }}
                                </p>
                            </div>

                            <div>
                                <label for="email" class="mb-1.5 block text-[12.5px] font-semibold">
                                    Work email
                                </label>
                                <input
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    autocomplete="email"
                                    class="h-10 w-full rounded-md border border-input bg-card px-3 text-[14px] transition-colors focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 focus-visible:outline-none"
                                    :class="form.errors.email ? 'border-destructive' : ''"
                                />
                                <p v-if="form.errors.email" class="mt-1 text-[12px] text-destructive">
                                    {{ form.errors.email }}
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <div>
                                <label for="company" class="mb-1.5 block text-[12.5px] font-semibold">
                                    Company
                                    <span class="font-normal text-muted-foreground">(optional)</span>
                                </label>
                                <input
                                    id="company"
                                    v-model="form.company"
                                    type="text"
                                    autocomplete="organization"
                                    class="h-10 w-full rounded-md border border-input bg-card px-3 text-[14px] transition-colors focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 focus-visible:outline-none"
                                />
                            </div>

                            <div>
                                <label for="need" class="mb-1.5 block text-[12.5px] font-semibold">
                                    What you're after
                                </label>
                                <select
                                    id="need"
                                    v-model="form.need"
                                    class="h-10 w-full rounded-md border border-input bg-card px-3 text-[14px] transition-colors focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 focus-visible:outline-none"
                                >
                                    <option v-for="option in needs" :key="option.value" :value="option.value">
                                        {{ option.label }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label for="message" class="mb-1.5 block text-[12.5px] font-semibold">
                                What are you trying to get out of your data?
                            </label>
                            <textarea
                                id="message"
                                v-model="form.message"
                                rows="6"
                                class="w-full rounded-md border border-input bg-card px-3 py-2.5 text-[14px] transition-colors focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/30 focus-visible:outline-none"
                                :class="form.errors.message ? 'border-destructive' : ''"
                            />
                            <p v-if="form.errors.message" class="mt-1 text-[12px] text-destructive">
                                {{ form.errors.message }}
                            </p>
                        </div>

                        <div class="flex items-center gap-4 pt-1">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="inline-flex h-10 items-center justify-center rounded-md bg-primary px-5 text-[14px] font-semibold text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none disabled:opacity-60"
                            >
                                {{ form.processing ? 'Sending…' : 'Send it' }}
                            </button>
                            <p class="text-[12px] text-muted-foreground">
                                We reply within one working day.
                            </p>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </LandingLayout>
</template>
