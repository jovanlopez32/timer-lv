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
import { computed, onBeforeUnmount, ref, watch } from 'vue';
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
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

onBeforeUnmount(() => {
    stopTicking();

    if (typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', onVisibilityChange);
    }
});

const formattedElapsed = computed(() => formatDuration(elapsedSeconds.value));

const processing = ref(false);

const post = (url: string) => {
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
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const pause = () => post(`/timers/${props.activeTimer?.id}/pause`);
const resume = () => post(`/timers/${props.activeTimer?.id}/resume`);
const park = () => post(`/timers/${props.activeTimer?.id}/park`);

const confirmCompleteOpen = ref(false);

const complete = () => {
    confirmCompleteOpen.value = false;
    post(`/timers/${props.activeTimer?.id}/complete`);
};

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
const completedModalOpen = ref(false);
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
        completedModalOpen.value = true;
        copied.value = false;
    },
    { immediate: true },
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
    this small real window instead. It is a normal Inertia page: dialogs and
    the clipboard all behave like they do on the timer page. -->
    <Head :title="`Timer · ${agent.name}`" />

    <main
        class="flex h-dvh flex-col overflow-hidden bg-background text-foreground antialiased"
    >
        <header
            class="flex shrink-0 items-center justify-between gap-2 px-4 pt-4 sm:px-5"
        >
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold">
                    {{ activeTimer ? activeTimer.task_type.name : agent.name }}
                </p>
                <p class="mt-0.5 truncate text-[11px] text-muted-foreground">
                    {{ activeTimer ? agent.name : 'No active task' }}
                </p>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                title="Close window"
                @click="closeWindow"
            >
                <X class="h-4 w-4" />
                <span class="sr-only">Close window</span>
            </Button>
        </header>

        <div
            v-if="activeTimer"
            class="flex flex-1 flex-col items-center justify-center gap-4 px-4 pb-6"
        >
            <p
                class="flex items-center gap-2 text-[11px] tracking-[0.2em] text-muted-foreground uppercase"
            >
                <span
                    v-if="isRunning"
                    class="h-2 w-2 animate-pulse rounded-full"
                    :style="{ backgroundColor: accentColor }"
                />
                {{ isRunning ? 'Running' : 'Paused' }}
            </p>

            <p
                class="text-center font-mono text-5xl font-light tracking-widest tabular-nums"
            >
                {{ formattedElapsed }}
            </p>

            <div class="flex flex-col items-center gap-3">
                <Button
                    type="button"
                    size="lg"
                    class="h-14 w-14 rounded-full p-0"
                    :disabled="processing"
                    @click="onPrimaryClick"
                >
                    <Play v-if="!isRunning" class="h-6 w-6 fill-current" />
                    <Pause v-else class="h-6 w-6 fill-current" />
                    <span class="sr-only">{{
                        isRunning ? 'Pause' : 'Play'
                    }}</span>
                </Button>

                <Button
                    type="button"
                    variant="secondary"
                    size="sm"
                    :disabled="processing"
                    @click="confirmCompleteOpen = true"
                >
                    <Spinner v-if="processing" />
                    <Square v-else class="mr-2 h-4 w-4 fill-current" />
                    Mark as completed
                </Button>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="processing || isRunning"
                    :title="
                        isRunning
                            ? 'Pause the timer before parking'
                            : 'Park this task'
                    "
                    @click="park"
                >
                    <ParkingCircle class="mr-2 h-4 w-4" />
                    Park task
                </Button>
            </div>
        </div>

        <div
            v-else
            class="flex flex-1 flex-col items-center justify-center gap-3 px-6 text-center"
        >
            <ParkingCircle
                class="h-5 w-5 text-muted-foreground/60"
                aria-hidden="true"
            />
            <p class="text-sm text-muted-foreground">
                No active task right now.
            </p>
            <p
                class="max-w-[28ch] text-xs leading-relaxed text-muted-foreground/70"
            >
                Start or resume a task on the timer page — this window follows
                whatever is active.
            </p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="closeWindow"
            >
                Close window
            </Button>
        </div>

        <AlertDialog v-model:open="confirmCompleteOpen">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Mark task as completed?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        This will stop the timer and record the final time. You
                        can't undo this from here.
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="rounded-xl bg-muted/70 px-3 py-3">
                        <p
                            class="text-xs tracking-wider text-muted-foreground uppercase"
                        >
                            Task
                        </p>
                        <p class="mt-1 truncate text-sm font-medium">
                            {{ activeTimer?.task_type.name ?? '—' }}
                        </p>
                    </div>
                    <div class="rounded-xl bg-muted/70 px-3 py-3">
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
                    <AlertDialogCancel :disabled="processing"
                        >Cancel</AlertDialogCancel
                    >
                    <AlertDialogAction :disabled="processing" @click="complete">
                        Complete task
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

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
                        <CopyCheck v-if="copied" class="mr-2 h-4 w-4" />
                        <Copy v-else class="mr-2 h-4 w-4" />
                        {{ copied ? 'Copied!' : 'Copy hours' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </main>
</template>
