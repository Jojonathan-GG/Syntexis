<script setup>
import { computed } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AppShell from '../../Layouts/AppShell.vue';
import PageHeader from '../../Components/Ui/PageHeader.vue';
import EmptyState from '../../Components/Ui/EmptyState.vue';
import Icon from '../../Components/Ui/Icon.vue';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';
import { Switch } from '@/Components/Ui/switch';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';

const props = defineProps({
    organization: { type: Object, default: null },
    users: { type: Array, default: () => [] },
    auditLogs: { type: Array, default: () => [] },
    aiSettings: { type: Object, default: null },
});

const page = usePage();
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');

const aiForm = useForm({
    provider: props.aiSettings?.provider ?? 'openai',
    base_url: props.aiSettings?.base_url ?? '',
    model: props.aiSettings?.model ?? '',
    api_key: '',
    is_enabled: props.aiSettings?.is_enabled ?? false,
});

function saveAiSettings() {
    aiForm.put(route('ai.settings.update'), {
        preserveScroll: true,
        onSuccess: () => aiForm.reset('api_key'),
    });
}

function testAiConnection() {
    router.post(route('ai.test'), {}, { preserveScroll: true });
}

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

        <Card class="mt-4">
            <CardHeader>
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <CardTitle class="text-sm font-bold tracking-[-0.015em]">AI Copilot</CardTitle>
                        <p class="text-xs text-muted-foreground">
                            OpenAI-compatible provider used by the copilot. API keys are encrypted at rest.
                        </p>
                    </div>
                    <Badge variant="outline" :class="badgeTone(aiSettings?.configured ? 'success' : 'warning')">
                        {{ aiSettings?.configured ? 'Connected' : 'Not configured' }}
                    </Badge>
                </div>
            </CardHeader>
            <CardContent>
                <form v-if="isAdmin" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="saveAiSettings">
                    <div class="grid gap-2">
                        <Label for="ai-provider">Provider</Label>
                        <Input id="ai-provider" v-model="aiForm.provider" placeholder="openai" autocomplete="off" />
                        <p v-if="aiForm.errors.provider" class="text-xs text-destructive">{{ aiForm.errors.provider }}</p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="ai-model">Model</Label>
                        <Input id="ai-model" v-model="aiForm.model" placeholder="gpt-4o-mini" autocomplete="off" />
                        <p v-if="aiForm.errors.model" class="text-xs text-destructive">{{ aiForm.errors.model }}</p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="ai-base-url">Base URL</Label>
                        <Input id="ai-base-url" v-model="aiForm.base_url" placeholder="https://api.openai.com/v1" autocomplete="off" />
                        <p v-if="aiForm.errors.base_url" class="text-xs text-destructive">{{ aiForm.errors.base_url }}</p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="ai-api-key">API key</Label>
                        <Input
                            id="ai-api-key"
                            v-model="aiForm.api_key"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="aiSettings?.has_api_key ? '•••••••• (leave blank to keep)' : 'sk-…'"
                        />
                        <p v-if="aiForm.errors.api_key" class="text-xs text-destructive">{{ aiForm.errors.api_key }}</p>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4 sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm font-medium" for="ai-enabled">
                            <Switch id="ai-enabled" v-model="aiForm.is_enabled" />
                            Enabled
                        </label>
                        <div class="flex flex-wrap gap-2">
                            <Button type="button" variant="outline" :disabled="!aiSettings?.configured" @click="testAiConnection">
                                <Icon name="plug" :size="15" /> Test connection
                            </Button>
                            <Button type="submit" :disabled="aiForm.processing">
                                <Icon name="check" :size="15" /> Save settings
                            </Button>
                        </div>
                    </div>
                </form>
                <p v-else class="text-sm text-muted-foreground">Only workspace admins can change AI settings.</p>
            </CardContent>
        </Card>
    </AppShell>
</template>