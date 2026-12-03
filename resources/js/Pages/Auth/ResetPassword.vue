<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { Label } from '@/Components/Ui/label';

const props = defineProps({
    email: {
        type: String,
        required: true,
    },
    token: {
        type: String,
        required: true,
    },
});

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Reset Password" />

        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#e9694f]">Account recovery</p>
        <h1 class="mt-1.5 text-2xl font-extrabold tracking-[-0.03em]">Choose a new password</h1>

        <form class="mt-7 space-y-4" @submit.prevent="submit">
            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="email">Email</Label>
                <input id="email" v-model="form.email" type="email" class="uv-input" required autofocus autocomplete="username" />
                <p v-if="form.errors.email" class="mt-1 text-xs text-[#e05252]">{{ form.errors.email }}</p>
            </div>

            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="password">Password</Label>
                <input id="password" v-model="form.password" type="password" class="uv-input" required autocomplete="new-password" />
                <p v-if="form.errors.password" class="mt-1 text-xs text-[#e05252]">{{ form.errors.password }}</p>
            </div>

            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="password_confirmation">Confirm password</Label>
                <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="uv-input" required autocomplete="new-password" />
                <p v-if="form.errors.password_confirmation" class="mt-1 text-xs text-[#e05252]">{{ form.errors.password_confirmation }}</p>
            </div>

            <button type="submit" class="uv-button" :disabled="form.processing">
                {{ form.processing ? 'Resetting...' : 'Reset password' }}
            </button>
        </form>
    </GuestLayout>
</template>
