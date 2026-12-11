<script setup>
import { useReveal } from '@/lib/motion';

defineProps({
    plans: { type: Array, required: true },
});

const rows = [
    { key: 'connections', label: 'Source connections' },
    { key: 'pipelines', label: 'Pipelines' },
    { key: 'records', label: 'Canonical records' },
    { key: 'runs_per_month', label: 'Pipeline runs / month' },
];

function format(value) {
    return value === null || value === undefined ? 'Unlimited' : new Intl.NumberFormat('en-US').format(value);
}

const { el, revealed } = useReveal();
</script>

<template>
    <section class="border-b border-border">
        <div class="mx-auto w-full max-w-6xl px-5 py-16 sm:px-8 sm:py-20">
            <div
                ref="el"
                class="reveal"
                :class="{ 'is-revealed': revealed }"
            >
                <h2 class="text-[24px] leading-[1.1] font-extrabold tracking-[-0.03em] sm:text-[30px]">
                    What each plan allows
                </h2>
                <p class="mt-3 max-w-xl text-[14px] leading-relaxed text-muted-foreground">
                    Same product on every plan - the limits are what change. Numbers come straight
                    from the plans we bill on.
                </p>

                <div class="mt-8 overflow-x-auto rounded-md border border-border">
                    <table class="w-full min-w-[640px] border-collapse text-left">
                        <thead>
                            <tr class="border-b border-border bg-muted/50">
                                <th scope="col" class="px-4 py-3 text-[11px] font-bold uppercase tracking-widest text-muted-foreground">
                                    Limit
                                </th>
                                <th
                                    v-for="plan in plans"
                                    :key="plan.key"
                                    scope="col"
                                    class="px-4 py-3 text-[12px] font-bold"
                                    :class="plan.key === 'pro' ? 'bg-accent/[0.06]' : ''"
                                >
                                    {{ plan.label }}
                                    <span class="ml-1 font-mono text-[11px] font-medium text-muted-foreground tabular-nums">
                                        ${{ plan.monthly }}/mo
                                    </span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in rows"
                                :key="row.key"
                                class="border-b border-border last:border-b-0"
                            >
                                <th scope="row" class="px-4 py-3 text-[12.5px] font-medium text-muted-foreground">
                                    {{ row.label }}
                                </th>
                                <td
                                    v-for="plan in plans"
                                    :key="plan.key"
                                    class="px-4 py-3 font-mono text-[12.5px] tabular-nums"
                                    :class="plan.key === 'pro' ? 'bg-accent/[0.06] font-semibold' : ''"
                                >
                                    {{ format(plan.limits[row.key]) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</template>
