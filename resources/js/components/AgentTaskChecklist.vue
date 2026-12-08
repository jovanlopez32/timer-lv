<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    Check,
    ClipboardList,
    Copy,
    CopyCheck,
    ListPlus,
    Minimize2,
    PictureInPicture2,
    Plus,
    Trash2,
    X,
} from 'lucide-vue-next';
import { AnimatePresence, motion } from 'motion-v';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    shallowRef,
    watch,
} from 'vue';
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
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { useAgentBroadcast } from '@/composables/useAgentBroadcast';
import { usePictureInPictureWindow } from '@/composables/usePictureInPictureWindow';
import { copyRichText, copyText } from '@/lib/clipboard';

type AgentTask = {
    id: number;
    body: string;
    notes: string;
    completed: boolean;
};

const props = defineProps<{
    agentSlug: string;
    tasks: AgentTask[];
    accent?: string;
    windowed?: boolean;
}>();

const NUMBERED = /^\s*(\d+)[.)]\s+(.*)$/;
const BULLET = /^\s*(?:[-*•·]|o\b)\s+(.*)$/;

/**
 * A pasted client list is numbered per request, but sub-bullets (or wrapped
 * lines) belong to the line above them, so only numbered lines start a task.
 */
const parseList = (text: string): string[] => {
    const items: string[] = [];
    let current: string | null = null;

    for (const rawLine of text.split(/\r?\n/)) {
        const line = rawLine.trim();

        if (line === '') {
            continue;
        }

        const numbered = NUMBERED.exec(rawLine);

        if (numbered) {
            if (current !== null) {
                items.push(current);
            }

            current = numbered[2].trim();

            continue;
        }

        const bullet = BULLET.exec(rawLine);

        if (bullet && current !== null) {
            current += '\n' + bullet[1].trim();

            continue;
        }

        current = current === null ? line : current + '\n' + line;
    }

    if (current !== null) {
        items.push(current);
    }

    return items;
};

const items = ref<AgentTask[]>(props.tasks.map((task) => ({ ...task })));
const listRef = ref<HTMLElement | null>(null);
const addOpen = ref(false);
const open = ref(false);
const draft = ref('');
const converting = ref(false);
const copied = ref<string | null>(null);
const mounted = ref(false);
const confirmState = ref<{
    title: string;
    description: string;
    action: () => void;
} | null>(null);

const dirtyIds = new Set<number>();
const notesTimers = new Map<number, number>();

const parsed = computed(() => parseList(draft.value));
const doneCount = computed(
    () => items.value.filter((item) => item.completed).length,
);
const progress = computed(() =>
    items.value.length === 0
        ? 0
        : Math.round((doneCount.value / items.value.length) * 100),
);
const accentColor = computed(() => props.accent ?? 'var(--primary)');

const flashCopied = (label: string) => {
    copied.value = label;
    window.setTimeout(() => {
        if (copied.value === label) {
            copied.value = null;
        }
    }, 1800);
};

watch(
    () => props.tasks,
    (tasks) => {
        items.value = tasks.map((task) => {
            const local = items.value.find((item) => item.id === task.id);

            return {
                ...task,
                notes:
                    local && dirtyIds.has(task.id) ? local.notes : task.notes,
            };
        });
    },
    { deep: true },
);

watch(
    () => items.value.length,
    (length, previous) => {
        if (previous === undefined || length <= previous) {
            return;
        }

        // The list keeps its height, so bring the new item into view instead
        // of growing the panel.
        nextTick(() => {
            listRef.value?.scrollTo({
                top: listRef.value.scrollHeight,
                behavior: 'smooth',
            });
        });
    },
);

const {
    isSupported: pipSupported,
    isOpen: pipOpen,
    pipBody,
    pipWindow,
    open: openChecklistWindow,
    close: closeChecklistWindow,
} = usePictureInPictureWindow();

// The PiP window owns the focus, and only the focused document may write to
// the clipboard, so prefer its document and fall back to the page one.
const copyDocument = () =>
    pipOpen.value ? (pipWindow.value?.document ?? undefined) : undefined;

/**
 * The checklist lives in the page, in its own card next to the timer, so a
 * new list is visible without hunting for a floating panel. Popping it out is
 * one visible click, exactly like the timer.
 */
const openChecklist = () => {
    open.value = true;
};

// Popping out closes the inline card (the same markup moves into the PiP
// window) and docking brings it back without closing the checklist.
let dockingToPage = false;
// The X button closes the checklist for real, but dismissing the floating
// window any other way (its own close button) docks it back into the page.
let closingChecklist = false;

// Document PiP needs a secure context, so on the plain-http intranet site
// the checklist floats in a small real window instead. It stays interactive,
// and being a normal page it renders dialogs and copies to the clipboard too.
const popupWindow = shallowRef<Window | null>(null);
let popupPollId: number | null = null;

const canFloat = computed(() => !props.windowed);
const floatingOpen = computed(
    () => pipOpen.value || popupWindow.value !== null,
);
const floatingLayout = computed(() => pipOpen.value || props.windowed === true);

// Mutations sent from the popped-out window carry a marker so the server
// redirects back to the window page instead of the full timer.
const mutationHeaders = (): Record<string, string> =>
    props.windowed ? { 'X-Tasks-Window': 'true' } : {};

// Every mutation also announces itself to the agent's other windows (the
// timer page, a popped-out copy of this checklist), so they pull fresh
// tasks instead of drifting stale. The sender never receives its own
// message, so this never double-reloads the window that changed the list.
const { broadcast } = useAgentBroadcast(props.agentSlug);

const announceTasks = () => broadcast({ type: 'tasks-changed' });

const stopPopupPolling = () => {
    if (popupPollId !== null) {
        window.clearInterval(popupPollId);
        popupPollId = null;
    }
};

const watchPopup = () => {
    stopPopupPolling();

    popupPollId = window.setInterval(() => {
        if (popupWindow.value === null || popupWindow.value.closed) {
            stopPopupPolling();
            popupWindow.value = null;

            if (!closingChecklist) {
                // Dismissing the floating window docks the checklist back
                // into the page instead of vanishing with the message.
                open.value = true;
            }

            dockingToPage = false;
            closingChecklist = false;

            // The window kept working while this page stood still, so pull
            // its edits in before the docked list renders.
            router.reload({ only: ['tasks'] });
        }
    }, 1000);
};

const dockToPage = () => {
    if (pipOpen.value) {
        dockingToPage = true;
        closeChecklistWindow();
        window.focus();
    }

    if (popupWindow.value) {
        dockingToPage = true;
        popupWindow.value.close();
        window.focus();
    }

    open.value = true;
};

const popOut = async () => {
    open.value = true;

    if (floatingOpen.value) {
        return;
    }

    if (pipSupported.value) {
        await openChecklistWindow({ width: 420, height: 620 });

        return;
    }

    const win = window.open(
        `/${props.agentSlug}/tasks-window`,
        `agent-${props.agentSlug}-tasks`,
        'popup=yes,width=420,height=620',
    );

    if (win) {
        popupWindow.value = win;
        watchPopup();
    }
};

const closeChecklist = () => {
    if (props.windowed) {
        window.close();

        return;
    }

    if (pipOpen.value) {
        closingChecklist = true;
        closeChecklistWindow();
    }

    if (popupWindow.value) {
        closingChecklist = true;
        popupWindow.value.close();
    }

    open.value = false;
};

// "Add list" needs the real page: an HTML dialog cannot render inside the PiP
// window, so bring the user back before opening it.
const askAddList = () => {
    if (pipOpen.value) {
        dockingToPage = true;
        closeChecklistWindow();
        window.focus();
    }

    addOpen.value = true;
};

watch(pipOpen, (isOpen) => {
    if (!isOpen && !dockingToPage && !closingChecklist) {
        // The floating window was dismissed directly, so the checklist docks
        // back into the page instead of vanishing with the message.
        open.value = true;
    }

    dockingToPage = false;
    closingChecklist = false;
});

const convert = () => {
    if (parsed.value.length === 0 || converting.value) {
        return;
    }

    converting.value = true;

    router.post(
        `/${props.agentSlug}/tasks`,
        { items: parsed.value },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['tasks'],
            headers: mutationHeaders(),
            onSuccess: () => {
                addOpen.value = false;
                draft.value = '';
                openChecklist();
                announceTasks();
            },
            onFinish: () => {
                converting.value = false;
            },
        },
    );
};

const toggle = (item: AgentTask, completed: boolean) => {
    item.completed = completed;

    router.patch(
        `/tasks/${item.id}`,
        { completed },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['tasks'],
            headers: mutationHeaders(),
            onSuccess: announceTasks,
        },
    );
};

const persistNotes = (item: AgentTask) => {
    router.patch(
        `/tasks/${item.id}`,
        { notes: item.notes },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['tasks'],
            headers: mutationHeaders(),
            onSuccess: announceTasks,
            onFinish: () => {
                dirtyIds.delete(item.id);
            },
        },
    );
};

const queueNotes = (item: AgentTask) => {
    dirtyIds.add(item.id);

    const pending = notesTimers.get(item.id);

    if (pending) {
        window.clearTimeout(pending);
    }

    notesTimers.set(
        item.id,
        window.setTimeout(() => {
            notesTimers.delete(item.id);
            persistNotes(item);
        }, 700),
    );
};

const remove = (item: AgentTask) => {
    router.delete(`/tasks/${item.id}`, {
        preserveScroll: true,
        preserveState: true,
        only: ['tasks'],
        headers: mutationHeaders(),
        onSuccess: announceTasks,
    });
};

const clearAll = () => {
    router.delete(`/${props.agentSlug}/tasks`, {
        preserveScroll: true,
        preserveState: true,
        only: ['tasks'],
        headers: mutationHeaders(),
        onSuccess: announceTasks,
    });
};

const escapeHtml = (value: string) =>
    value.replace(
        /[&<>"']/g,
        (char) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;',
            })[char] as string,
    );

const toLines = (value: string) =>
    escapeHtml(value.trim()).replace(/\n/g, '<br>');

const plainText = (withNotes: boolean) =>
    items.value
        .map((item, index) => {
            const notes =
                withNotes && item.notes.trim() !== ''
                    ? '\n' +
                      item.notes
                          .trim()
                          .split('\n')
                          .map((line) => `   ${line}`)
                          .join('\n')
                    : '';

            return `${index + 1}. ${item.body}${notes}`;
        })
        .join('\n\n');

const html = (withNotes: boolean) =>
    `<ol>${items.value
        .map((item) => {
            const notes =
                withNotes && item.notes.trim() !== ''
                    ? `<br><em>${toLines(item.notes)}</em>`
                    : '';

            return `<li>${toLines(item.body)}${notes}</li>`;
        })
        .join('')}</ol>`;

const copyAll = async (withNotes: boolean) => {
    if (items.value.length === 0) {
        return;
    }

    const target = copyDocument();
    const ok =
        target &&
        (await copyRichText(plainText(withNotes), html(withNotes), target))
            ? true
            : await copyRichText(plainText(withNotes), html(withNotes));

    if (ok) {
        flashCopied(withNotes ? 'notes' : 'list');
    }
};

const copyItem = async (item: AgentTask, index: number) => {
    const notes =
        item.notes.trim() === ''
            ? ''
            : '\n' +
              item.notes
                  .trim()
                  .split('\n')
                  .map((line) => `   ${line}`)
                  .join('\n');

    const text = `${index + 1}. ${item.body}${notes}`;
    const target = copyDocument();
    const ok =
        target && (await copyText(text, target)) ? true : await copyText(text);

    if (ok) {
        flashCopied(`item-${item.id}`);
    }
};

const askDeleteItem = (item: AgentTask) => {
    confirmState.value = {
        title: 'Delete task',
        description: item.body.slice(0, 140),
        action: () => remove(item),
    };
};

const askClear = () => {
    confirmState.value = {
        title: 'Clear checklist',
        description:
            'This removes every task in the list together with its notes.',
        action: clearAll,
    };
};

onMounted(() => {
    // The panel renders in place until a floating window claims it, and
    // teleports are client-only, so flip this after hydration.
    mounted.value = true;

    // An existing checklist opens on its own: no click to find it again.
    // The popped-out window has nothing else to show, so it opens even when
    // the list is empty (its empty state offers "Add list").
    if (items.value.length > 0 || props.windowed) {
        open.value = true;
    }
});

onBeforeUnmount(() => {
    notesTimers.forEach((timer) => window.clearTimeout(timer));
    notesTimers.clear();

    // Flush anything still waiting on the debounce so notes are not lost.
    items.value
        .filter((item) => dirtyIds.has(item.id))
        .forEach((item) => persistNotes(item));

    // The floating window is self-sufficient and outlives this page, so
    // only stop watching it here.
    stopPopupPolling();
});
</script>

<template>
    <div class="space-y-3">
        <div v-if="!windowed" class="flex items-center justify-between">
            <h2
                class="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
            >
                Task checklist
            </h2>
            <span class="text-xs text-muted-foreground">
                {{ doneCount }}/{{ items.length }}
            </span>
        </div>

        <div v-if="!windowed" class="flex items-center gap-2">
            <!-- Once the list exists the button edits it instead of asking for
            a new paste: adding another list lives in the checklist panel. -->
            <Button
                v-if="items.length === 0"
                type="button"
                variant="outline"
                size="sm"
                class="flex-1 justify-start"
                @click="askAddList"
            >
                <ListPlus class="h-4 w-4" />
                Add list
            </Button>
            <Button
                v-else
                type="button"
                variant="outline"
                size="sm"
                class="flex-1 justify-start"
                @click="openChecklist"
            >
                <ClipboardList class="h-4 w-4" />
                Edit checklist
            </Button>
            <Button
                v-if="items.length > 0"
                type="button"
                variant="ghost"
                size="icon-sm"
                title="Add another list"
                @click="askAddList"
            >
                <Plus class="h-4 w-4" />
                <span class="sr-only">Add another list</span>
            </Button>
            <Button
                v-if="canFloat && items.length > 0"
                type="button"
                variant="outline"
                size="icon-sm"
                :title="
                    floatingOpen
                        ? 'Bring the checklist back to this page'
                        : 'Open the checklist in a floating window'
                "
                @click="floatingOpen ? dockToPage() : popOut()"
            >
                <Minimize2 v-if="floatingOpen" class="h-3.5 w-3.5" />
                <PictureInPicture2 v-else class="h-3.5 w-3.5" />
                <span class="sr-only">
                    {{
                        floatingOpen
                            ? 'Bring the checklist back to this page'
                            : 'Open the checklist in a floating window'
                    }}
                </span>
            </Button>
            <Button
                v-if="open && !floatingOpen"
                type="button"
                variant="ghost"
                size="icon-sm"
                title="Close checklist"
                @click="closeChecklist"
            >
                <X class="h-4 w-4" />
                <span class="sr-only">Close checklist</span>
            </Button>
        </div>

        <Dialog v-model:open="addOpen">
            <DialogContent class="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Add task list</DialogTitle>
                    <DialogDescription>
                        Paste the list as you received it. Every numbered line
                        becomes one checkbox and its sub-bullets stay inside
                        that item.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <textarea
                        v-model="draft"
                        class="min-h-56 w-full rounded-xl bg-muted px-3 py-2 font-mono text-xs leading-relaxed outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        placeholder="1. On the header, beside Home, add Inventory.&#10;2. On the footer, remove Visit Website.&#10;&#10;Sub-bullets and wrapped lines join the item above."
                    />
                    <p class="text-xs text-muted-foreground">
                        {{ parsed.length }} task{{
                            parsed.length === 1 ? '' : 's'
                        }}
                        detected
                    </p>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="addOpen = false"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        :disabled="parsed.length === 0 || converting"
                        @click="convert"
                    >
                        <Spinner v-if="converting" />
                        <Plus v-else class="h-4 w-4" />
                        Convert to checklist
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Popped out, the card keeps its size with a message instead of
        collapsing, exactly like the timer does. -->
        <div
            v-if="open && floatingOpen"
            class="space-y-3 rounded-2xl bg-background px-4 py-10 text-center"
        >
            <p class="text-xs text-muted-foreground">
                Checklist in floating window.
            </p>
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="dockToPage"
            >
                <Minimize2 class="h-3.5 w-3.5" />
                Bring back
            </Button>
        </div>

        <!-- Inline under the buttons with a fixed height so the page never
        jumps; the list scrolls and the PiP window takes over when popped out. -->
        <Teleport :to="pipBody ?? 'body'" :disabled="!mounted || !pipBody">
            <Transition
                enter-active-class="transition duration-200"
                enter-from-class="translate-y-2 opacity-0"
                leave-active-class="transition duration-150"
                leave-to-class="translate-y-2 opacity-0"
            >
                <aside
                    v-if="open && popupWindow === null"
                    :class="[
                        'flex flex-col overflow-hidden text-card-foreground',
                        floatingLayout
                            ? 'h-dvh w-full bg-background'
                            : 'h-[30rem] max-h-[calc(100dvh-14rem)] rounded-2xl bg-background',
                    ]"
                    aria-label="Task checklist"
                >
                    <header
                        v-if="floatingLayout"
                        class="flex items-start gap-3 px-4 pt-3 pb-2 sm:px-5"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2">
                                <h2 class="truncate text-sm font-semibold">
                                    Task checklist
                                </h2>
                                <span
                                    class="rounded-full bg-background px-2 py-0.5 text-[11px] font-medium text-muted-foreground tabular-nums"
                                >
                                    {{ doneCount }}/{{ items.length }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                {{
                                    floatingLayout
                                        ? 'Floating window · notes save automatically'
                                        : 'Notes save automatically'
                                }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center">
                            <Button
                                v-if="canFloat"
                                type="button"
                                variant="outline"
                                size="sm"
                                :title="
                                    floatingOpen
                                        ? 'Bring the checklist back to this page'
                                        : 'Open the checklist in a floating window'
                                "
                                @click="floatingOpen ? dockToPage() : popOut()"
                            >
                                <Minimize2
                                    v-if="floatingOpen"
                                    class="h-3.5 w-3.5"
                                />
                                <PictureInPicture2 v-else class="h-3.5 w-3.5" />
                                {{ floatingOpen ? 'Bring back' : 'Pop out' }}
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                title="Add another list"
                                @click="askAddList"
                            >
                                <Plus class="h-4 w-4" />
                                <span class="sr-only">Add another list</span>
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon-sm"
                                title="Close checklist"
                                @click="closeChecklist"
                            >
                                <X class="h-4 w-4" />
                                <span class="sr-only">Close checklist</span>
                            </Button>
                        </div>
                    </header>

                    <div class="h-1 w-full shrink-0 overflow-hidden bg-muted">
                        <div
                            class="h-full transition-all duration-300"
                            :style="{
                                width: `${progress}%`,
                                backgroundColor: accentColor,
                            }"
                        />
                    </div>

                    <div
                        ref="listRef"
                        class="min-h-0 flex-1 space-y-2 overflow-y-auto p-2"
                    >
                        <div
                            v-if="items.length === 0"
                            class="rounded-xl bg-card px-3 py-8 text-center"
                        >
                            <p class="text-xs text-muted-foreground">
                                Empty list. Paste a client list to turn it into
                                checkboxes.
                            </p>
                            <Button
                                type="button"
                                size="sm"
                                class="mt-3"
                                @click="askAddList"
                            >
                                <ListPlus class="h-4 w-4" />
                                Add list
                            </Button>
                        </div>

                        <AnimatePresence mode="popLayout">
                            <motion.article
                                v-for="(item, index) in items"
                                :key="item.id"
                                layout
                                :initial="{ opacity: 0, y: -8, scale: 0.96 }"
                                :animate="{ opacity: 1, y: 0, scale: 1 }"
                                :exit="{ opacity: 0, scale: 0.96 }"
                                :transition="{
                                    duration: 0.2,
                                    ease: 'easeOut',
                                }"
                                class="group animate-[checklist-arrive_1.4s_ease-out] rounded-xl bg-card p-3"
                            >
                                <div class="flex items-start gap-2">
                                    <Checkbox
                                        :model-value="item.completed"
                                        class="mt-0.5"
                                        :aria-label="`Mark task ${index + 1}`"
                                        @update:model-value="
                                            (
                                                value:
                                                    boolean | 'indeterminate',
                                            ) => toggle(item, value === true)
                                        "
                                    />
                                    <p
                                        class="min-w-0 flex-1 text-sm leading-snug whitespace-pre-line"
                                        :class="
                                            item.completed
                                                ? 'text-muted-foreground line-through'
                                                : ''
                                        "
                                    >
                                        <span
                                            class="mr-1 font-mono text-[11px] text-muted-foreground"
                                            >{{ index + 1 }}.</span
                                        >{{ item.body }}
                                    </p>
                                    <div
                                        class="flex shrink-0 items-center opacity-60 transition group-hover:opacity-100"
                                    >
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            title="Copy this task with its notes"
                                            @click="copyItem(item, index)"
                                        >
                                            <CopyCheck
                                                v-if="
                                                    copied === `item-${item.id}`
                                                "
                                                class="h-3.5 w-3.5"
                                                :style="{ color: accentColor }"
                                            />
                                            <Copy v-else class="h-3.5 w-3.5" />
                                            <span class="sr-only"
                                                >Copy task</span
                                            >
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon-sm"
                                            class="text-muted-foreground hover:text-destructive"
                                            title="Delete task"
                                            @click="askDeleteItem(item)"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                            <span class="sr-only"
                                                >Delete task</span
                                            >
                                        </Button>
                                    </div>
                                </div>

                                <textarea
                                    v-model="item.notes"
                                    rows="1"
                                    class="mt-2 min-h-8 w-full resize-y rounded-lg bg-muted/70 px-2 py-1 text-xs leading-relaxed outline-none placeholder:text-muted-foreground/70 focus:bg-muted focus-visible:ring-2 focus-visible:ring-ring/30"
                                    placeholder="Notes for this task (saved automatically)"
                                    @input="queueNotes(item)"
                                />
                            </motion.article>
                        </AnimatePresence>
                    </div>

                    <footer
                        class="flex shrink-0 flex-wrap items-center gap-2 border-t px-2 py-2"
                    >
                        <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            :disabled="items.length === 0"
                            @click="copyAll(false)"
                        >
                            <Check
                                v-if="copied === 'list'"
                                class="h-3.5 w-3.5"
                                :style="{ color: accentColor }"
                            />
                            <Copy v-else class="h-3.5 w-3.5" />
                            {{ copied === 'list' ? 'Copied' : 'Copy list' }}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            :disabled="items.length === 0"
                            @click="copyAll(true)"
                        >
                            <Check
                                v-if="copied === 'notes'"
                                class="h-3.5 w-3.5"
                                :style="{ color: accentColor }"
                            />
                            <Copy v-else class="h-3.5 w-3.5" />
                            {{
                                copied === 'notes'
                                    ? 'Copied'
                                    : 'Copy with notes'
                            }}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            class="ml-auto text-muted-foreground hover:text-destructive"
                            :disabled="items.length === 0"
                            title="Clear checklist"
                            @click="askClear"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                            <span class="sr-only">Clear checklist</span>
                        </Button>
                    </footer>
                </aside>
            </Transition>
        </Teleport>

        <AlertDialog
            :open="confirmState !== null"
            @update:open="(value) => !value && (confirmState = null)"
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{{
                        confirmState?.title
                    }}</AlertDialogTitle>
                    <AlertDialogDescription>
                        {{ confirmState?.description }} This can't be undone.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <AlertDialogAction
                        @click="
                            confirmState?.action();
                            confirmState = null;
                        "
                    >
                        Delete
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
