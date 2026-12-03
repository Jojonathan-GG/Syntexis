<script setup>
import AppShell from '@/Layouts/AppShell.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/Components/Ui/PageHeader.vue';
import { Card, CardContent } from '@/Components/Ui/card';
import { Separator } from '@/Components/Ui/separator';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});
</script>

<template>
    <Head title="Profile" />

    <AppShell>
        <PageHeader
            eyebrow="Account"
            title="Profile"
            subtitle="Manage your identity, password and account."
        />

        <div class="mx-auto max-w-3xl space-y-4">
            <Card>
                <CardContent class="p-6">
                    <UpdateProfileInformationForm
                        :must-verify-email="mustVerifyEmail"
                        :status="status"
                        class="max-w-xl"
                    />
                </CardContent>
            </Card>

            <Separator />

            <Card>
                <CardContent class="p-6">
                    <UpdatePasswordForm class="max-w-xl" />
                </CardContent>
            </Card>

            <Separator />

            <Card>
                <CardContent class="p-6">
                    <DeleteUserForm class="max-w-xl" />
                </CardContent>
            </Card>
        </div>
    </AppShell>
</template>
