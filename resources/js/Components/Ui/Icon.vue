<script setup>
import { computed } from 'vue';
import {
    Activity,
    ArrowDown,
    ArrowUp,
    Bell,
    Braces,
    ChartLine,
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock,
    Cloud,
    Command,
    CreditCard,
    Database,
    ExternalLink,
    File,
    Folder,
    Info,
    Layers,
    LayoutGrid,
    LogOut,
    Menu,
    Moon,
    Pause,
    Play,
    Plug,
    Plus,
    RefreshCw,
    Search,
    Settings,
    Shield,
    Sparkles,
    SquarePen,
    Sun,
    Trash2,
    TriangleAlert,
    User,
    Workflow,
    X,
    Zap,
    Funnel,
} from '@lucide/vue';

const props = defineProps({
    name: { type: String, required: true },
    size: { type: [Number, String], default: 18 },
    stroke: { type: [Number, String], default: 1.8 },
});

const icons = {
    grid: LayoutGrid,
    plug: Plug,
    workflow: Workflow,
    database: Database,
    chart: ChartLine,
    shield: Shield,
    sparkles: Sparkles,
    search: Search,
    bell: Bell,
    'chevron-down': ChevronDown,
    'chevron-left': ChevronLeft,
    'chevron-right': ChevronRight,
    sun: Sun,
    moon: Moon,
    plus: Plus,
    play: Play,
    pause: Pause,
    check: Check,
    x: X,
    alert: TriangleAlert,
    clock: Clock,
    'arrow-up': ArrowUp,
    'arrow-down': ArrowDown,
    external: ExternalLink,
    trash: Trash2,
    edit: SquarePen,
    refresh: RefreshCw,
    filter: Funnel,
    logout: LogOut,
    user: User,
    settings: Settings,
    bolt: Zap,
    api: Braces,
    file: File,
    folder: Folder,
    cloud: Cloud,
    card: CreditCard,
    activity: Activity,
    layers: Layers,
    menu: Menu,
    command: Command,
    info: Info,
};

const component = computed(() => icons[props.name] ?? Info);
</script>

<template>
    <component
        :is="component"
        :size="size"
        :stroke-width="stroke"
        class="shrink-0"
        aria-hidden="true"
    />
</template>