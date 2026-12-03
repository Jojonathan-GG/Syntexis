<script setup>
import AppShell from '@/Layouts/AppShell.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import AvatarForm from './Partials/AvatarForm.vue';
import AppearanceForm from './Partials/AppearanceForm.vue';
import NotificationsForm from './Partials/NotificationsForm.vue';
import SessionsSection from './Partials/SessionsSection.vue';
import { Head, usePage } from '@inertiajs/vue3';

import PageHeader from '@/Components/Ui/PageHeader.vue';
import { Card, CardContent } from '@/Components/Ui/card';
import { Separator } from '@/Components/Ui/separator';

const props = defineProps({
    mustVerifyEmail: { type: Boolean },
    status: { type: String },
    avatarSwatches: { type: Array, default: () => [] },
    notifications: { type: Object, default: () => ({ run_failures: false, weekly_digest: false }) },
    sessions: { type: Array, default: () => [] },
    currentSessionId: { type: String, default: '' },
});

const user = usePage().props.auth.user;

const currentTheme = document.documentElement.classList.contains("dark") ? "dark" : "light";
</script>

<template>
    <Head title="Profile" />

    <AppShell>
        <PageHeader
            eyebrow="Account"
            title="Profile"
            subtitle="Manage your identity, appearance, security and notifications."
        />

        <div class="mx-auto max-w-3xl space-y-4">
            <Card>
                <CardContent class="space-y-6 p-6">
                    <UpdateProfileInformationForm
                        :must-verify-email="mustVerifyEmail"
                        :status="status"
                    />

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
                    <UpdatePasswordForm />
                </CardContent>
            </Card>

            <Card>
                <CardContent class="p-6">
                    <SessionsSection :sessions="sessions" :current-session-id="currentSessionId" />
                </CardContent>
            </Card>

            <Card>
                <CardContent class="p-6">
                    <NotificationsForm :initial="notifications" />
                </CardContent>
            </Card>

            <Card>
                <CardContent class="p-6">
                    <DeleteUserForm />
                </CardContent>
            </Card>
        </div>
    </AppShell>
</template>
