<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { Label } from '@/Components/Ui/label';
import { Input } from '@/Components/Ui/input';
import { Button } from '@/Components/Ui/button';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
    timezones: {
        type: Array,
        default: () => [],
    },
});

const user = usePage().props.auth.user;

const form = useForm({
    name: user.name,
    email: user.email,
    job_title: user.job_title ?? '',
    phone: user.phone ?? '',
    timezone: user.timezone ?? 'UTC',
    bio: user.bio ?? '',
});
</script>

<template>
    <section>
        <header>
            <h2 class="text-sm font-bold tracking-[-0.015em]">Profile information</h2>

            <p class="mt-1 text-xs text-muted-foreground">
                Update your account's profile information and email address.
            </p>
        </header>

        <form
            @submit.prevent="form.patch(route('profile.update'))"
            class="mt-6 space-y-4"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="name">Name</Label>

                    <Input
                        id="name"
                        type="text"
                        v-model="form.name"
                        required
                        autofocus
                        autocomplete="name"
                    />

                    <p v-if="form.errors.name" class="mt-1 text-xs text-destructive">{{ form.errors.name }}</p>
                </div>

                <div>
                    <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="email">Email</Label>

                    <Input
                        id="email"
                        type="email"
                        v-model="form.email"
                        required
                        autocomplete="username"
                    />

                    <p v-if="form.errors.email" class="mt-1 text-xs text-destructive">{{ form.errors.email }}</p>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="job-title">Job title</Label>

                    <Input
                        id="job-title"
                        type="text"
                        v-model="form.job_title"
                        maxlength="100"
                        autocomplete="organization-title"
                        placeholder="Data Engineer"
                    />

                    <p v-if="form.errors.job_title" class="mt-1 text-xs text-destructive">{{ form.errors.job_title }}</p>
                </div>

                <div>
                    <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="phone">Phone</Label>

                    <Input
                        id="phone"
                        type="tel"
                        v-model="form.phone"
                        maxlength="30"
                        autocomplete="tel"
                        placeholder="+62 812 3456 7890"
                    />

                    <p v-if="form.errors.phone" class="mt-1 text-xs text-destructive">{{ form.errors.phone }}</p>
                </div>
            </div>

            <div>
                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="timezone">Timezone</Label>

                <select
                    id="timezone"
                    v-model="form.timezone"
                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-base shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                >
                    <option v-for="zone in timezones" :key="zone" :value="zone">{{ zone }}</option>
                </select>

                <p class="mt-1 text-[11px] text-muted-foreground">Used for dates, schedules, and reports.</p>
                <p v-if="form.errors.timezone" class="mt-1 text-xs text-destructive">{{ form.errors.timezone }}</p>
            </div>

            <div>
                <Label class="mb-2 block text-xs font-semibold text-muted-foreground" for="bio">Bio</Label>

                <textarea
                    id="bio"
                    v-model="form.bio"
                    rows="4"
                    maxlength="500"
                    class="flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                    placeholder="A short description about you and your work."
                />

                <div class="mt-1 flex items-center justify-between gap-3">
                    <p v-if="form.errors.bio" class="text-xs text-destructive">{{ form.errors.bio }}</p>
                    <span class="ml-auto text-[11px] text-muted-foreground">{{ form.bio.length }}/500</span>
                </div>
            </div>

            <div v-if="mustVerifyEmail && user.email_verified_at === null">
                <p class="mt-2 text-sm text-muted-foreground">
                    Your email address is unverified.
                    <Link
                        :href="route('verification.send')"
                        method="post"
                        as="button"
                        class="text-sm font-semibold text-accent hover:opacity-80"
                    >
                        Click here to re-send the verification email.
                    </Link>
                </p>

                <div
                    v-show="status === 'verification-link-sent'"
                    class="mt-2 text-sm font-medium text-success"
                >
                    A new verification link has been sent to your email address.
                </div>
            </div>

            <div class="flex items-center gap-4">
                <Button type="submit" :disabled="form.processing">Save</Button>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-sm text-muted-foreground"
                    >
                        Saved.
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
