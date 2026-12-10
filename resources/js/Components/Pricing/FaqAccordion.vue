<script setup>
import { computed, ref } from 'vue';
import Icon from '@/Components/Ui/Icon.vue';
import { useReveal } from '@/lib/motion';

const props = defineProps({
    trialDays: { type: Number, default: 30 },
});

const items = computed(() => [
    {
        question: 'Do I need a card to start?',
        answer: `No. The ${props.trialDays}-day Pro trial starts when you create a workspace and never asks for a card.`,
    },
    {
        question: `What happens after ${props.trialDays} days?`,
        answer: 'You choose: subscribe to keep Pro, or continue on Free. Nothing is charged unless you subscribe.',
    },
    {
        question: 'What happens to my data on Free?',
        answer: "Everything stays. You keep your connections, pipelines and records; you just can't add beyond the Free limits, and runs pause once you pass the monthly cap.",
    },
    {
        question: 'Can I subscribe before the trial ends?',
        answer: 'Yes, at any time, to Pro, Pro Plus or Apex.',
    },
    {
        question: 'Who manages billing in my workspace?',
        answer: "Workspace admins. Other members can see the trial status but can't change it.",
    },
    {
        question: 'Can I change plans later?',
        answer: 'Yes. Swap or cancel from billing settings at any time.',
    },
]);

const openIndex = ref(0);

function toggle(index) {
    openIndex.value = openIndex.value === index ? null : index;
}

const { el, revealed } = useReveal();
</script>

<template>
    <section class="border-b border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
            <div
                ref="el"
                class="reveal grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,20rem)_minmax(0,1fr)] lg:gap-16"
                :class="{ 'is-revealed': revealed }"
            >
                <div>
                    <h2 class="text-[24px] leading-[1.1] font-extrabold tracking-[-0.03em] sm:text-[30px]">
                        Questions
                    </h2>
                    <p class="mt-3 text-[14px] leading-relaxed text-muted-foreground">
                        Short answers. If yours isn't here,
                        <a :href="route('contact.show')" class="font-semibold text-foreground underline underline-offset-2 hover:text-accent">
                            talk to us
                        </a>.
                    </p>
                </div>

                <div class="divide-y divide-border border-y border-border">
                    <div
                        v-for="(item, index) in items"
                        :key="item.question"
                    >
                        <button
                            :id="`faq-trigger-${index}`"
                            type="button"
                            class="flex w-full items-center justify-between gap-4 py-4 text-left transition-colors hover:text-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
                            :aria-expanded="openIndex === index"
                            :aria-controls="`faq-panel-${index}`"
                            @click="toggle(index)"
                        >
                            <span class="text-[14px] font-semibold">{{ item.question }}</span>
                            <Icon
                                name="chevron-down"
                                :size="15"
                                class="shrink-0 text-muted-foreground transition-transform duration-300"
                                :class="openIndex === index ? 'rotate-180' : ''"
                            />
                        </button>
                        <div
                            :id="`faq-panel-${index}`"
                            class="faq-panel"
                            :class="{ 'is-open': openIndex === index }"
                            role="region"
                            :aria-labelledby="`faq-trigger-${index}`"
                            :aria-hidden="openIndex !== index"
                        >
                            <div>
                                <p class="pb-4 pr-8 text-[13.5px] leading-relaxed text-muted-foreground">
                                    {{ item.answer }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
