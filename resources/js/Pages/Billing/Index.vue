<script setup>
import AppShell from '@/Layouts/AppShell.vue';
import PageHeader from '@/Components/Ui/PageHeader.vue';
import EmptyState from '@/Components/Ui/EmptyState.vue';

defineProps({
    plan: { type: String, default: 'free' },
    planLabel: { type: String, default: 'Free' },
    plans: { type: Array, default: () => [] },
    limits: { type: Object, default: () => ({}) },
    usage: { type: Object, default: () => ({}) },
    billingConfigured: { type: Boolean, default: false },
    hasSubscription: { type: Boolean, default: false },
    renewalDate: { type: String, default: null },
    paymentMethod: { type: Object, default: null },
    invoices: { type: Array, default: () => [] },
});
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Workspace"
            title="Billing"
            subtitle="Your plan, usage and invoices."
        />

        <EmptyState
            icon="card"
            :title="`You are on the ${planLabel} plan`"
            description="Plan controls, usage meters and invoices are being wired up."
        />
    </AppShell>
</template>
