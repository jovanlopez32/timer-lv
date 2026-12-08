<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    Check,
    ChevronsUpDown,
    Copy,
    CopyCheck,
    Pause,
    ParkingCircle,
    PictureInPicture2,
    Play,
    Square,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import VueEasyLightbox from 'vue-easy-lightbox/external-css';
import 'vue-easy-lightbox/dist/external-css/vue-easy-lightbox.css';
import AgentTaskChecklist from '@/components/AgentTaskChecklist.vue';
import SideRays from '@/components/backgrounds/SideRays.vue';
import ThemeToggle from '@/components/ThemeToggle.vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useAgentBroadcast } from '@/composables/useAgentBroadcast';
import { useAppearance } from '@/composables/useAppearance';
import type { CanvasPipSize } from '@/composables/useCanvasPictureInPicture';
import { useCanvasPictureInPicture } from '@/composables/useCanvasPictureInPicture';
import { usePictureInPictureWindow } from '@/composables/usePictureInPictureWindow';
import { copyText } from '@/lib/clipboard';
import { cn } from '@/lib/utils';

type Brand = { id: number; name: string; color: string };

type TaskTypeImage = { id: number; url: string; name: string };

type TaskType = {
    id: number;
    name: string;
    brand_id: number;
    brand: Brand;
    instructions: string | null;
    keywords: string[];
    agent_notes_enabled: boolean;
    images: TaskTypeImage[];
};

type Agent = {
    id: number;
    name: string;
    slug: string;
    brands: Brand[];
};

type ActiveTimer = {
    id: number;
    task_type_id: number;
    task_type: TaskType;
    started_at: string;
    elapsed_seconds: number;
    is_running: boolean;
    notes: string;
};

type ParkedTimer = {
    id: number;
    task_type: TaskType;
    parked_at: string | null;
    elapsed_seconds: number;
};

type AgentTask = {
    id: number;
    body: string;
    notes: string;
    completed: boolean;
};

const props = defineProps<{
    agent: Agent;
    taskTypes: TaskType[];
    activeTimer: ActiveTimer | null;
    parkedTimers: ParkedTimer[];
    tasks: AgentTask[];
}>();

const page = usePage<{
    flash: {
        completedHours?: number;
        completedSeconds?: number;
        completedTimerId?: number;
    };
}>();

const selectedTaskTypeId = ref<number | null>(
    props.activeTimer?.task_type_id ?? null,
);

// The floating timer window and the floating checklist mutate the same timer
// and list from their own documents: they announce their changes here and
// this page pulls only the props the event touches, so every view stays
// live instead of drifting stale until the window closes.
const { broadcast } = useAgentBroadcast(props.agent.slug, (message) => {
    if (message.type === 'timer-changed') {
        router.reload({ only: ['activeTimer', 'parkedTimers', 'tasks'] });

        return;
    }

    // The floating window completed the task and closed itself, so the
    // summary it would have shown lands here instead.
    if (message.type === 'timer-completed') {
        completedHours.value = message.hours;
        completedSeconds.value = message.seconds;
        completedModalOpen.value = true;
        copied.value = false;
        router.reload({ only: ['activeTimer', 'parkedTimers', 'tasks'] });

        return;
    }

    router.reload({ only: ['tasks'] });
});

// Agents tagged with more than one brand must pick which project they're
// working on before task types (scoped per brand) become selectable.
const showBrandPicker = computed(() => props.agent.brands.length > 1);
const selectedBrandId = ref<number | null>(
    props.activeTimer?.task_type.brand_id ?? props.agent.brands[0]?.id ?? null,
);

const taskTypesForBrand = computed(() =>
    selectedBrandId.value === null
        ? []
        : props.taskTypes.filter((t) => t.brand_id === selectedBrandId.value),
);

const selectBrand = (brandId: number) => {
    if (hasActiveTimer.value) {
        return;
    }

    selectedBrandId.value = brandId;
    selectedTaskTypeId.value = null;
};

const comboboxOpen = ref(false);
const hasShownTimer = ref(!!props.activeTimer);
const completedHours = ref<number | null>(null);
const completedSeconds = ref<number | null>(null);
const completedModalOpen = ref(false);
const copied = ref(false);
const confirmCompleteOpen = ref(false);

watch(
    () => props.activeTimer,
    (timer) => {
        selectedTaskTypeId.value = timer?.task_type_id ?? null;
        selectedBrandId.value =
            timer?.task_type.brand_id ?? props.agent.brands[0]?.id ?? null;

        if (timer) {
            hasShownTimer.value = true;
        }
    },
);

watch(
    () => page.props.flash?.completedTimerId,
    (timerId) => {
        if (typeof timerId !== 'number') {
            return;
        }

        const hours = page.props.flash?.completedHours;
        const seconds = page.props.flash?.completedSeconds;

        if (typeof hours !== 'number' || typeof seconds !== 'number') {
            return;
        }

        completedHours.value = hours;
        completedSeconds.value = seconds;
        completedModalOpen.value = true;
        copied.value = false;
    },
    { immediate: true },
);

const formatDuration = (seconds: number) => {
    const total = Math.max(0, seconds);
    const h = Math.floor(total / 3600)
        .toString()
        .padStart(2, '0');
    const m = Math.floor((total % 3600) / 60)
        .toString()
        .padStart(2, '0');
    const s = (total % 60).toString().padStart(2, '0');

    return `${h}:${m}:${s}`;
};

const completedDuration = computed(() =>
    formatDuration(completedSeconds.value ?? 0),
);

const completedHoursText = computed(() =>
    completedHours.value !== null ? completedHours.value.toFixed(2) : '',
);

const copyHours = async () => {
    if (completedHours.value === null) {
        return;
    }

    // navigator.clipboard does not exist on the plain-http intranet site, so
    // share the helper that falls back to the legacy copy path.
    const ok = await copyText(completedHoursText.value);

    copied.value = ok;

    if (!ok) {
        return;
    }

    window.setTimeout(() => {
        copied.value = false;
    }, 2000);
};

const selectedTaskType = computed<TaskType | null>(
    () =>
        props.taskTypes.find((t) => t.id === selectedTaskTypeId.value) ?? null,
);

const showTimer = computed(
    () => selectedTaskTypeId.value !== null || !!props.activeTimer,
);

// A list pasted before pressing start is pending, so the checklist stays on
// the page even when no task type is selected any more.
const showChecklist = computed(() => showTimer.value || props.tasks.length > 0);

const elapsedSeconds = ref(props.activeTimer?.elapsed_seconds ?? 0);
const isRunning = ref(props.activeTimer?.is_running ?? false);

// elapsed_seconds is a server-computed snapshot. snapshotAt records the client
// time when we received it, so the tick can extrapolate using only client clock
// deltas and stay correct across tab close/reopen and clock skew.
const elapsedSnapshot = ref(props.activeTimer?.elapsed_seconds ?? 0);
const snapshotAt = ref(Date.now());

let intervalId: number | null = null;

const recomputeElapsed = () => {
    elapsedSeconds.value = isRunning.value
        ? elapsedSnapshot.value +
          Math.floor((Date.now() - snapshotAt.value) / 1000)
        : elapsedSnapshot.value;
};

const stopTicking = () => {
    if (intervalId !== null) {
        window.clearInterval(intervalId);
        intervalId = null;
    }
};

const startTicking = () => {
    stopTicking();
    intervalId = window.setInterval(recomputeElapsed, 250);
};

const onVisibilityChange = () => {
    if (document.visibilityState === 'visible') {
        recomputeElapsed();
    }
};

watch(
    () => props.activeTimer,
    (timer) => {
        elapsedSnapshot.value = timer?.elapsed_seconds ?? 0;
        snapshotAt.value = Date.now();
        isRunning.value = timer?.is_running ?? false;
        recomputeElapsed();

        if (isRunning.value) {
            startTicking();
        } else {
            stopTicking();
        }
    },
    { immediate: true },
);

if (typeof document !== 'undefined') {
    document.addEventListener('visibilitychange', onVisibilityChange);
}

onBeforeUnmount(() => {
    stopTicking();
    flushNotes();

    if (typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', onVisibilityChange);
    }

    // The floating window is self-sufficient and outlives this page, so
    // only stop watching it here.
    stopTimerPopupPolling();
});

const formattedElapsed = computed(() => formatDuration(elapsedSeconds.value));

const processing = ref(false);

const selectTaskType = (taskType: TaskType) => {
    selectedTaskTypeId.value = taskType.id;
    comboboxOpen.value = false;
};

const start = () => {
    if (!selectedTaskTypeId.value || processing.value) {
        return;
    }

    processing.value = true;
    router.post(
        `/${props.agent.slug}/timers`,
        { task_type_id: selectedTaskTypeId.value },
        {
            preserveScroll: true,
            onSuccess: () => broadcast({ type: 'timer-changed' }),
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const pause = () => {
    if (!props.activeTimer || processing.value) {
        return;
    }

    processing.value = true;
    router.post(
        `/timers/${props.activeTimer.id}/pause`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => broadcast({ type: 'timer-changed' }),
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const resume = () => {
    if (!props.activeTimer || processing.value) {
        return;
    }

    processing.value = true;
    router.post(
        `/timers/${props.activeTimer.id}/resume`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => broadcast({ type: 'timer-changed' }),
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const park = () => {
    if (!props.activeTimer || isRunning.value || processing.value) {
        return;
    }

    flushNotes();
    processing.value = true;
    router.post(
        `/timers/${props.activeTimer.id}/park`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => broadcast({ type: 'timer-changed' }),
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const unpark = (timer: ParkedTimer) => {
    if (processing.value || hasActiveTimer.value) {
        return;
    }

    processing.value = true;
    router.post(
        `/timers/${timer.id}/unpark`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => broadcast({ type: 'timer-changed' }),
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const complete = () => {
    if (!props.activeTimer || processing.value) {
        return;
    }

    processing.value = true;
    router.post(
        `/timers/${props.activeTimer.id}/complete`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => broadcast({ type: 'timer-changed' }),
            onFinish: () => {
                processing.value = false;
                confirmCompleteOpen.value = false;
            },
        },
    );
};

const onPrimaryClick = () => {
    if (!props.activeTimer) {
        start();

        return;
    }

    if (isRunning.value) {
        pause();

        return;
    }

    resume();
};

// Pull the user back to the main page before asking for confirmation so the
// AlertDialog doesn't open behind the PiP window. window.focus() raises the
// opener tab even if the browser is backgrounded.
const requestComplete = () => {
    if (!props.activeTimer || processing.value) {
        return;
    }

    flushNotes();

    if (pipOpen.value) {
        closePip();
        window.focus();
    }

    confirmCompleteOpen.value = true;
};

const hasActiveTimer = computed(() => !!props.activeTimer);
const canPark = computed(() => hasActiveTimer.value && !isRunning.value);

const {
    isSupported: docPipSupported,
    isOpen: docPipOpen,
    pipBody,
    open: openDocPip,
    close: closeDocPip,
} = usePictureInPictureWindow();

// Same reasoning as requestComplete: if a completion summary arrives while
// PiP is open, bring the user back so they see the summary.
watch(completedModalOpen, (open) => {
    if (open && pipOpen.value) {
        closePip();
        window.focus();
    }
});

// The floating window is small by default, so its own layout is tighter:
// the brand lockup stays at the top and the timer centers in the space
// left, fitting without a scrollbar.
const timerSectionClass = computed(() =>
    docPipOpen.value
        ? 'flex min-h-screen flex-col overflow-y-auto bg-background p-4'
        : 'rounded-3xl bg-card/85 p-5 text-card-foreground backdrop-blur sm:p-6',
);

const timerContentClass = computed(() =>
    docPipOpen.value
        ? 'flex flex-1 flex-col items-center justify-center gap-3'
        : 'space-y-5',
);

const timerDisplayClass = computed(() =>
    docPipOpen.value
        ? 'text-center font-mono text-4xl font-light tracking-[0.14em] tabular-nums'
        : 'text-center font-mono text-5xl font-light tracking-widest tabular-nums sm:text-6xl',
);

const primaryButtonClass = computed(() =>
    docPipOpen.value
        ? 'h-14 w-14 rounded-full p-0'
        : 'h-16 w-16 rounded-full p-0',
);

const { resolvedAppearance } = useAppearance();
const isDark = computed(() => resolvedAppearance.value === 'dark');

// The PiP document lives at about:blank, so the logo only resolves there
// with an absolute URL. Its `dark` class is copied once at open time, so the
// logo must follow the PiP document's own theme, not the page's live one.
const pipLogoUrl = computed(() => {
    const pipDocument = pipBody.value?.ownerDocument;
    const dark = pipDocument
        ? pipDocument.documentElement.classList.contains('dark')
        : isDark.value;
    const file = dark
        ? 'leadventure-logo-dark.png'
        : 'leadventure-logo-light.png';

    return typeof window === 'undefined'
        ? `/images/${file}`
        : `${window.location.origin}/images/${file}`;
});

const brandAccent = computed(
    () =>
        selectedTaskType.value?.brand.color ??
        props.agent.brands.find((brand) => brand.id === selectedBrandId.value)
            ?.color ??
        props.agent.brands[0]?.color ??
        '#6366f1',
);

// Document PiP needs a secure context, so on the plain-http intranet site
// the popout button would vanish. The media PiP API has no such limit: paint
// a compact copy of the timer into a canvas and float that instead.
const drawTimerCanvas = (
    ctx: CanvasRenderingContext2D,
    size: CanvasPipSize,
) => {
    const dark = isDark.value;
    const centerX = size.width / 2;

    ctx.fillStyle = dark ? '#0a0a0a' : '#ffffff';
    ctx.fillRect(0, 0, size.width, size.height);

    ctx.textAlign = 'center';
    ctx.textBaseline = 'alphabetic';

    ctx.fillStyle = dark ? '#fafafa' : '#0a0a0a';
    ctx.font = '300 54px ui-monospace, "SF Mono", Menlo, Consolas, monospace';
    ctx.fillText(formattedElapsed.value, centerX, size.height / 2 - 10);

    const running = hasActiveTimer.value && isRunning.value;
    const status = running
        ? 'Running'
        : hasActiveTimer.value
          ? 'Paused'
          : 'Ready to start';

    ctx.font = '600 12px ui-sans-serif, system-ui, sans-serif';
    ctx.fillStyle = dark ? '#a3a3a3' : '#737373';
    ctx.letterSpacing = '3px';

    const statusText = status.toUpperCase();
    ctx.fillText(statusText, centerX, size.height / 2 + 22);

    if (running) {
        ctx.fillStyle = brandAccent.value;
        ctx.beginPath();
        ctx.arc(
            centerX + ctx.measureText(statusText).width / 2 + 10,
            size.height / 2 + 18,
            4,
            0,
            Math.PI * 2,
        );
        ctx.fill();
    }

    ctx.letterSpacing = '0px';

    const taskName = props.activeTimer?.task_type.name;

    if (!taskName) {
        return;
    }

    ctx.font = '500 15px ui-sans-serif, system-ui, sans-serif';
    ctx.fillStyle = dark ? '#d4d4d4' : '#404040';

    let text = taskName;
    const maxWidth = size.width - 48;

    while (text.length > 1 && ctx.measureText(text).width > maxWidth) {
        text = text.slice(0, -1);
    }

    ctx.fillText(
        text === taskName ? text : `${text.trimEnd()}…`,
        centerX,
        size.height / 2 + 52,
    );
};

const {
    isSupported: canvasPipSupported,
    isOpen: canvasPipOpen,
    open: openCanvasPip,
    close: closeCanvasPip,
} = useCanvasPictureInPicture(drawTimerCanvas);

// Plain-http sites have no Document PiP and the canvas copy cannot host
// buttons, so the popout there is a small real window instead: a full page
// carrying the same pause/park/complete controls the doc PiP window had.
const timerPopupWindow = shallowRef<Window | null>(null);
let timerPopupPollId: number | null = null;

const stopTimerPopupPolling = () => {
    if (timerPopupPollId !== null) {
        window.clearInterval(timerPopupPollId);
        timerPopupPollId = null;
    }
};

const watchTimerPopup = () => {
    stopTimerPopupPolling();

    timerPopupPollId = window.setInterval(() => {
        if (timerPopupWindow.value === null || timerPopupWindow.value.closed) {
            stopTimerPopupPolling();
            timerPopupWindow.value = null;

            // The window kept working while this page stood still, so pull
            // its pauses, parks and completions in before rendering.
            router.reload();
        }
    }, 1000);
};

const openTimerPopup = (): boolean => {
    // Deliberately small: the window is a discreet timer overlay, not a
    // second copy of the page.
    const win = window.open(
        `/${props.agent.slug}/timer-window`,
        `agent-${props.agent.slug}-timer`,
        'popup=yes,width=320,height=240',
    );

    if (!win) {
        return false;
    }

    timerPopupWindow.value = win;
    watchTimerPopup();

    return true;
};

const pipSupported = computed(
    () => docPipSupported.value || canvasPipSupported.value,
);

// Any floating window counts for visibility (the popout button, the "bring
// back" panel), but only the doc window hosts this page's markup, so the
// layout classes must react to that window alone.
const pipOpen = computed(
    () =>
        docPipOpen.value ||
        canvasPipOpen.value ||
        timerPopupWindow.value !== null,
);

const closePip = () => {
    closeDocPip();
    closeCanvasPip();

    if (timerPopupWindow.value) {
        // The poll notices the close and reloads this page's props.
        timerPopupWindow.value.close();
    }
};

const togglePip = () => {
    if (pipOpen.value) {
        closePip();

        return;
    }

    if (docPipSupported.value) {
        void openDocPip();

        return;
    }

    // The real window carries the controls; the canvas copy is only the
    // last resort for browsers that block popups outright.
    if (!openTimerPopup()) {
        void openCanvasPip();
    }
};

/**
 * Brand colors are picked to pop on dark backgrounds (#99ff00 turns invisible
 * on white), so light mode gets a darkened copy of the same hue.
 */
const shade = (color: string, factor: number) => {
    const hex = /^#([0-9a-f]{6})$/i.exec(color.trim());

    if (!hex) {
        return color;
    }

    const value = parseInt(hex[1], 16);
    const channels = [value >> 16, (value >> 8) & 255, value & 255].map(
        (channel) => Math.round(channel * factor),
    );

    return `rgb(${channels.join(', ')})`;
};

const rayPrimary = computed(() =>
    isDark.value ? brandAccent.value : shade(brandAccent.value, 0.6),
);

const instructionsHtml = computed(
    () => selectedTaskType.value?.instructions ?? null,
);

const taskKeywords = computed(() => selectedTaskType.value?.keywords ?? []);

const copiedKeyword = ref<string | null>(null);

const copyKeyword = async (keyword: string) => {
    const ok = await copyText(keyword);

    if (!ok) {
        return;
    }

    copiedKeyword.value = keyword;
    window.setTimeout(() => {
        if (copiedKeyword.value === keyword) {
            copiedKeyword.value = null;
        }
    }, 1800);
};

// Free-form notes the admin opts into per task type. They belong to the
// timer itself, so only the active task carries the panel.
const showNotesPanel = computed(
    () =>
        !!props.activeTimer &&
        props.activeTimer.task_type.agent_notes_enabled === true,
);

const timerNotes = ref(props.activeTimer?.notes ?? '');
const notesSaving = ref(false);
let notesDirty = false;
let notesTimer: number | null = null;

// Saving reloads activeTimer from the server: never let that response
// clobber text the agent is still typing.
watch(
    () => props.activeTimer,
    (timer) => {
        if (!notesDirty) {
            timerNotes.value = timer?.notes ?? '';
        }
    },
);

const persistNotes = () => {
    if (!props.activeTimer) {
        return;
    }

    notesSaving.value = true;

    router.patch(
        `/timers/${props.activeTimer.id}/notes`,
        { notes: timerNotes.value },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['activeTimer'],
            onFinish: () => {
                notesDirty = false;
                notesSaving.value = false;
            },
        },
    );
};

const queueNotes = () => {
    notesDirty = true;

    if (notesTimer !== null) {
        window.clearTimeout(notesTimer);
    }

    notesTimer = window.setTimeout(() => {
        notesTimer = null;
        persistNotes();
    }, 700);
};

// Leaving the page or finishing the task must not eat the last keystrokes:
// anything still inside the debounce is sent right away.
const flushNotes = () => {
    if (notesTimer !== null) {
        window.clearTimeout(notesTimer);
        notesTimer = null;
    }

    if (notesDirty) {
        persistNotes();
    }
};

const instructionImages = computed(() => selectedTaskType.value?.images ?? []);

const galleryOpen = ref(false);
const galleryIndex = ref(0);
const galleryImages = computed(() =>
    instructionImages.value.map((image) => ({
        src: image.url,
        title: image.name,
    })),
);

const openGallery = (index: number) => {
    galleryIndex.value = index;
    galleryOpen.value = true;
};

const brandLabel = computed(() =>
    props.agent.brands.map((brand) => brand.name).join(' · '),
);
</script>

<template>
    <Head :title="agent.name" />

    <div
        class="relative flex min-h-dvh flex-col overflow-hidden bg-gradient-to-b from-background via-background to-muted/40 text-foreground"
    >
        <!-- Two mirrored fans keep the whole canvas lit: a primary one on
        the right (mouse-following, the animation users know) and a calmer
        echo on the left so that half no longer reads as flat empty space. -->
        <div class="pointer-events-none fixed inset-0 z-0" aria-hidden="true">
            <div class="absolute inset-0">
                <SideRays
                    origin="right"
                    :ray-color-1="rayPrimary"
                    ray-color-2="#7dd3fc"
                    :blend="isDark ? 0.55 : 0.35"
                    :speed="1.1"
                    :intensity="isDark ? 1.15 : 1.7"
                    :spread="isDark ? 2.6 : 2.2"
                    :density="isDark ? 4 : 5"
                    :sharpness="isDark ? 0.5 : 0.62"
                    :falloff="2"
                    :glow="isDark ? 0.25 : 0.12"
                    :saturation="isDark ? 1.05 : 1.05"
                    :dust="0"
                    :follow-mouse="true"
                    :mouse-influence="0.45"
                    :light-mode="!isDark"
                    :opacity="isDark ? 0.75 : 0.7"
                    :max-device-pixel-ratio="1.75"
                />
            </div>
            <div class="absolute inset-0">
                <SideRays
                    origin="left"
                    :ray-color-1="rayPrimary"
                    ray-color-2="#7dd3fc"
                    :blend="isDark ? 0.55 : 0.35"
                    :speed="1.1"
                    :intensity="isDark ? 0.9 : 1.15"
                    :spread="isDark ? 2.6 : 2.2"
                    :density="isDark ? 4 : 5"
                    :sharpness="isDark ? 0.5 : 0.62"
                    :falloff="2"
                    :glow="isDark ? 0.15 : 0.06"
                    :saturation="isDark ? 1.05 : 1.05"
                    :dust="0"
                    :follow-mouse="false"
                    :light-mode="!isDark"
                    :opacity="isDark ? 0.65 : 0.55"
                    :max-device-pixel-ratio="1.75"
                />
            </div>
        </div>

        <div
            class="relative z-10 mx-auto flex w-full max-w-[1400px] flex-1 flex-col px-4 py-5 sm:px-6 lg:px-8 lg:py-8"
        >
            <!-- my-auto centers the whole block on tall screens and stops
            being a margin when the content is taller than the viewport. -->
            <div class="my-auto flex flex-col">
                <header class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <img
                            src="/images/leadventure-logo-light.png"
                            alt="LeadVenture"
                            class="h-6 w-auto dark:hidden"
                        />
                        <img
                            src="/images/leadventure-logo-dark.png"
                            alt="LeadVenture"
                            class="hidden h-6 w-auto dark:block"
                        />
                        <h1
                            class="mt-2 truncate text-3xl font-semibold tracking-tight sm:text-4xl"
                        >
                            {{ agent.name }}
                        </h1>
                        <p
                            v-if="brandLabel"
                            class="mt-1 text-sm text-muted-foreground"
                        >
                            {{ brandLabel }}
                        </p>
                    </div>

                    <ThemeToggle />
                </header>

                <main
                    class="mt-6 grid flex-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_360px]"
                >
                    <div class="space-y-6">
                        <section
                            class="space-y-5 rounded-3xl bg-card p-5 text-card-foreground backdrop-blur sm:p-6"
                        >
                            <div v-if="showBrandPicker" class="space-y-2.5">
                                <p class="text-sm font-medium text-foreground">
                                    Brand / project
                                </p>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        v-for="brand in agent.brands"
                                        :key="brand.id"
                                        type="button"
                                        :disabled="hasActiveTimer"
                                        @click="selectBrand(brand.id)"
                                        :class="[
                                            'inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition disabled:cursor-not-allowed disabled:opacity-50',
                                            selectedBrandId === brand.id
                                                ? 'bg-accent text-accent-foreground ring-2 ring-primary ring-offset-1 ring-offset-background'
                                                : 'opacity-70 hover:opacity-100',
                                        ]"
                                    >
                                        <span
                                            class="h-2 w-2 shrink-0 rounded-full"
                                            :style="{
                                                backgroundColor: brand.color,
                                            }"
                                        />
                                        {{ brand.name }}
                                    </button>
                                </div>
                            </div>

                            <div class="space-y-2.5">
                                <p class="text-sm font-medium text-foreground">
                                    Task type
                                </p>
                                <Popover v-model:open="comboboxOpen">
                                    <PopoverTrigger as-child>
                                        <Button
                                            variant="outline"
                                            role="combobox"
                                            :aria-expanded="comboboxOpen"
                                            :disabled="
                                                hasActiveTimer ||
                                                !selectedBrandId
                                            "
                                            class="h-11 w-full justify-between"
                                        >
                                            <span class="truncate">
                                                {{
                                                    selectedTaskType
                                                        ? selectedTaskType.name
                                                        : 'Select a task type…'
                                                }}
                                            </span>
                                            <ChevronsUpDown
                                                class="ml-2 h-4 w-4 shrink-0 opacity-50"
                                            />
                                        </Button>
                                    </PopoverTrigger>
                                    <PopoverContent
                                        class="w-[--reka-popover-trigger-width] p-0"
                                    >
                                        <Command>
                                            <CommandInput
                                                placeholder="Search task type…"
                                            />
                                            <CommandList>
                                                <CommandEmpty>
                                                    No task type found.
                                                </CommandEmpty>
                                                <CommandGroup>
                                                    <CommandItem
                                                        v-for="taskType in taskTypesForBrand"
                                                        :key="taskType.id"
                                                        :value="taskType.name"
                                                        @select="
                                                            selectTaskType(
                                                                taskType,
                                                            )
                                                        "
                                                    >
                                                        <Check
                                                            :class="
                                                                cn(
                                                                    'mr-2 h-4 w-4',
                                                                    selectedTaskTypeId ===
                                                                        taskType.id
                                                                        ? 'opacity-100'
                                                                        : 'opacity-0',
                                                                )
                                                            "
                                                        />
                                                        {{ taskType.name }}
                                                    </CommandItem>
                                                </CommandGroup>
                                            </CommandList>
                                        </Command>
                                    </PopoverContent>
                                </Popover>
                            </div>

                            <div
                                v-if="showTimer && pipOpen"
                                class="space-y-3 rounded-2xl bg-muted/60 p-6 text-center"
                            >
                                <p class="text-sm text-muted-foreground">
                                    Timer running in floating window.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="closePip"
                                >
                                    Bring back
                                </Button>
                            </div>
                        </section>

                        <section
                            v-if="!showTimer"
                            class="rounded-3xl bg-card p-5 text-card-foreground backdrop-blur sm:p-6"
                        >
                            <p class="text-sm font-medium">
                                Pick a task type to start tracking
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                Your timer, instructions and checklist show up
                                here.
                            </p>
                            <ol
                                class="mt-5 grid gap-4 text-left sm:grid-cols-3 sm:gap-5"
                            >
                                <li class="flex items-start gap-2.5">
                                    <ChevronsUpDown
                                        class="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
                                    />
                                    <div class="min-w-0">
                                        <p class="text-xs font-medium">
                                            Pick a task type
                                        </p>
                                        <p
                                            class="mt-0.5 text-[11px] leading-relaxed text-muted-foreground"
                                        >
                                            Its instructions and keywords load
                                            with your pick.
                                        </p>
                                    </div>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <Play
                                        class="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
                                    />
                                    <div class="min-w-0">
                                        <p class="text-xs font-medium">
                                            Press play
                                        </p>
                                        <p
                                            class="mt-0.5 text-[11px] leading-relaxed text-muted-foreground"
                                        >
                                            Time keeps counting even if you
                                            close the page.
                                        </p>
                                    </div>
                                </li>
                                <li class="flex items-start gap-2.5">
                                    <ParkingCircle
                                        class="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground"
                                    />
                                    <div class="min-w-0">
                                        <p class="text-xs font-medium">
                                            Park or complete
                                        </p>
                                        <p
                                            class="mt-0.5 text-[11px] leading-relaxed text-muted-foreground"
                                        >
                                            Pause and park it for later, or
                                            complete it to record the hours.
                                        </p>
                                    </div>
                                </li>
                            </ol>
                        </section>

                        <Teleport :to="pipBody" :disabled="!pipBody">
                            <Transition
                                enter-active-class="transition-opacity duration-500"
                                enter-from-class="opacity-0"
                                enter-to-class="opacity-100"
                                leave-active-class="duration-0"
                                :appear="!hasShownTimer"
                            >
                                <section
                                    v-if="showTimer"
                                    :class="timerSectionClass"
                                >
                                    <div
                                        v-if="docPipOpen"
                                        class="flex shrink-0 items-center justify-center gap-2 pb-1"
                                    >
                                        <img
                                            :src="pipLogoUrl"
                                            alt="Leadventure"
                                            class="h-4 w-auto"
                                        />
                                        <span
                                            class="min-w-0 truncate text-[11px] font-medium text-muted-foreground"
                                        >
                                            {{ agent.name }}
                                        </span>
                                    </div>
                                    <div :class="timerContentClass">
                                        <div class="relative">
                                            <Button
                                                v-if="pipSupported && !pipOpen"
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                class="absolute top-0 right-0 text-muted-foreground"
                                                title="Open in floating window"
                                                @click="togglePip"
                                            >
                                                <PictureInPicture2
                                                    class="h-4 w-4"
                                                />
                                                <span class="sr-only">
                                                    Open in floating window
                                                </span>
                                            </Button>
                                            <p :class="timerDisplayClass">
                                                {{ formattedElapsed }}
                                            </p>
                                            <p
                                                class="mt-3 flex items-center justify-center gap-2 text-center text-xs tracking-[0.2em] text-muted-foreground uppercase"
                                            >
                                                <span
                                                    v-if="isRunning"
                                                    class="h-2 w-2 animate-pulse rounded-full"
                                                    :style="{
                                                        backgroundColor:
                                                            brandAccent,
                                                    }"
                                                />
                                                {{
                                                    hasActiveTimer
                                                        ? isRunning
                                                            ? 'Running'
                                                            : 'Paused'
                                                        : 'Ready to start'
                                                }}
                                            </p>
                                            <p
                                                v-if="activeTimer"
                                                class="mt-2 truncate text-center text-sm font-medium"
                                            >
                                                {{ activeTimer.task_type.name }}
                                            </p>
                                        </div>

                                        <div
                                            class="flex flex-wrap items-center justify-center gap-3"
                                        >
                                            <Button
                                                type="button"
                                                size="lg"
                                                :disabled="
                                                    processing ||
                                                    (!hasActiveTimer &&
                                                        !selectedTaskTypeId)
                                                "
                                                :class="primaryButtonClass"
                                                @click="onPrimaryClick"
                                            >
                                                <Play
                                                    v-if="!isRunning"
                                                    class="h-6 w-6 fill-current"
                                                />
                                                <Pause
                                                    v-else
                                                    class="h-6 w-6 fill-current"
                                                />
                                                <span class="sr-only">
                                                    {{
                                                        isRunning
                                                            ? 'Pause'
                                                            : 'Play'
                                                    }}
                                                </span>
                                            </Button>

                                            <Button
                                                v-if="hasActiveTimer"
                                                type="button"
                                                variant="secondary"
                                                size="lg"
                                                :disabled="processing"
                                                @click="requestComplete"
                                            >
                                                <Square
                                                    class="mr-2 h-4 w-4 fill-current"
                                                />
                                                Mark as completed
                                            </Button>
                                        </div>

                                        <div
                                            v-if="hasActiveTimer"
                                            class="flex justify-center"
                                        >
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                :disabled="
                                                    processing || !canPark
                                                "
                                                :title="
                                                    canPark
                                                        ? 'Park this task'
                                                        : 'Pause the timer before parking'
                                                "
                                                @click="park"
                                            >
                                                <ParkingCircle
                                                    class="mr-2 h-4 w-4"
                                                />
                                                Park task
                                            </Button>
                                        </div>
                                    </div>
                                </section>
                            </Transition>
                        </Teleport>

                        <section
                            v-if="selectedTaskType"
                            class="rounded-3xl bg-card p-5 text-card-foreground backdrop-blur sm:p-6"
                        >
                            <div class="flex flex-wrap items-center gap-3">
                                <h2 class="text-sm font-semibold">
                                    Instructions
                                </h2>
                                <Badge variant="secondary">{{
                                    selectedTaskType.name
                                }}</Badge>
                                <span
                                    class="ml-auto inline-flex items-center gap-1.5 text-xs text-muted-foreground"
                                >
                                    <span
                                        class="h-2 w-2 rounded-full"
                                        :style="{
                                            backgroundColor:
                                                selectedTaskType.brand.color,
                                        }"
                                    />
                                    {{ selectedTaskType.brand.name }}
                                </span>
                            </div>

                            <div v-if="taskKeywords.length > 0" class="mt-4">
                                <p
                                    class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Keywords · click to copy
                                </p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <button
                                        v-for="keyword in taskKeywords"
                                        :key="keyword"
                                        type="button"
                                        class="inline-flex max-w-full items-center gap-1.5 rounded-full border border-border/80 bg-background px-3 py-1.5 text-xs font-medium transition hover:border-primary/60 hover:bg-accent"
                                        :title="`Copy &quot;${keyword}&quot; to the clipboard`"
                                        @click="copyKeyword(keyword)"
                                    >
                                        <CopyCheck
                                            v-if="copiedKeyword === keyword"
                                            class="h-3.5 w-3.5 shrink-0"
                                            :style="{
                                                color: brandAccent,
                                            }"
                                        />
                                        <Copy
                                            v-else
                                            class="h-3.5 w-3.5 shrink-0 text-muted-foreground"
                                        />
                                        <span class="truncate">
                                            {{ keyword }}
                                        </span>
                                    </button>
                                </div>
                            </div>

                            <div
                                v-if="instructionsHtml"
                                class="mt-3 text-sm leading-relaxed [&_a]:text-primary [&_a]:underline [&_blockquote]:border-l-2 [&_blockquote]:pl-3 [&_blockquote]:text-muted-foreground [&_h2]:mt-4 [&_h2]:text-base [&_h2]:font-semibold [&_h3]:mt-3 [&_h3]:text-sm [&_h3]:font-semibold [&_li]:ml-5 [&_ol]:list-decimal [&_p]:my-1.5 [&_pre]:overflow-x-auto [&_pre]:rounded-md [&_pre]:bg-muted [&_pre]:p-2 [&_ul]:list-disc"
                                v-html="instructionsHtml"
                            />
                            <p
                                v-else-if="instructionImages.length === 0"
                                class="mt-3 text-sm text-muted-foreground"
                            >
                                No instructions saved for this task type yet.
                            </p>

                            <div
                                v-if="instructionImages.length > 0"
                                class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3"
                            >
                                <button
                                    v-for="(image, index) in instructionImages"
                                    :key="image.id"
                                    type="button"
                                    class="group relative overflow-hidden rounded-xl bg-muted"
                                    :title="`Open ${image.name}`"
                                    @click="openGallery(index)"
                                >
                                    <img
                                        :src="image.url"
                                        :alt="image.name"
                                        loading="lazy"
                                        class="aspect-video w-full object-contain"
                                    />
                                </button>
                            </div>
                        </section>

                        <Dialog v-model:open="completedModalOpen">
                            <DialogContent class="sm:max-w-md">
                                <DialogHeader>
                                    <DialogTitle>Timer completed</DialogTitle>
                                    <DialogDescription>
                                        Total time tracked for this task.
                                    </DialogDescription>
                                </DialogHeader>

                                <div class="grid gap-3">
                                    <div
                                        class="flex flex-col items-center rounded-xl bg-muted/70 py-6"
                                    >
                                        <span
                                            class="text-xs tracking-wider text-muted-foreground uppercase"
                                        >
                                            Total time
                                        </span>
                                        <span
                                            class="mt-1 font-mono text-3xl font-light tracking-widest tabular-nums"
                                        >
                                            {{ completedDuration }}
                                        </span>
                                    </div>
                                    <div
                                        class="flex flex-col items-center rounded-xl bg-muted/70 py-6"
                                    >
                                        <span
                                            class="text-xs tracking-wider text-muted-foreground uppercase"
                                        >
                                            Decimal hours
                                        </span>
                                        <span
                                            class="mt-1 font-mono text-3xl font-light tracking-tight tabular-nums"
                                        >
                                            {{ completedHoursText }}
                                        </span>
                                    </div>
                                </div>

                                <DialogFooter class="sm:justify-between">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        @click="completedModalOpen = false"
                                    >
                                        Close
                                    </Button>
                                    <Button type="button" @click="copyHours">
                                        <CopyCheck
                                            v-if="copied"
                                            class="mr-2 h-4 w-4"
                                        />
                                        <Copy v-else class="mr-2 h-4 w-4" />
                                        {{ copied ? 'Copied!' : 'Copy hours' }}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>

                        <AlertDialog v-model:open="confirmCompleteOpen">
                            <AlertDialogContent>
                                <AlertDialogHeader>
                                    <AlertDialogTitle>
                                        Mark task as completed?
                                    </AlertDialogTitle>
                                    <AlertDialogDescription>
                                        This will stop the timer and record the
                                        final time. You can't undo this from
                                        here.
                                    </AlertDialogDescription>
                                </AlertDialogHeader>

                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div
                                        class="rounded-xl bg-muted/70 px-3 py-3"
                                    >
                                        <p
                                            class="text-xs tracking-wider text-muted-foreground uppercase"
                                        >
                                            Task
                                        </p>
                                        <p
                                            class="mt-1 truncate text-sm font-medium"
                                        >
                                            {{
                                                activeTimer?.task_type.name ??
                                                '—'
                                            }}
                                        </p>
                                    </div>
                                    <div
                                        class="rounded-xl bg-muted/70 px-3 py-3"
                                    >
                                        <p
                                            class="text-xs tracking-wider text-muted-foreground uppercase"
                                        >
                                            Elapsed
                                        </p>
                                        <p
                                            class="mt-1 font-mono text-sm font-medium tabular-nums"
                                        >
                                            {{ formattedElapsed }}
                                        </p>
                                    </div>
                                </div>

                                <AlertDialogFooter>
                                    <AlertDialogCancel :disabled="processing">
                                        Cancel
                                    </AlertDialogCancel>
                                    <AlertDialogAction
                                        :disabled="processing"
                                        @click="complete"
                                    >
                                        Complete task
                                    </AlertDialogAction>
                                </AlertDialogFooter>
                            </AlertDialogContent>
                        </AlertDialog>
                    </div>

                    <aside class="space-y-6">
                        <section
                            class="space-y-3 rounded-3xl bg-card p-5 text-card-foreground backdrop-blur"
                        >
                            <div class="flex items-center justify-between">
                                <h2
                                    class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Parked tasks
                                </h2>
                                <span class="text-xs text-muted-foreground">
                                    {{ parkedTimers.length }}
                                </span>
                            </div>

                            <div
                                v-if="parkedTimers.length === 0"
                                class="flex flex-col items-center gap-2 rounded-xl bg-background px-3 py-7 text-center"
                            >
                                <ParkingCircle
                                    class="h-5 w-5 text-muted-foreground/60"
                                    aria-hidden="true"
                                />
                                <p
                                    class="max-w-[26ch] text-xs leading-relaxed text-muted-foreground"
                                >
                                    Nothing parked yet. Pause a timer and park
                                    it — it waits here until you resume it.
                                </p>
                            </div>

                            <ul v-else class="space-y-3">
                                <li
                                    v-for="timer in parkedTimers"
                                    :key="timer.id"
                                    class="space-y-2 rounded-2xl bg-background p-4"
                                >
                                    <div
                                        v-if="showBrandPicker"
                                        class="inline-flex items-center gap-1.5 text-xs text-muted-foreground"
                                    >
                                        <span
                                            class="h-2 w-2 shrink-0 rounded-full"
                                            :style="{
                                                backgroundColor:
                                                    timer.task_type.brand.color,
                                            }"
                                        />
                                        {{ timer.task_type.brand.name }}
                                    </div>
                                    <p
                                        class="truncate text-sm font-medium"
                                        :title="timer.task_type.name"
                                    >
                                        {{ timer.task_type.name }}
                                    </p>
                                    <p
                                        class="font-mono text-lg font-light text-muted-foreground tabular-nums"
                                    >
                                        {{
                                            formatDuration(
                                                timer.elapsed_seconds,
                                            )
                                        }}
                                    </p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        class="w-full"
                                        :disabled="processing || hasActiveTimer"
                                        :title="
                                            hasActiveTimer
                                                ? 'Park or complete the active task first'
                                                : 'Resume this task'
                                        "
                                        @click="unpark(timer)"
                                    >
                                        <Play
                                            class="mr-2 h-3.5 w-3.5 fill-current"
                                        />
                                        Resume
                                    </Button>
                                </li>
                            </ul>
                        </section>

                        <section
                            v-if="showNotesPanel"
                            class="space-y-3 rounded-3xl bg-card p-5 text-card-foreground backdrop-blur"
                        >
                            <div class="flex items-center justify-between">
                                <h2
                                    class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Notes
                                </h2>
                                <span
                                    class="inline-flex items-center gap-1.5 text-xs text-muted-foreground"
                                >
                                    <span
                                        v-if="notesSaving"
                                        class="h-1.5 w-1.5 animate-pulse rounded-full"
                                        :style="{
                                            backgroundColor: brandAccent,
                                        }"
                                    />
                                    {{
                                        notesSaving
                                            ? 'Saving…'
                                            : 'Saved automatically'
                                    }}
                                </span>
                            </div>
                            <textarea
                                v-model="timerNotes"
                                rows="5"
                                maxlength="20000"
                                class="min-h-32 w-full resize-y rounded-xl bg-muted px-3 py-2 text-sm leading-relaxed outline-none placeholder:text-muted-foreground/70 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                placeholder="Anything worth remembering about this task — a link, a decision, a client comment…"
                                @input="queueNotes"
                            />
                        </section>

                        <section
                            v-if="showChecklist"
                            class="rounded-3xl bg-card p-5 text-card-foreground backdrop-blur"
                        >
                            <AgentTaskChecklist
                                :key="activeTimer?.id ?? 'pending'"
                                :agent-slug="agent.slug"
                                :tasks="tasks"
                                :accent="brandAccent"
                            />
                        </section>
                    </aside>
                </main>

                <footer
                    class="mt-5 text-center text-[11px] text-muted-foreground/70"
                >
                    {{ agent.name }} · Timer LV
                </footer>
            </div>
        </div>

        <VueEasyLightbox
            :visible="galleryOpen"
            :imgs="galleryImages"
            :index="galleryIndex"
            @hide="galleryOpen = false"
        />
    </div>
</template>

<style>
/*
  The instruction gallery should melt the page behind it: the blurred
  backdrop leaves the screenshot as the only sharp thing on screen.
*/
.vel-modal {
    -webkit-backdrop-filter: blur(12px);
    backdrop-filter: blur(12px);
}
</style>
