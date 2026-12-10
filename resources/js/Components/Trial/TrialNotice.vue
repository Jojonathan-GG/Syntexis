<script setup>
import { computed, onMounted, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Ui/Icon.vue';
import { Button } from '@/Components/Ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/Ui/dialog';

const page = usePage();
const trial = computed(() => page.props.trial ?? null);
const isAdmin = computed(() => page.props.auth?.user?.role === 'admin');
const promptOpen = ref(false);

const endsAt = computed(() =>
    trial.value?.endsAt
        ? new Date(trial.value.endsAt).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })
        : null,
);

onMounted(() => {
    if (!trial.value?.expired || !isAdmin.value) {
        return;
    }

    if (sessionStorage.getItem('syntexis-trial-prompt-shown')) {
        return;
    }

    sessionStorage.setItem('syntexis-trial-prompt-shown', '1');
    promptOpen.value = true;
});

function goToBilling() {
    promptOpen.value = false;
    router.visit(route('profile.edit', { tab: 'billing' }));
}

function continueOnFree() {
    router.post(
        route('billing.trial.decline'),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                promptOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <div v-if="trial">
        <div class="border-b border-border bg-accent/[0.04]">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2.5 text-xs sm:px-6">
                <span
                    class="inline-flex items-center gap-1.5 rounded-[4px] border border-accent/30 bg-accent/10 px-1.5 py-0.5 font-bold uppercase tracking-wider text-accent"
                >
                    <Icon name="clock" :size="11" />
                    {{ trial.active ? 'Pro trial' : 'Trial ended' }}
                </span>

                <p v-if="trial.active" class="text-muted-foreground">
                    <span class="font-semibold text-foreground">{{ trial.daysLeft }} days left</span>
                    <template v-if="endsAt"> · ends {{ endsAt }}</template>
                </p>
                <p v-else class="text-muted-foreground">
                    <template v-if="isAdmin">Subscribe to keep Pro, or continue on Free.</template>
                    <template v-else>Ask your workspace admin to choose a plan.</template>
                </p>

                <div v-if="isAdmin" class="ml-auto flex items-center gap-2">
                    <Link
                        v-if="trial.active"
                        :href="route('profile.edit', { tab: 'billing' })"
                        class="font-semibold text-accent hover:underline"
                    >
                        Manage
                    </Link>
                    <template v-else>
                        <Button size="xs" @click="goToBilling">Subscribe</Button>
                        <Button size="xs" variant="outline" @click="continueOnFree">Continue on Free</Button>
                    </template>
                </div>
            </div>
        </div>

        <Dialog v-model:open="promptOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Your Pro trial ended</DialogTitle>
                    <DialogDescription>
                        Subscribe to keep Pro, or continue on Free. Nothing is charged unless you subscribe.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="continueOnFree">Continue on Free</Button>
                    <Button @click="goToBilling">Subscribe now</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
