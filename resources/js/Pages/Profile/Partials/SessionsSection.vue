<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Badge } from '@/Components/Ui/badge';
import { Button } from '@/Components/Ui/button';
import { Label } from '@/Components/Ui/label';
import { Input } from '@/Components/Ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/Ui/dialog';

const props = defineProps({
    sessions: { type: Array, default: () => [] },
    currentSessionId: { type: String, default: '' },
});

const form = useForm({ password: '' });
const confirming = ref(false);

const others = computed(() => props.sessions.filter((session) => session.id !== props.currentSessionId));
const current = computed(() => props.sessions.find((session) => session.id === props.currentSessionId));

function relativeTime(timestamp) {
    if (!timestamp) {
        return '—';
    }

    const minutes = Math.round((Date.now() / 1000 - timestamp) / 60);

    if (minutes < 1) {
        return 'just now';
    }

    return minutes < 60 ? `${minutes}m ago` : `${Math.floor(minutes / 60)}h ago`;
}

function close() {
    confirming.value = false;
    form.reset();
    form.clearErrors();
}

function signOutOthers() {
    form.delete(route('profile.sessions.destroy-others'), {
        preserveScroll: true,
        onSuccess: () => close(),
    });
}
</script>

<template>
    <section class="space-y-4">
        <header>
            <h2 class="text-sm font-bold tracking-[-0.015em]">Active sessions</h2>
            <p class="mt-1 text-xs text-muted-foreground">
                Devices signed in to your account.
            </p>
        </header>

        <div class="divide-y divide-border rounded-md border border-border">
            <div v-if="current" class="flex items-center justify-between gap-3 px-4 py-3">
                <div>
                    <p class="text-sm font-medium">{{ current.device }}</p>
                    <p class="text-[11px] text-muted-foreground">{{ current.ip_address }} · active {{ relativeTime(current.last_active) }}</p>
                </div>
                <Badge variant="outline" class="border-transparent bg-success/10 text-success">
                    <span class="h-1.5 w-1.5 rounded-full bg-current" /> This device
                </Badge>
            </div>

            <div v-for="session in others" :key="session.id" class="flex items-center justify-between gap-3 px-4 py-3">
                <div>
                    <p class="text-sm font-medium">{{ session.device }}</p>
                    <p class="text-[11px] text-muted-foreground">{{ session.ip_address }} · active {{ relativeTime(session.last_active) }}</p>
                </div>
                <Badge variant="outline" class="border-transparent bg-muted text-muted-foreground">Active</Badge>
            </div>
        </div>

        <Button variant="outline" :disabled="!others.length" @click="confirming = true">
            Sign out other sessions
        </Button>

        <Dialog :open="confirming" @update:open="(value) => !value && close()">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Sign out other sessions?</DialogTitle>
                    <DialogDescription>
                        Every other device signed in to your account will be signed out. Enter your password to confirm.
                    </DialogDescription>
                </DialogHeader>

                <div>
                    <Label class="sr-only" for="confirm-password">Password</Label>
                    <Input id="confirm-password" v-model="form.password" type="password" placeholder="Password" autocomplete="current-password" />
                    <p v-if="form.errors.password" class="mt-1 text-xs text-destructive">{{ form.errors.password }}</p>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="close">Cancel</Button>
                    <Button variant="destructive" :disabled="form.processing || !form.password" @click="signOutOthers">
                        Sign out other sessions
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </section>
</template>
