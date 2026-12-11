<script setup>
import AppShell from '@/Layouts/AppShell.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import AvatarForm from './Partials/AvatarForm.vue';
import AppearanceForm from './Partials/AppearanceForm.vue';
import NotificationsForm from './Partials/NotificationsForm.vue';
import SessionsSection from './Partials/SessionsSection.vue';
import AdminTab from './Partials/AdminTab.vue';
import BillingTab from './Partials/BillingTab.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import PageHeader from '@/Components/Ui/PageHeader.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';
import { Switch } from '@/Components/Ui/switch';
import { Separator } from '@/Components/Ui/separator';
import Icon from '@/Components/Ui/Icon.vue';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/Ui/tabs';

const props = defineProps({
    mustVerifyEmail: { type: Boolean },
    status: { type: String },
    avatarSwatches: { type: Array, default: () => [] },
    timezones: { type: Array, default: () => [] },
    notifications: { type: Object, default: () => ({ run_failures: false, weekly_digest: false }) },
    sessions: { type: Array, default: () => [] },
    currentSessionId: { type: String, default: '' },
    activeTab: { type: String, default: 'profile' },
    billing: { type: Object, default: () => ({}) },
    admin: { type: Object, default: () => ({}) },
    aiSettings: { type: Object, default: null },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
const isAdmin = computed(() => user.value?.role === 'admin');

const aiForm = useForm({
    provider: props.aiSettings?.provider ?? 'openai',
    base_url: props.aiSettings?.base_url ?? '',
    model: props.aiSettings?.model ?? '',
    api_key: '',
    is_enabled: props.aiSettings?.is_enabled ?? false,
    managed_disabled: props.aiSettings?.managed_disabled ?? false,
});

function saveAiSettings() {
    aiForm.put(route('ai.settings.update'), {
        preserveScroll: true,
        onSuccess: () => aiForm.reset('api_key'),
    });
}

// The switch reads "Use managed AI", so its checked state is the inverse of
// the stored managed_disabled flag (true = opted out).
const useManagedAi = computed({
    get: () => !aiForm.managed_disabled,
    set: (value) => {
        aiForm.managed_disabled = !value;
    },
});

function testAiConnection() {
    router.post(route('ai.test'), {}, { preserveScroll: true });
}

function badgeTone(tone) {
    return {
        success: 'border-transparent bg-success/10 text-success',
        warning: 'border-transparent bg-warning/10 text-warning',
        danger: 'border-transparent bg-destructive/10 text-destructive',
        info: 'border-transparent bg-muted text-muted-foreground',
    }[tone] ?? 'border-transparent bg-muted text-muted-foreground';
}

const tabs = computed(() => {
    const base = [
        { value: 'profile', label: 'Profile', icon: 'user' },
        { value: 'security', label: 'Security', icon: 'shield' },
        { value: 'notifications', label: 'Notifications', icon: 'bell' },
    ];

    if (isAdmin.value) {
        base.push({ value: 'billing', label: 'Billing', icon: 'card' });
        base.push({ value: 'admin', label: 'Admin', icon: 'grid' });
    }

    return base;
});
</script>

<template>
    <Head title="Settings" />

    <AppShell>
        <PageHeader
            eyebrow="Account"
            title="Settings"
            subtitle="Your identity, appearance, security and workspace administration."
        />

        <div class="mx-auto max-w-4xl">
            <Tabs :default-value="activeTab" class="space-y-4">
                <TabsList class="h-auto w-full flex-wrap justify-start gap-1 p-1">
                    <TabsTrigger
                        v-for="tab in tabs"
                        :key="tab.value"
                        :value="tab.value"
                        class="inline-flex items-center gap-2 px-3 py-2 text-xs font-semibold"
                    >
                        <Icon :name="tab.icon" :size="14" />
                        {{ tab.label }}
                    </TabsTrigger>
                </TabsList>

                <!-- Profile -->
                <TabsContent value="profile" class="space-y-4">
                    <Card>
                        <CardContent class="space-y-6 p-6">
                            <UpdateProfileInformationForm :must-verify-email="mustVerifyEmail" :status="status" :timezones="timezones" />
                            <Separator />
                            <AvatarForm
                                :swatches="avatarSwatches"
                                :current="user.avatar_color"
                                :avatar-url="user.avatar_url"
                                :name="user.name"
                            />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent class="p-6">
                            <AppearanceForm :current="user.theme ?? 'system'" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent class="p-6">
                            <DeleteUserForm />
                        </CardContent>
                    </Card>
                </TabsContent>

                <!-- Security -->
                <TabsContent value="security" class="space-y-4">
                    <Card>
                        <CardContent class="p-6">
                            <UpdatePasswordForm />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent class="p-6">
                            <SessionsSection :sessions="sessions" :current-session-id="currentSessionId" />
                        </CardContent>
                    </Card>
                </TabsContent>

                <!-- Notifications -->
                <TabsContent value="notifications">
                    <Card>
                        <CardContent class="p-6">
                            <NotificationsForm :initial="notifications" />
                        </CardContent>
                    </Card>
                </TabsContent>

                <!-- Billing (admins) -->
                <TabsContent v-if="isAdmin" value="billing">
                    <BillingTab v-bind="billing" />
                </TabsContent>

                <!-- Admin (admins) -->
                <TabsContent v-if="isAdmin" value="admin" class="space-y-4">
                    <AdminTab v-bind="admin" />

                    <!-- AI Copilot settings -->
                    <Card>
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

                                <div v-if="aiSettings?.managed_available" class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2">
                                    <label class="flex items-center gap-2 text-sm font-medium" for="ai-managed">
                                        <Switch id="ai-managed" v-model="useManagedAi" />
                                        Use managed AI (no API key required)
                                    </label>
                                    <p class="text-xs text-muted-foreground sm:col-span-2">
                                        Turn off to keep all workspace data away from Cloudflare-managed AI.
                                    </p>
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
                </TabsContent>
            </Tabs>
        </div>
    </AppShell>
</template>
