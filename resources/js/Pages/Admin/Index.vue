<script setup>
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Badge } from '@/Components/Ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';

defineProps({
    organization: { type: Object, default: null },
    users: { type: Array, default: () => [] },
    auditLogs: { type: Array, default: () => [] },
});

function formatDate(value) {
    return value ? new Date(value).toLocaleString() : '—';
}

function actionTone(action) {
    if (['created', 'ran', 'tested'].includes(action)) {
        return 'success';
    }
    if (['deleted'].includes(action)) {
        return 'danger';
    }

    return 'info';
}

function badgeTone(tone) {
    return {
        success: 'border-transparent bg-success/10 text-success',
        warning: 'border-transparent bg-warning/10 text-warning',
        danger: 'border-transparent bg-destructive/10 text-destructive',
        brand: 'border-transparent bg-accent/10 text-accent',
        info: 'border-transparent bg-muted text-muted-foreground',
    }[tone] ?? 'border-transparent bg-muted text-muted-foreground';
}
</script>

<template>
    <AppShell>
        <PageHeader
            eyebrow="Administration"
            title="Admin console"
            subtitle="Workspace, team access and the immutable activity trail."
        />

        <div class="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-3">
            <Card class="lg:col-span-2">
                <CardContent class="p-6">
                    <div class="flex items-start gap-4">
                        <span class="flex h-12 w-12 items-center justify-center rounded-md bg-primary text-lg font-bold text-primary-foreground">
                            {{ organization?.name?.slice(0, 1) ?? 'S' }}
                        </span>
                        <div class="flex-1">
                            <h2 class="text-base font-bold tracking-[-0.015em]">{{ organization?.name ?? 'Workspace' }}</h2>
                            <p class="text-xs text-muted-foreground">slug: {{ organization?.slug ?? '—' }}</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <Badge variant="outline" :class="badgeTone('brand')">{{ organization?.plan ?? 'starter' }} plan</Badge>
                                <Badge variant="outline" :class="badgeTone('info')">SSO ready</Badge>
                                <Badge variant="outline" :class="badgeTone('success')">
                                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> Audit enabled
                                </Badge>
                            </div>
                        </div>
                    </div>
                    <dl class="mt-6 grid grid-cols-2 gap-4 border-t border-border pt-5 text-xs sm:grid-cols-4">
                        <div><dt class="mb-2 block text-xs font-semibold text-muted-foreground">Members</dt><dd class="font-mono tabular-nums font-bold">{{ users.length }}</dd></div>
                        <div><dt class="mb-2 block text-xs font-semibold text-muted-foreground">Admins</dt><dd class="font-mono tabular-nums font-bold">{{ users.filter((u) => u.role === 'admin').length }}</dd></div>
                        <div><dt class="mb-2 block text-xs font-semibold text-muted-foreground">Timezone</dt><dd class="font-semibold">{{ organization?.settings?.timezone ?? 'UTC' }}</dd></div>
                        <div><dt class="mb-2 block text-xs font-semibold text-muted-foreground">Currency</dt><dd class="font-semibold">{{ organization?.settings?.currency ?? 'USD' }}</dd></div>
                    </dl>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Access policy</CardTitle>
                </CardHeader>
                <CardContent>
                    <ul class="space-y-3 text-xs text-muted-foreground">
                        <li class="flex gap-2"><Icon name="check" :size="14" class="mt-0.5 text-success" /> Every tenant-scoped query is isolated.</li>
                        <li class="flex gap-2"><Icon name="check" :size="14" class="mt-0.5 text-success" /> Credentials are encrypted at rest.</li>
                        <li class="flex gap-2"><Icon name="check" :size="14" class="mt-0.5 text-success" /> Destructive actions are recorded.</li>
                        <li class="flex gap-2"><Icon name="check" :size="14" class="mt-0.5 text-success" /> Two-factor authentication available.</li>
                    </ul>
                </CardContent>
            </Card>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <Card class="overflow-hidden">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Team members</CardTitle>
                </CardHeader>
                <div class="divide-y divide-border">
                    <div v-for="member in users" :key="member.id" class="flex items-center gap-3 px-5 py-3">
                        <span
                            class="flex h-9 w-9 items-center justify-center rounded-full text-xs font-bold text-white"
                            :style="{ background: member.avatar_color ?? 'var(--accent)' }"
                        >
                            {{ member.name?.slice(0, 1).toUpperCase() }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold">{{ member.name }}</p>
                            <p class="truncate text-[11px] text-muted-foreground">{{ member.email }}</p>
                        </div>
                        <Badge variant="outline" :class="badgeTone(member.role === 'admin' ? 'brand' : 'info')">{{ member.role }}</Badge>
                    </div>
                    <EmptyState v-if="!users.length" icon="user" title="No members" description="Invite your team to this workspace." />
                </div>
            </Card>

            <Card class="overflow-hidden">
                <CardHeader>
                    <CardTitle class="text-sm font-bold tracking-[-0.015em]">Audit trail</CardTitle>
                    <p class="text-xs text-muted-foreground">Most recent workspace events</p>
                </CardHeader>
                <div class="max-h-[520px] divide-y divide-border overflow-y-auto">
                    <div v-for="log in auditLogs" :key="log.id" class="flex items-start gap-3 px-5 py-3">
                        <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-accent" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs">{{ log.description }}</p>
                            <p class="mt-0.5 text-[10px] text-muted-foreground">{{ log.user?.name ?? 'System' }} · {{ formatDate(log.created_at) }}</p>
                        </div>
                        <Badge variant="outline" :class="badgeTone(actionTone(log.action))">{{ log.action }}</Badge>
                    </div>
                    <EmptyState v-if="!auditLogs.length" icon="clock" title="No activity" description="Workspace events will appear here." />
                </div>
            </Card>
        </div>
    </AppShell>
</template>