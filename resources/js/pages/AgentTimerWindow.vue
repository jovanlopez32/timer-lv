<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    Copy,
    CopyCheck,
    Pause,
    ParkingCircle,
    Play,
    Square,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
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
import { Button } from '@/components/ui/button';
import { useAgentBroadcast } from '@/composables/useAgentBroadcast';
import { copyText } from '@/lib/clipboard';

type ActiveTimer = {
    id: number;
    task_type: { id: number; name: string };
    started_at: string;
    elapsed_seconds: number;
    is_running: boolean;
};

type Agent = { id: number; name: string; slug: string };

const props = defineProps<{
    agent: Agent;
    activeTimer: ActiveTimer | null;
    accent?: string | null;
}>();

const page = usePage<{
    flash: {
        completedHours?: number;
        completedSeconds?: number;
        completedTimerId?: number;
    };
}>();

// Mutations sent from this window carry a marker so the server redirects
// back to the window page instead of dragging the full timer in.
const mutationHeaders = { 'X-Timer-Window': 'true' } as const;

// The timer page (or another window) can pause, park or complete the task
// while this one floats around: changes arrive over the agent's broadcast
// channel, so the little window never shows a stale timer.
const { broadcast } = useAgentBroadcast(props.agent.slug, (message) => {
    if (message.type === 'timer-changed') {
        router.reload({ only: ['activeTimer'] });
    }
});

const accentColor = computed(() => props.accent ?? 'var(--primary)');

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

// elapsed_seconds is a server-computed snapshot: extrapolate from it with
// client clock deltas only, exactly like the timer page does.
const elapsedSeconds = ref(props.activeTimer?.elapsed_seconds ?? 0);
const isRunning = ref(props.activeTimer?.is_running ?? false);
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
        // Another window (the timer page) may have paused, parked or
        // completed the task while this one stood in the background.
        router.reload({ only: ['activeTimer'] });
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

onMounted(() => {
    // Chrome (158 on Linux, at least) opens script popups at the opener's
    // size and ignores the width/height features of window.open. Windows
    // opened by script may still resize themselves, so fit this overlay to
    // its compact content. For normal windows resizeTo is a silent no-op.
    window.resizeTo(320, 240);
});

onBeforeUnmount(() => {
    stopTicking();

    if (typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', onVisibilityChange);
    }
});

const formattedElapsed = computed(() => formatDuration(elapsedSeconds.value));

const processing = ref(false);

const post = (url: string, announce: () => void) => {
    if (!props.activeTimer || processing.value) {
        return;
    }

    processing.value = true;

    router.post(
        url,
        {},
        {
            preserveScroll: true,
            headers: mutationHeaders,
            onSuccess: announce,
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

// Pause and resume keep this window floating, but completing or parking ends
// the work session: the completion summary and the parked list live on the
// timer tab, so hand the spotlight back to it and close.
const returnToOpener = () => {
    window.opener?.focus();
    window.close();
};

const announceTimerChanged = () => {
    broadcast({ type: 'timer-changed' });
};

const park = () =>
    post(`/timers/${props.activeTimer?.id}/park`, () => {
        announceTimerChanged();
        returnToOpener();
    });

const confirmCompleteOpen = ref(false);

const complete = () => {
    confirmCompleteOpen.value = false;
    post(`/timers/${props.activeTimer?.id}/complete`, () => {
        const hours = page.props.flash?.completedHours;
        const seconds = page.props.flash?.completedSeconds;

        if (typeof hours === 'number' && typeof seconds === 'number') {
            broadcast({ type: 'timer-completed', hours, seconds });
        } else {
            announceTimerChanged();
        }

        returnToOpener();
    });
};

const pause = () =>
    post(`/timers/${props.activeTimer?.id}/pause`, announceTimerChanged);
const resume = () =>
    post(`/timers/${props.activeTimer?.id}/resume`, announceTimerChanged);

const onPrimaryClick = () => {
    if (isRunning.value) {
        pause();

        return;
    }

    resume();
};

const closeWindow = () => {
    window.close();
};

const completedHours = ref<number | null>(null);
const completedSeconds = ref<number | null>(null);
const copied = ref(false);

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
        copied.value = false;
    },
    { immediate: true },
);

// The summary takes the timer's place: the window stays a small overlay, so
// the final hours never need a modal of their own.
const showCompletedSummary = computed(
    () => !props.activeTimer && completedHours.value !== null,
);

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

    const ok = await copyText(completedHoursText.value);

    copied.value = ok;

    if (!ok) {
        return;
    }

    window.setTimeout(() => {
        copied.value = false;
    }, 2000);
};
</script>

<template>
    <!-- Plain-http sites have no Document PiP API, so the timer floats in
    this small real window instead: a discreet overlay with the same pause,
    park and complete controls. -->
    <Head :title="`Timer · ${agent.name}`" />

    <main
        class="flex h-dvh flex-col overflow-hidden bg-background text-foreground antialiased"
    >
        <header class="flex shrink-0 items-center gap-2 px-3 pt-2.5">
            <span
                v-if="activeTimer && isRunning"
                class="h-1.5 w-1.5 shrink-0 animate-pulse rounded-full"
                :style="{ backgroundColor: accentColor }"
            />
            <p
                class="min-w-0 flex-1 truncate text-xs font-medium"
                :title="
                    activeTimer
                        ? `${activeTimer.task_type.name} · ${agent.name}`
                        : agent.name
                "
            >
                {{
                    activeTimer
                        ? activeTimer.task_type.name
                        : showCompletedSummary
                          ? 'Task completed'
                          : agent.name
                }}
            </p>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                title="Close window"
                @click="closeWindow"
            >
                <X class="h-3.5 w-3.5" />
                <span class="sr-only">Close window</span>
            </Button>
        </header>

        <div
            v-if="activeTimer"
            class="flex min-h-0 flex-1 flex-col items-center justify-center gap-1.5 px-3 pb-3"
        >
            <p
                class="font-mono text-3xl font-light tracking-widest tabular-nums"
            >
                {{ formattedElapsed }}
            </p>
            <p
                class="text-[10px] tracking-[0.2em] text-muted-foreground uppercase"
            >
                {{ isRunning ? 'Running' : 'Paused' }}
            </p>
            <div class="mt-1.5 flex items-center gap-1.5">
                <Button
                    type="button"
                    size="icon"
                    class="h-9 w-9 rounded-full"
                    :disabled="processing"
                    :title="isRunning ? 'Pause' : 'Resume'"
                    @click="onPrimaryClick"
                >
                    <Play v-if="!isRunning" class="h-4 w-4 fill-current" />
                    <Pause v-else class="h-4 w-4 fill-current" />
                    <span class="sr-only">
                        {{ isRunning ? 'Pause' : 'Play' }}
                    </span>
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="h-8 w-8"
                    :disabled="processing"
                    title="Mark as completed"
                    @click="confirmCompleteOpen = true"
                >
                    <Square class="h-3 w-3 fill-current" />
                    <span class="sr-only">Mark as completed</span>
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    class="h-8 w-8"
                    :disabled="processing || isRunning"
                    :title="
                        isRunning
                            ? 'Pause the timer before parking'
                            : 'Park this task'
                    "
                    @click="park"
                >
                    <ParkingCircle class="h-4 w-4" />
                    <span class="sr-only">Park task</span>
                </Button>
            </div>
        </div>

        <div
            v-else-if="showCompletedSummary"
            class="flex min-h-0 flex-1 flex-col items-center justify-center gap-1 px-3 pb-3 text-center"
        >
            <p
                class="text-[10px] tracking-[0.2em] text-muted-foreground uppercase"
            >
                Completed
            </p>
            <p
                class="font-mono text-3xl font-light tracking-widest tabular-nums"
            >
                {{ completedDuration }}
            </p>
            <p class="font-mono text-xs text-muted-foreground tabular-nums">
                {{ completedHoursText }} h
            </p>
            <div class="mt-1.5 flex items-center gap-1.5">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-7 gap-1.5 px-2.5 text-xs"
                    @click="copyHours"
                >
                    <CopyCheck v-if="copied" class="h-3.5 w-3.5" />
                    <Copy v-else class="h-3.5 w-3.5" />
                    {{ copied ? 'Copied' : 'Copy hours' }}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2.5 text-xs"
                    @click="closeWindow"
                >
                    Close
                </Button>
            </div>
        </div>

        <div
            v-else
            class="flex min-h-0 flex-1 flex-col items-center justify-center gap-2 px-3 pb-3 text-center"
        >
            <p class="text-xs text-muted-foreground">No active task</p>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="h-7 px-2.5 text-xs"
                @click="closeWindow"
            >
                Close
            </Button>
        </div>

        <AlertDialog v-model:open="confirmCompleteOpen">
            <AlertDialogContent class="max-w-[17rem]">
                <AlertDialogHeader>
                    <AlertDialogTitle>Complete task?</AlertDialogTitle>
                    <AlertDialogDescription>
                        Stop the timer at {{ formattedElapsed }} and record the
                        time. This can't be undone.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel :disabled="processing" class="h-8">
                        Cancel
                    </AlertDialogCancel>
                    <AlertDialogAction
                        :disabled="processing"
                        class="h-8"
                        @click="complete"
                    >
                        Complete
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </main>
</template>
