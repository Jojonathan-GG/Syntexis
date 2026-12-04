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
import PageHeader from '@/Components/Ui/PageHeader.vue';
import { Card, CardContent } from '@/Components/Ui/card';
import { Separator } from '@/Components/Ui/separator';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/Components/Ui/tabs';

const props = defineProps({
    mustVerifyEmail: { type: Boolean },
    status: { type: String },
    avatarSwatches: { type: Array, default: () => [] },
    notifications: { type: Object, default: () => ({ run_failures: false, weekly_digest: false }) },
    sessions: { type: Array, default: () => [] },
    currentSessionId: { type: String, default: '' },
    activeTab: { type: String, default: 'profile' },
    billing: { type: Object, default: () => ({}) },
    admin: { type: Object, default: () => ({}) },
});

const user = usePage().props.auth.user;
const isAdmin = computed(() => user?.role === 'admin');
const currentTheme = document.documentElement.classList.contains('dark') ? 'dark' : 'light';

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
                            <UpdateProfileInformationForm :must-verify-email="mustVerifyEmail" :status="status" />
                            <Separator />
                            <AvatarForm :swatches="avatarSwatches" :current="user.avatar_color" />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent class="p-6">
                            <AppearanceForm :current="currentTheme" />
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
                <TabsContent v-if="isAdmin" value="admin">
                    <AdminTab v-bind="admin" />
                </TabsContent>
            </Tabs>
        </div>
    </AppShell>
</template>
