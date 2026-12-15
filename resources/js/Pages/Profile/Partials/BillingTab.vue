<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import Icon from '@/Components/Ui/Icon.vue';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Ui/table';

const props = defineProps({
    plan: { type: String, default: 'free' },
    planLabel: { type: String, default: 'Free' },
    trial: { type: Object, default: null },
    plans: { type: Array, default: () => [] },
    limits: { type: Object, default: () => ({}) },
    usage: { type: Object, default: () => ({}) },
    billingConfigured: { type: Boolean, default: false },
    hasSubscription: { type: Boolean, default: false },
    renewalDate: { type: String, default: null },
    paymentMethod: { type: Object, default: null },
    invoices: { type: Array, default: () => [] },
    gatewaySubscription: { type: Object, default: null },
    /* Which non-Stripe gateways have credentials configured. */
    providers: { type: Object, default: () => ({ midtrans: false, crypto: false }) },
});

/*
 * Checkout runs through one of three gateways: Stripe (international cards),
 * Midtrans (QRIS, VA, e-wallets — true auto-debit recurring), or crypto via
 * NOWPayments (renewal-by-invoice: crypto cannot be auto-charged).
 */
const provider = ref('stripe');

const providerOptions = [
    { key: 'stripe', label: 'Card (Stripe)' },
    { key: 'midtrans', label: 'QRIS · VA · E-wallet' },
    { key: 'crypto', label: 'Crypto' },
];

function providerConfigured(key) {
    if (key === 'stripe') {
        return props.billingConfigured;
    }

    return Boolean(props.providers[key]);
}

function providerReady() {
    return providerConfigured(provider.value);
}

const meters = computed(() => [
    { key: 'connections', label: 'Connections', used: props.usage.connections ?? 0 },
    { key: 'pipelines', label: 'Pipelines', used: props.usage.pipelines ?? 0 },
    { key: 'records', label: 'Records', used: props.usage.records ?? 0 },
    { key: 'runs_per_month', label: 'Runs this month', used: props.usage.runs_this_month ?? 0 },
]);

function limitFor(key) {
    return props.limits[key] ?? null;
}

function percent(used, limit) {
    if (!limit) {
        return 0;
    }

    return Math.min(100, Math.round((used / limit) * 100));
}

function meterTone(used, limit) {
    if (!limit) {
        return 'bg-accent';
    }

    const ratio = used / limit;

    if (ratio >= 1) {
        return 'bg-destructive';
    }

    return ratio >= 0.8 ? 'bg-warning' : 'bg-accent';
}

function formatNumber(value) {
    return new Intl.NumberFormat('en-US').format(Number(value) || 0);
}

function buttonFor(planKey) {
    if (planKey === props.plan && !(props.trial?.active && !props.hasSubscription)) {
        return 'current';
    }

    if (props.hasSubscription) {
        return planKey === 'free' ? 'portal' : 'swap';
    }

    return planKey === 'free' ? 'none' : 'checkout';
}

function startCheckout(planKey) {
    router.post(route('billing.checkout'), { plan: planKey, provider: provider.value });
}

function cancelGateway() {
    router.post(route('billing.cancel-gateway'), { provider: props.gatewaySubscription.provider });
}

function renewCrypto(planKey) {
    router.post(route('billing.checkout'), { plan: planKey, provider: 'crypto' });
}

function switchPlan(planKey) {
    router.post(route('billing.swap'), { plan: planKey });
}

function openPortal() {
    window.location.href = route('billing.portal');
}

function declineTrial() {
    router.post(route('billing.trial.decline'));
}

function formatMoney(value) {
    return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 }).format(value);
}

function formatDate(value) {
    return value ? new Date(value).toLocaleDateString() : '—';
}

const gatewayStatusLabels = {
    pending: 'Awaiting payment',
    active: 'Active',
    canceling: 'Cancels at period end',
    canceled: 'Canceled',
    past_due: 'Payment failed',
    expired: 'Expired',
};

const renewalLabel = computed(() => (props.renewalDate ? formatDate(props.renewalDate) : 'Free forever'));

const paymentLabel = computed(() => {
    if (!props.paymentMethod?.last_four) {
        return 'No card on file';
    }

    return `${(props.paymentMethod.brand ?? 'card').toUpperCase()} ···· ${props.paymentMethod.last_four}`;
});
</script>

<template>
    <div class="space-y-4">
        <div v-if="!billingConfigured" class="mb-4">
            <div class="rounded-md border border-warning/30 bg-warning/10 px-4 py-3 text-xs text-warning">
                Billing is not configured. Add your Stripe test keys to <code class="font-mono">.env</code> to enable checkout and invoices.
            </div>
        </div>

        <Card v-if="trial">
            <CardHeader class="flex flex-row items-start justify-between space-y-0">
                <div>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">
                        {{ trial.active ? 'Pro trial' : 'Trial ended' }}
                    </CardTitle>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        <template v-if="trial.active">
                            {{ trial.daysLeft }} days left · ends {{ formatDate(trial.endsAt) }}
                        </template>
                        <template v-else>Subscribe to keep Pro, or continue on Free. Nothing is charged unless you subscribe.</template>
                    </p>
                </div>
                <Badge variant="outline" :class="trial.active ? 'border-transparent bg-accent/10 text-accent' : 'border-transparent bg-muted text-muted-foreground'">
                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ trial.active ? 'Trial' : 'Ended' }}
                </Badge>
            </CardHeader>
            <CardContent v-if="!trial.active" class="flex flex-wrap gap-2">
                <Button variant="outline" @click="declineTrial">Continue on Free</Button>
            </CardContent>
        </Card>

        <!-- Gateway subscription (Midtrans / crypto) -->
        <Card v-if="gatewaySubscription">
            <CardHeader class="flex flex-row items-start justify-between space-y-0">
                <div>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">
                        {{ gatewaySubscription.provider === 'midtrans' ? 'Midtrans subscription' : 'Crypto plan (NOWPayments)' }}
                    </CardTitle>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        {{ gatewaySubscription.planKeyLabel }} · period ends {{ formatDate(gatewaySubscription.period_ends_at) }}
                    </p>
                </div>
                <Badge variant="outline" class="border-transparent bg-accent/10 text-accent">
                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ gatewayStatusLabels[gatewaySubscription.status] ?? gatewaySubscription.status }}
                </Badge>
            </CardHeader>
            <CardContent class="flex flex-wrap gap-2">
                <template v-if="gatewaySubscription.status === 'active' || gatewaySubscription.status === 'canceling'">
                    <Button v-if="gatewaySubscription.provider === 'nowpayments'" variant="outline" @click="renewCrypto(gatewaySubscription.plan_key)">
                        <Icon name="refresh" :size="15" /> Renew with crypto
                    </Button>
                    <Button v-if="gatewaySubscription.status === 'active'" variant="ghost" class="text-destructive hover:text-destructive" @click="cancelGateway">
                        Cancel subscription
                    </Button>
                </template>
            </CardContent>
        </Card>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <!-- Current plan + usage -->
            <Card class="xl:col-span-2">
                <CardHeader class="flex flex-row items-start justify-between space-y-0">
                    <div>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">Current plan</CardTitle>
                        <p class="mt-0.5 text-xs text-muted-foreground">Renews {{ renewalLabel.toLowerCase() }}</p>
                    </div>
                    <Badge variant="outline" class="border-transparent bg-accent/10 text-accent">
                        <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ planLabel }}
                    </Badge>
                </CardHeader>
                <CardContent>
                    <dl class="space-y-4">
                        <div v-for="meter in meters" :key="meter.key">
                            <div class="mb-1.5 flex items-baseline justify-between gap-3">
                                <dt class="text-xs font-medium text-muted-foreground">{{ meter.label }}</dt>
                                <dd class="font-mono tabular-nums text-xs">
                                    {{ formatNumber(meter.used) }}
                                    <span class="text-muted-foreground">
                                        / {{ limitFor(meter.key) === null ? 'Unlimited' : formatNumber(limitFor(meter.key)) }}
                                    </span>
                                </dd>
                            </div>
                            <div v-if="limitFor(meter.key) !== null" class="h-1.5 overflow-hidden rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full transition-all"
                                    :class="meterTone(meter.used, limitFor(meter.key))"
                                    :style="{ width: `${percent(meter.used, limitFor(meter.key))}%` }"
                                />
                            </div>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            <!-- Payment method -->
            <Card>
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Payment method</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="font-mono tabular-nums text-sm">{{ paymentLabel }}</p>
                    <Button
                        variant="outline"
                        class="mt-4 w-full"
                        :disabled="!billingConfigured"
                        @click="openPortal"
                    >
                        <Icon name="card" :size="15" /> Manage payment method
                    </Button>
                    <p v-if="!billingConfigured" class="mt-2 text-[11px] text-muted-foreground">
                        Available once Stripe is configured.
                    </p>
                </CardContent>
            </Card>
        </div>

        <!-- Plan comparison -->
        <div v-if="!hasSubscription" class="mt-4 flex items-center gap-2">
            <span class="text-xs font-medium text-muted-foreground">Pay with</span>
            <div class="flex rounded-lg border border-border bg-muted/60 p-1">
                <button
                    v-for="option in providerOptions"
                    :key="option.key"
                    type="button"
                    class="rounded-md px-3 py-1 text-xs font-semibold transition-colors"
                    :class="provider === option.key ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                    @click="provider = option.key"
                >
                    {{ option.label }}
                </button>
            </div>
        </div>

        <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card
                v-for="option in plans"
                :key="option.key"
                :class="option.key === plan ? 'border-accent/40' : ''"
            >
                <CardHeader class="flex flex-row items-start justify-between space-y-0">
                    <div>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ option.label }}</CardTitle>
                        <p class="mt-1">
                            <span class="font-mono tabular-nums text-2xl font-bold tracking-[-0.04em]">{{ formatMoney(option.monthly) }}</span>
                            <span class="text-[11px] text-muted-foreground">/mo</span>
                        </p>
                    </div>
                    <Badge v-if="option.key === plan" variant="outline" class="border-transparent bg-muted text-muted-foreground">
                        {{ trial?.active && !hasSubscription ? 'Trial' : 'Current' }}
                    </Badge>
                </CardHeader>
                <CardContent>
                    <ul class="space-y-2 text-xs text-muted-foreground">
                        <li v-for="feature in option.features" :key="feature" class="flex gap-2">
                            <Icon name="check" :size="14" class="mt-0.5 shrink-0 text-success" />
                            {{ feature }}
                        </li>
                    </ul>

                    <Button
                        v-if="buttonFor(option.key) === 'checkout'"
                        class="mt-5 w-full"
                        :disabled="!providerReady()"
                        @click="startCheckout(option.key)"
                    >
                        Upgrade to {{ option.label }}
                    </Button>
                    <Button
                        v-else-if="buttonFor(option.key) === 'swap'"
                        class="mt-5 w-full"
                        :disabled="!billingConfigured"
                        @click="switchPlan(option.key)"
                    >
                        Switch to {{ option.label }}
                    </Button>
                    <Button
                        v-else-if="buttonFor(option.key) === 'portal'"
                        variant="outline"
                        class="mt-5 w-full"
                        :disabled="!billingConfigured"
                        @click="openPortal"
                    >
                        Manage in portal
                    </Button>
                    <Button v-else-if="buttonFor(option.key) === 'current'" variant="outline" class="mt-5 w-full" disabled>
                        Current plan
                    </Button>
                </CardContent>
            </Card>
        </div>

        <!-- Invoices -->
        <Card class="mt-4 overflow-hidden">
            <CardHeader>
                <CardTitle class="text-sm font-bold tracking-[-0.015em]">Invoices</CardTitle>
            </CardHeader>
            <Table v-if="invoices.length">
                <TableHeader>
                    <TableRow>
                        <TableHead>Date</TableHead>
                        <TableHead>Amount</TableHead>
                        <TableHead>Status</TableHead>
                        <TableHead class="text-right">Invoice</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="invoice in invoices" :key="invoice.id">
                        <TableCell class="text-xs text-muted-foreground">{{ formatDate(invoice.date) }}</TableCell>
                        <TableCell class="font-mono tabular-nums">{{ formatMoney(invoice.amount) }}</TableCell>
                        <TableCell>
                            <Badge variant="outline" class="border-transparent bg-success/10 text-success">
                                <span class="h-1.5 w-1.5 rounded-full bg-current" /> {{ invoice.status }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right">
                            <a v-if="invoice.pdf_url" :href="invoice.pdf_url" class="text-xs font-semibold text-accent hover:opacity-80">PDF</a>
                            <span v-else class="text-xs text-muted-foreground">—</span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <EmptyState v-else icon="card" title="No invoices yet" description="Invoices appear here after your first paid billing period." />
        </Card>
    </div>
</template>
