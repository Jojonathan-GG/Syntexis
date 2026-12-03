<script setup>
import GuestLayout from '@/Layouts/GuestLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Label } from '@/Components/Ui/label';
import { Button } from '@/Components/Ui/button';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Register" />

        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#e9694f]">Get started</p>
        <h1 class="mt-1.5 text-2xl font-extrabold tracking-[-0.03em]">Create your workspace</h1>
        <p class="mt-1.5 text-sm text-[#f2f1ee]/60">One workspace for every system you run.</p>

        <form class="mt-7 space-y-4" @submit.prevent="submit">
            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="name">Name</Label>
                <input id="name" v-model="form.name" type="text" class="uv-input" required autofocus autocomplete="name" />
                <p v-if="form.errors.name" class="mt-1 text-xs text-[#e05252]">{{ form.errors.name }}</p>
            </div>

            <div>
                <Label class="mb-2 block text-xs font-semibold text-[#f2f1ee]/70" for="email">Email</Label>
                <input id="email" v-model="form.email" type="email" class="uv-input" required autocomplete="username" />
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
                {{ form.processing ? 'Creating account...' : 'Create account' }}
            </button>

            <p class="text-center text-xs text-[#f2f1ee]/60">
                Already registered?
                <Link :href="route('login')" class="font-semibold text-[#e9694f] hover:text-[#f2f1ee]">Sign in</Link>
            </p>
        </form>
    </GuestLayout>
</template>
