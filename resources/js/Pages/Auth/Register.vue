<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import BrandLogo from '@/Components/Ui/BrandLogo.vue';
import { Button } from '@/Components/Ui/button';
import { Input } from '@/Components/Ui/input';
import { Label } from '@/Components/Ui/label';

const currentYear = new Date().getFullYear();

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
    <Head title="Register" />

    <div class="flex min-h-screen bg-background text-foreground">
        <!-- Form column -->
        <div class="relative flex flex-1 flex-col px-5 py-8 sm:px-8">
            <div class="flex items-center gap-2.5">
                <BrandLogo class="size-8 rounded-[5px]" />
                <p class="text-lg font-extrabold tracking-tight">Syntexis</p>
            </div>

            <div class="flex flex-1 items-center justify-center">
                <div class="w-full max-w-[26rem] py-12">
                    <p class="font-mono text-[10.5px] font-medium uppercase tracking-[0.18em] text-muted-foreground">
                        Get started
                    </p>
                    <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.04em]">Create your workspace</h1>
                    <p class="mt-2 text-[15px] leading-relaxed text-muted-foreground">
                        One workspace for every system you run.
                    </p>

                    <form class="mt-8 space-y-4" @submit.prevent="submit">
                        <div class="space-y-2">
                            <Label for="name">Name</Label>
                            <Input id="name" v-model="form.name" type="text" required autofocus autocomplete="name" />
                            <p v-if="form.errors.name" class="text-xs text-destructive">{{ form.errors.name }}</p>
                        </div>

                        <div class="space-y-2">
                            <Label for="email">Work email</Label>
                            <Input id="email" v-model="form.email" type="email" required autocomplete="username" />
                            <p v-if="form.errors.email" class="text-xs text-destructive">{{ form.errors.email }}</p>
                        </div>

                        <div class="space-y-2">
                            <Label for="password">Password</Label>
                            <Input
                                id="password"
                                v-model="form.password"
                                type="password"
                                required
                                autocomplete="new-password"
                            />
                            <p v-if="form.errors.password" class="text-xs text-destructive">
                                {{ form.errors.password }}
                            </p>
                        </div>

                        <div class="space-y-2">
                            <Label for="password_confirmation">Confirm password</Label>
                            <Input
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                required
                                autocomplete="new-password"
                            />
                            <p v-if="form.errors.password_confirmation" class="text-xs text-destructive">
                                {{ form.errors.password_confirmation }}
                            </p>
                        </div>

                        <Button type="submit" class="w-full" size="lg" :disabled="form.processing">
                            {{ form.processing ? 'Creating account...' : 'Create account' }}
                        </Button>

                        <p class="text-center text-xs text-muted-foreground">
                            Already registered?
                            <Link :href="route('login')" class="font-semibold text-accent hover:underline">
                                Sign in
                            </Link>
                        </p>
                    </form>
                </div>
            </div>

            <p class="text-xs text-muted-foreground">© {{ currentYear }} Syntexis.</p>
        </div>

        <!-- Brand panel: the landing hero's inverted surface, quiet here -->
        <aside class="relative hidden w-2/3 flex-col justify-between overflow-hidden p-12 lg:flex register-panel">
            <div class="register-glow" aria-hidden="true" />

            <div class="relative flex items-center gap-3">
                <BrandLogo class="size-10 rounded-xl" />
                <div>
                    <p class="text-lg font-extrabold tracking-tight">Syntexis</p>
                    <p class="font-mono text-[10px] font-medium uppercase tracking-[0.18em] text-accent">
                        Unified EAI
                    </p>
                </div>
            </div>

            <div class="relative max-w-md">
                <div class="register-rule mb-5" aria-hidden="true" />
                <h2 class="text-4xl font-extrabold leading-[1.1] tracking-[-0.03em]">
                    Fuse every system.<br />
                    Surface every insight.
                </h2>
                <p class="mt-5 text-sm leading-relaxed register-muted">
                    Connect your ERP, CRM, databases and SaaS tools. Normalize complex data into a canonical
                    model and turn it into decisions — from one workspace.
                </p>

                <dl class="mt-10 grid grid-cols-3 gap-6 border-t register-rule pt-7">
                    <div>
                        <dd class="font-mono text-3xl font-bold tracking-tight">8+</dd>
                        <dt class="mt-1 text-[11px] register-muted">Connectors</dt>
                    </div>
                    <div>
                        <dd class="font-mono text-3xl font-bold tracking-tight">50k</dd>
                        <dt class="mt-1 text-[11px] register-muted">Rows / run</dt>
                    </div>
                    <div>
                        <dd class="font-mono text-3xl font-bold tracking-tight">RBAC</dd>
                        <dt class="mt-1 text-[11px] register-muted">By design</dt>
                    </div>
                </dl>
            </div>

            <p class="relative text-xs register-muted">
                © {{ currentYear }} Syntexis. Enterprise integration intelligence.
            </p>
        </aside>
    </div>
</template>

<style scoped>
/*
 * The side panel mirrors the landing hero's inverted surface: ink paper,
 * background-coloured ink, one accent rule — all from theme tokens so it
 * follows light and dark with the rest of the app.
 */
.register-panel {
    background: var(--foreground);
    color: var(--background);
}

.register-glow {
    position: absolute;
    top: 18%;
    right: -10%;
    width: 24rem;
    aspect-ratio: 1;
    border-radius: 50%;
    background: radial-gradient(circle, color-mix(in srgb, var(--accent) 22%, transparent), transparent 65%);
    filter: blur(20px);
    pointer-events: none;
}

.register-rule {
    border-color: color-mix(in oklab, var(--background) 16%, transparent);
}

.register-rule.mb-5 {
    height: 1px;
    background: color-mix(in oklab, var(--background) 16%, transparent);
    border: 0;
}

.register-muted {
    color: color-mix(in oklab, var(--background) 58%, transparent);
}
</style>
