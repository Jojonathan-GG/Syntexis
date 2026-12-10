<script setup>
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';
import { useCountUp, useReveal } from '@/lib/motion';

const props = defineProps({
    plan: { type: Object, required: true },
    featured: { type: Boolean, default: false },
    current: { type: Boolean, default: false },
    trialActive: { type: Boolean, default: false },
    authUser: { type: Boolean, default: false },
    subscribed: { type: Boolean, default: false },
    canManageBilling: { type: Boolean, default: false },
});

const { el, revealed } = useReveal();
const price = useCountUp(() => props.plan.monthly, { start: revealed });

const badge = computed(() => {
    if (props.current) {
        return props.trialActive && props.plan.key === 'pro' ? 'Current trial' : 'Current plan';
    }

    return props.featured ? '30-day trial' : null;
});

const cta = computed(() => {
    if (props.subscribed) {
        return { kind: 'link', label: 'Manage in billing', href: route('profile.edit', { tab: 'billing' }) };
    }

    if (props.current && !(props.trialActive && props.plan.key === 'pro')) {
        return { kind: 'disabled', label: 'Current plan' };
    }

    if (props.authUser && !props.canManageBilling) {
        return { kind: 'disabled', label: 'Ask your admin' };
    }

    if (props.authUser) {
        if (props.plan.key === 'free') {
            return props.trialActive
                ? { kind: 'decline', label: 'Continue on Free' }
                : { kind: 'disabled', label: 'Free plan' };
        }

        return {
            kind: 'checkout',
            label: props.trialActive && props.plan.key === 'pro' ? 'Subscribe to Pro' : `Subscribe to ${props.plan.label}`,
        };
    }

    return {
        kind: 'link',
        label: props.plan.key === 'pro' ? 'Start 30-day trial' : (props.plan.key === 'free' ? 'Start free' : `Choose ${props.plan.label}`),
        href: route('register'),
    };
});

function act() {
    if (cta.value.kind === 'checkout') {
        router.post(route('billing.checkout'), { plan: props.plan.key });
    } else if (cta.value.kind === 'decline') {
        router.post(route('billing.trial.decline'));
    }
}
</script>

<template>
    <article
        ref="el"
        class="reveal flex flex-col bg-card p-5"
        :class="[{ 'is-revealed': revealed }, featured ? 'bg-accent/[0.04]' : '']"
    >
        <div class="flex items-start justify-between gap-2">
            <h3 class="text-[13px] font-bold tracking-[-0.01em]">{{ plan.label }}</h3>
            <span
                v-if="badge"
                class="rounded-[4px] border px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wider"
                :class="featured || current ? 'border-accent/30 bg-accent/10 text-accent' : 'border-border text-muted-foreground'"
            >
                {{ badge }}
            </span>
        </div>

        <p class="mt-4 flex items-baseline gap-1">
            <span class="font-mono text-[34px] leading-none font-bold tracking-[-0.045em] tabular-nums">
                ${{ price }}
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

        <Link
            v-if="cta.kind === 'link'"
            :href="cta.href"
            class="mt-6 inline-flex h-9 items-center justify-center rounded-md text-[13px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none"
            :class="featured ? 'bg-accent text-accent-foreground hover:opacity-90' : 'border border-border hover:bg-secondary'"
        >
            {{ cta.label }}
        </Link>
        <button
            v-else
            type="button"
            class="mt-6 inline-flex h-9 items-center justify-center rounded-md text-[13px] font-semibold transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50"
            :class="featured ? 'bg-accent text-accent-foreground hover:opacity-90' : 'border border-border hover:bg-secondary'"
            :disabled="cta.kind === 'disabled'"
            @click="act"
        >
            {{ cta.label }}
        </button>
    </article>
</template>
