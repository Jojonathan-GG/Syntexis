<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import 'vue-sonner/style.css';
import Icon from '../Components/Ui/Icon.vue';
import { useTour } from '../lib/useTour';
import BrandLogo from '../Components/Ui/BrandLogo.vue';
import { Button } from '@/Components/Ui/button';
import { Avatar, AvatarFallback, AvatarImage } from '@/Components/Ui/avatar';
import { Sheet, SheetContent, SheetTitle } from '@/Components/Ui/sheet';
import {
    CommandDialog,
    CommandEmpty,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/Components/Ui/command';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/Components/Ui/dropdown-menu';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/Components/Ui/tooltip';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/Components/Ui/breadcrumb';
import { Toaster } from '@/Components/Ui/sonner';
import TrialNotice from '@/Components/Trial/TrialNotice.vue';
import { applyTheme, storedTheme } from '@/lib/theme';

const page = usePage();
const tour = useTour();
const navigation = computed(() => page.props.navigation ?? []);
const organization = computed(() => page.props.auth?.organization);
const user = computed(() => page.props.auth?.user);
const openAlertCount = computed(() => page.props.openAlertCount ?? 0);
const trial = computed(() => page.props.trial ?? null);
const planLine = computed(() =>
    trial.value?.active ? `Pro trial · ${trial.value.daysLeft}d` : `${organization.value?.plan ?? 'starter'} plan`,
);

const sidebarOpen = ref(false);
const sidebarCollapsed = ref(false);
const SIDEBAR_STORAGE_KEY = 'syntexis-sidebar-collapsed';
const paletteOpen = ref(false);
const searchQuery = ref('');
const theme = ref(user.value?.theme ?? storedTheme());
const themeMedia = window.matchMedia('(prefers-color-scheme: dark)');
const systemDark = ref(themeMedia.matches);
const isDark = computed(() => theme.value === 'dark' || (theme.value === 'system' && systemDark.value));

const currentPath = computed(() => page.url.split('?')[0]);

const userInitial = computed(() => user.value?.name?.slice(0, 1).toUpperCase() ?? 'U');
const userAvatarColor = computed(() => user.value?.avatar_color ?? '#D6462F');
const userAvatarUrl = computed(() => user.value?.avatar_url ?? null);
const organizationInitial = computed(() => (organization.value?.name ?? 'S').slice(0, 1).toUpperCase());

function hrefFor(item) {
    const definition = page.props.ziggy?.routes?.[item.route];

    if (!definition) {
        return '/';
    }

    return definition.uri === '/' ? '/' : `/${definition.uri.replace(/^\/+/, '')}`;
}

function isActive(item) {
    const href = hrefFor(item);

    if (href === '/') {
        return currentPath.value === '/';
    }

    return currentPath.value === href || currentPath.value.startsWith(`${href}/`);
}

const TOUR_KEYS = {
    dashboard: 'nav-overview',
    'connections.index': 'nav-connections',
    'pipelines.index': 'nav-pipelines',
    'datasets.index': 'nav-datasets',
    'insights.index': 'nav-insights',
    'ai.index': 'nav-ai',
};

function tourKeyFor(routeName) {
    return TOUR_KEYS[routeName] ?? null;
}

const currentNav = computed(
    () => navigation.value.find((item) => isActive(item)) ?? { label: 'Overview', icon: 'grid' }
);

const paletteItems = computed(() => {
    const items = [
        ...navigation.value.map((item) => ({ ...item, hint: 'Go to' })),
        { label: 'New Connection', route: 'connections.create', icon: 'plus', hint: 'Create' },
        { label: 'New Pipeline', route: 'pipelines.create', icon: 'plus', hint: 'Create' },
    ];

    const query = searchQuery.value.trim().toLowerCase();

    return query ? items.filter((item) => item.label.toLowerCase().includes(query)) : items;
});

function openPalette() {
    paletteOpen.value = true;
    searchQuery.value = '';
}

function selectPaletteItem(item) {
    paletteOpen.value = false;
    router.visit(hrefFor(item));
}

function toggleSidebarCollapsed() {
    sidebarCollapsed.value = !sidebarCollapsed.value;
}

function setTheme(next) {
    theme.value = next;
    applyTheme(next);

    router.patch(route('profile.appearance'), { theme: next }, {
        preserveScroll: true,
        preserveState: true,
    });
}

function toggleTheme() {
    setTheme(isDark.value ? 'light' : 'dark');
}

function handleSystemThemeChange() {
    systemDark.value = themeMedia.matches;

    if (theme.value === 'system') {
        applyTheme('system', { persist: false });
    }
}

function handleKeydown(event) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        openPalette();
    }

    if (event.key === 'Escape') {
        paletteOpen.value = false;
    }
}

watch(sidebarCollapsed, (collapsed) => {
    localStorage.setItem(SIDEBAR_STORAGE_KEY, collapsed ? 'true' : 'false');
});

watch(
    () => user.value?.theme,
    (value) => {
        if (value && value !== theme.value) {
            theme.value = value;
            applyTheme(value, { persist: false });
        }
    }
);

watch(
    () => [page.props.flash?.success, page.props.flash?.error],
    ([success, error]) => {
        if (!success && !error) {
            return;
        }

        if (success) {
            toast.success(success, { duration: 5000 });
        } else if (error) {
            toast.error(error, { duration: 5000 });
        }
    },
    { immediate: true }
);

onMounted(() => {
    systemDark.value = themeMedia.matches;
    theme.value = user.value?.theme ?? storedTheme();
    applyTheme(theme.value, { persist: false });
    sidebarCollapsed.value = localStorage.getItem(SIDEBAR_STORAGE_KEY) === 'true';
    themeMedia.addEventListener('change', handleSystemThemeChange);
    window.addEventListener('keydown', handleKeydown);

    tour.setUser(user.value?.id);

    const requested = new URLSearchParams(window.location.search).get('tour') === '1';

    if (requested) {
        tour.markAutoStarted();
        tour.start(0);
    } else if (tour.shouldAutoStart()) {
        tour.markAutoStarted();
        setTimeout(() => tour.start(0), 650);
    }
});

onUnmounted(() => {
    themeMedia.removeEventListener('change', handleSystemThemeChange);
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <TooltipProvider :delay-duration="200">
        <div class="min-h-screen bg-background text-foreground">
            <!-- Desktop sidebar -->
            <aside
                class="fixed inset-y-0 left-0 z-40 hidden flex-col border-r border-border bg-card transition-[width] duration-200 lg:flex"
                :class="sidebarCollapsed ? 'w-16' : 'w-64'"
            >
                <div class="flex h-16 items-center" :class="sidebarCollapsed ? 'justify-center' : 'justify-between px-5'">
                    <BrandLogo label="Syntexis" class="size-5 rounded-[3px]" />
                    <Button
                        variant="ghost"
                        size="icon"
                        :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                        @click="toggleSidebarCollapsed"
                    >
                        <Icon :name="sidebarCollapsed ? 'chevron-right' : 'chevron-left'" :size="16" />
                    </Button>
                </div>

                <div
                    v-if="!sidebarCollapsed"
                    class="px-3 py-4"
                >
                    <div class="flex items-center gap-2.5 rounded-md border border-border bg-muted px-3 py-2">
                        <div class="flex h-7 w-7 items-center justify-center rounded-sm bg-primary text-[11px] font-bold text-primary-foreground">
                            {{ organizationInitial }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-semibold">{{ organization?.name ?? 'Workspace' }}</p>
                            <p class="text-[10px] text-muted-foreground">{{ planLine }}</p>
                        </div>
                        <Icon name="chevron-down" :size="14" class="text-muted-foreground" />
                    </div>
                </div>
                <div
                    v-else
                    class="flex justify-center py-4"
                >
                    <div class="flex h-7 w-7 items-center justify-center rounded-sm bg-primary text-[11px] font-bold text-primary-foreground">
                        {{ organizationInitial }}
                    </div>
                </div>

                <nav class="flex-1 space-y-1 overflow-y-auto px-3" :class="sidebarCollapsed ? 'px-2' : 'px-3'">
                    <p
                        v-if="!sidebarCollapsed"
                        class="px-3 pb-2 pt-1 text-[10px] font-bold uppercase tracking-widest text-muted-foreground"
                    >Workspace</p>
                    <Tooltip v-for="item in navigation" :key="item.route">
                        <TooltipTrigger as-child>
                            <Link
                                :href="hrefFor(item)"
                                :data-tour="tourKeyFor(item.route)"
                                class="flex items-center rounded-md text-sm font-medium transition"
                                :class="[
                                    sidebarCollapsed ? 'justify-center px-2 py-2' : 'gap-3 px-3 py-2',
                                    isActive(item)
                                        ? 'bg-muted text-foreground shadow-sm'
                                        : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                                ]"
                            >
                                <Icon :name="item.icon" :size="17" />
                                <span
                                    v-if="!sidebarCollapsed"
                                    class="flex-1"
                                >{{ item.label }}</span>
                                <span
                                    v-if="!sidebarCollapsed && item.route === 'insights.index' && openAlertCount"
                                    class="rounded-full bg-destructive px-1.5 py-0.5 text-[10px] font-bold text-destructive-foreground"
                                >
                                    {{ openAlertCount }}
                                </span>
                            </Link>
                        </TooltipTrigger>
                        <TooltipContent v-if="sidebarCollapsed" side="right">
                            {{ item.label }}
                        </TooltipContent>
                    </Tooltip>
                </nav>

                <div class="border-t border-border p-3" :class="sidebarCollapsed ? 'px-2' : ''">
                    <Link
                        :href="hrefFor({ route: 'profile.edit' })"
                        class="flex items-center rounded-md transition hover:bg-muted"
                        :class="sidebarCollapsed ? 'justify-center px-0 py-2' : 'gap-3 px-2 py-2'"
                    >
                        <Avatar class="h-8 w-8">
                            <AvatarImage v-if="userAvatarUrl" :src="userAvatarUrl" :alt="user?.name" />
                            <AvatarFallback :style="{ background: userAvatarColor }" class="text-xs font-bold text-white">
                                {{ userInitial }}
                            </AvatarFallback>
                        </Avatar>
                        <template v-if="!sidebarCollapsed">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xs font-semibold">{{ user?.name }}</p>
                                <p class="truncate text-[10px] capitalize text-muted-foreground">{{ user?.role }}</p>
                            </div>
                            <Icon name="settings" :size="15" class="text-muted-foreground" />
                        </template>
                    </Link>
                </div>
            </aside>

            <!-- Mobile sidebar -->
            <Sheet v-model:open="sidebarOpen">
                <SheetContent side="left" class="w-72 bg-card p-0">
                    <SheetTitle class="sr-only">Navigation</SheetTitle>
                    <div class="flex h-16 items-center px-5">
                        <BrandLogo label="Syntexis" class="size-5 rounded-[3px]" />
                    </div>
                    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                        <Link
                            v-for="item in navigation"
                            :key="item.route"
                            :href="hrefFor(item)"
                            :data-tour="tourKeyFor(item.route)"
                            class="flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition"
                            :class="isActive(item)
                                ? 'bg-muted text-foreground shadow-sm'
                                : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground'"
                            @click="sidebarOpen = false"
                        >
                            <Icon :name="item.icon" :size="17" />
                            <span class="flex-1">{{ item.label }}</span>
                            <span
                                v-if="item.route === 'insights.index' && openAlertCount"
                                class="rounded-full bg-destructive px-1.5 py-0.5 text-[10px] font-bold text-destructive-foreground"
                            >
                                {{ openAlertCount }}
                            </span>
                        </Link>
                    </nav>
                </SheetContent>
            </Sheet>

            <!-- Main -->
            <div :class="sidebarCollapsed ? 'lg:pl-16' : 'lg:pl-64'">
                <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-border bg-card/90 px-4 backdrop-blur sm:px-6">
                    <Button variant="ghost" size="icon" class="lg:hidden" aria-label="Toggle navigation" @click="sidebarOpen = true">
                        <Icon name="menu" :size="20" />
                    </Button>

                    <Breadcrumb class="hidden sm:block">
                        <BreadcrumbList>
                            <BreadcrumbItem>
                                <BreadcrumbLink as-child>
                                    <Link href="/">{{ organization?.name ?? 'Workspace' }}</Link>
                                </BreadcrumbLink>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator />
                            <BreadcrumbItem>
                                <BreadcrumbPage>{{ currentNav.label }}</BreadcrumbPage>
                            </BreadcrumbItem>
                        </BreadcrumbList>
                    </Breadcrumb>

                    <div class="flex-1" />

                    <Button
                        variant="outline"
                        class="hidden items-center gap-2 text-muted-foreground md:flex"
                        @click="openPalette"
                    >
                        <Icon name="search" :size="15" />
                        <span>Search or jump to...</span>
                        <kbd class="ml-6 rounded border border-border px-1.5 py-0.5 text-[10px]">⌘K</kbd>
                    </Button>

                    <Tooltip>
                        <TooltipTrigger as-child>
                            <Button
                                variant="ghost"
                                size="icon"
                                :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
                                @click="toggleTheme"
                            >
                                <Icon :name="isDark ? 'sun' : 'moon'" :size="18" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>{{ isDark ? 'Light mode' : 'Dark mode' }}</TooltipContent>
                    </Tooltip>

                    <Tooltip>
                        <TooltipTrigger as-child>
                            <Link
                                :href="hrefFor({ route: 'insights.index' })"
                                class="relative inline-flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                aria-label="Alerts"
                            >
                                <Icon name="bell" :size="18" />
                                <span
                                    v-if="openAlertCount"
                                    class="absolute right-1 top-1 h-2 w-2 rounded-full bg-destructive ring-2 ring-card"
                                />
                            </Link>
                        </TooltipTrigger>
                        <TooltipContent>Alerts</TooltipContent>
                    </Tooltip>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button variant="ghost" class="flex items-center gap-2 p-1.5">
                                <Avatar class="h-7 w-7">
                                    <AvatarImage v-if="userAvatarUrl" :src="userAvatarUrl" :alt="user?.name" />
                                    <AvatarFallback :style="{ background: userAvatarColor }" class="text-[11px] font-bold text-white">
                                        {{ userInitial }}
                                    </AvatarFallback>
                                </Avatar>
                                <Icon name="chevron-down" :size="14" class="hidden text-muted-foreground sm:block" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-48">
                            <DropdownMenuItem as-child>
                                <Link :href="hrefFor({ route: 'profile.edit' })" class="flex items-center gap-2">
                                    <Icon name="user" :size="15" /> Profile settings
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem as-child variant="destructive">
                                <Link :href="hrefFor({ route: 'logout' })" method="post" class="flex items-center gap-2">
                                    <Icon name="logout" :size="15" /> Sign out
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </header>

                <TrialNotice v-if="user" />

                <main class="mx-auto max-w-[1600px] p-4 sm:p-6 lg:p-8">
                    <slot />
                </main>
            </div>

            <!-- Command palette -->
            <CommandDialog v-model:open="paletteOpen" title="Command Palette" description="Search pages and actions...">
                <CommandInput placeholder="Search pages and actions..." />
                <CommandList>
                    <CommandEmpty>No matches found.</CommandEmpty>
                    <CommandItem
                        v-for="item in paletteItems"
                        :key="item.route"
                        :value="item.label"
                        @select="selectPaletteItem(item)"
                    >
                        <Icon :name="item.icon" :size="16" />
                        <span class="flex-1 font-medium">{{ item.label }}</span>
                        <span class="text-[11px] uppercase tracking-wide text-muted-foreground">{{ item.hint }}</span>
                    </CommandItem>
                </CommandList>
            </CommandDialog>

            <Toaster position="bottom-right" :duration="5000" :style="{ zIndex: 100 }" />

            <button
                v-if="!tour.state.open"
                type="button"
                class="fixed bottom-5 right-5 z-[60] inline-flex items-center gap-2 rounded-full border border-border bg-card px-4 py-2.5 text-xs font-semibold text-foreground shadow-lg transition hover:border-accent hover:text-accent"
                @click="tour.restart()"
            >
                <Icon name="sparkles" :size="15" />
                Panduan
            </button>
        </div>
    </TooltipProvider>
</template>