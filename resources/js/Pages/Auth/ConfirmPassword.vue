<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Label } from '@/Components/Ui/label';

const form = useForm({
    password: '',
});

const submit = () => {
    form.post(route('password.confirm'), {
        onFinish: () => form.reset(),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Confirm Password" />

        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#e9694f]">Secure area</p>
        <h1 class="mt-1.5 text-2xl font-extrabold tracking-[-0.03em]">Confirm your password</h1>
        <p class="mt-1.5 text-sm text-[#f2f1ee]/60">
            This is a secure area of the application. Please confirm your password before continuing.
        </p>

        <form class="mt-7 space-y-4" @submit.prevent="submit">
            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="password">Password</Label>
                <input id="password" v-model="form.password" type="password" class="uv-input" required autocomplete="current-password" autofocus />
                <p v-if="form.errors.password" class="mt-1 text-xs text-[#e05252]">{{ form.errors.password }}</p>
            </div>

            <button type="submit" class="uv-button" :disabled="form.processing">
                {{ form.processing ? 'Confirming...' : 'Confirm' }}
            </button>
        </form>
    </GuestLayout>
</template>
