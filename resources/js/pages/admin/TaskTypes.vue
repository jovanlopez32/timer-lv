<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    FileText,
    GripVertical,
    ImageIcon,
    Pencil,
    Plus,
    StickyNote,
    Tags,
    Trash2,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import { Badge } from '@/components/ui/badge';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Spinner } from '@/components/ui/spinner';
import { dashboard } from '@/routes';

type Brand = { id: number; name: string; color: string };

type TaskTypeImage = { id: number; url: string; name: string };

type TaskType = {
    id: number;
    name: string;
    brand_id: number;
    brand: string | null;
    brand_color: string | null;
    position: number;
    instructions: string | null;
    keywords: string[];
    agent_notes_enabled: boolean;
    images: TaskTypeImage[];
    created_at: string;
};

const props = defineProps<{ taskTypes: TaskType[]; brands: Brand[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Settings', href: '/admin/task-types' },
            { title: 'Task types', href: '/admin/task-types' },
        ],
    },
});

const groups = computed(() =>
    props.brands.map((brand) => ({
        brand,
        taskTypes: props.taskTypes.filter(
            (taskType) => taskType.brand_id === brand.id,
        ),
    })),
);

const dialogOpen = ref(false);
const editingId = ref<number | null>(null);
const editingTaskType = computed(
    () =>
        props.taskTypes.find((taskType) => taskType.id === editingId.value) ??
        null,
);

const form = useForm({
    brand_id: null as number | null,
    name: '',
    instructions: '',
    keywords: [] as string[],
    agent_notes_enabled: false,
    images: [] as File[],
});

const keywordDraft = ref('');

const addKeyword = () => {
    const keyword = keywordDraft.value.trim();

    keywordDraft.value = '';

    if (
        keyword === '' ||
        form.keywords.some(
            (existing) => existing.toLowerCase() === keyword.toLowerCase(),
        )
    ) {
        return;
    }

    form.keywords = [...form.keywords, keyword];
};

const removeKeyword = (index: number) => {
    form.keywords = form.keywords.filter(
        (_, keywordIndex) => keywordIndex !== index,
    );
};

const openCreate = () => {
    form.reset();
    form.clearErrors();
    form.brand_id = props.brands[0]?.id ?? null;
    keywordDraft.value = '';
    editingId.value = null;
    dialogOpen.value = true;
};

const openEdit = (taskType: TaskType) => {
    form.reset();
    form.clearErrors();
    form.brand_id = taskType.brand_id;
    form.name = taskType.name;
    form.instructions = taskType.instructions ?? '';
    form.keywords = [...taskType.keywords];
    form.agent_notes_enabled = taskType.agent_notes_enabled;
    form.images = [];
    keywordDraft.value = '';
    editingId.value = taskType.id;
    dialogOpen.value = true;
};

const closeDialog = () => {
    dialogOpen.value = false;
    editingId.value = null;
    form.reset();
    form.images = [];
    keywordDraft.value = '';
};

const submit = () => {
    const options = {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => closeDialog(),
    };

    if (editingTaskType.value) {
        form.transform((data) => ({ ...data, _method: 'patch' })).post(
            `/admin/task-types/${editingTaskType.value.id}`,
            options,
        );

        return;
    }

    form.transform((data) => data).post('/admin/task-types', options);
};

const addFiles = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);

    form.images = [...form.images, ...files];
    input.value = '';
};

const removeFile = (index: number) => {
    form.images = form.images.filter((_, fileIndex) => fileIndex !== index);
};

const removeImage = (image: TaskTypeImage) => {
    if (!editingTaskType.value) {
        return;
    }

    router.delete(
        `/admin/task-types/${editingTaskType.value.id}/images/${image.id}`,
        { preserveScroll: true, only: ['taskTypes'] },
    );
};

// Drag and drop inside a brand section rewrites that section's order and the
// server stores it as position, which is what the builder reads.
const dragState = ref<{ brandId: number; id: number } | null>(null);
const dragOverId = ref<number | null>(null);

const persistOrder = (ids: number[]) => {
    router.patch(
        '/admin/task-types/reorder',
        { ids },
        { preserveScroll: true, preserveState: true, only: ['taskTypes'] },
    );
};

const onDragStart = (taskType: TaskType, event: DragEvent) => {
    dragState.value = { brandId: taskType.brand_id, id: taskType.id };

    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(taskType.id));
    }
};

const onDrop = (
    group: { brand: Brand; taskTypes: TaskType[] },
    target: TaskType,
) => {
    dragOverId.value = null;
    const from = dragState.value;
    dragState.value = null;

    if (!from || from.brandId !== group.brand.id || from.id === target.id) {
        return;
    }

    const ids = group.taskTypes.map((taskType) => taskType.id);
    const fromIndex = ids.indexOf(from.id);

    if (fromIndex === -1) {
        return;
    }

    ids.splice(fromIndex, 1);
    ids.splice(ids.indexOf(target.id), 0, from.id);
    persistOrder(ids);
};

const move = (
    group: { brand: Brand; taskTypes: TaskType[] },
    taskType: TaskType,
    direction: -1 | 1,
) => {
    const ids = group.taskTypes.map((item) => item.id);
    const index = ids.indexOf(taskType.id);
    const next = index + direction;

    if (index === -1 || next < 0 || next >= ids.length) {
        return;
    }

    [ids[index], ids[next]] = [ids[next], ids[index]];
    persistOrder(ids);
};

const deletingId = ref<number | null>(null);
const deletingTaskType = computed(
    () =>
        props.taskTypes.find((taskType) => taskType.id === deletingId.value) ??
        null,
);
const deletePassword = ref('');
const deleteError = ref('');
const deleting = ref(false);

const startDeleting = (taskType: TaskType) => {
    deletePassword.value = '';
    deleteError.value = '';
    deletingId.value = taskType.id;
};

const confirmDestroy = (taskType: TaskType) => {
    if (!deletePassword.value || deleting.value) {
        return;
    }

    deleting.value = true;
    deleteError.value = '';

    router.delete(`/admin/task-types/${taskType.id}`, {
        data: { password: deletePassword.value },
        preserveScroll: true,
        onSuccess: () => {
            deletingId.value = null;
        },
        onError: (errors) => {
            deleteError.value = errors.password ?? 'Something went wrong.';
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};
</script>

<template>
    <Head title="Task types" />

    <div class="flex flex-1 flex-col gap-6 p-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold">Task types</h1>
                <p class="text-sm text-muted-foreground">
                    Categories agents pick when starting a timer. Drag them to
                    set the order shown in their builder, and attach
                    instructions or screenshots so they know what to do.
                </p>
            </div>
            <Button v-if="brands.length > 0" @click="openCreate">
                <Plus class="h-4 w-4" />
                Add task type
            </Button>
        </header>

        <section
            v-if="brands.length === 0"
            class="rounded-lg border border-dashed p-6 text-sm text-muted-foreground"
        >
            You need to
            <Link
                href="/admin/brands"
                class="font-medium text-primary hover:underline"
            >
                create a project
            </Link>
            before adding task types.
        </section>

        <section v-else class="space-y-5">
            <div
                v-for="group in groups"
                :key="group.brand.id"
                class="overflow-hidden rounded-xl border-2 text-card-foreground"
                :style="{ borderColor: group.brand.color }"
            >
                <div class="flex items-center gap-2 border-b px-5 py-3">
                    <span
                        class="h-2.5 w-2.5 rounded-full"
                        :style="{ backgroundColor: group.brand.color }"
                    />
                    <h2 class="text-base font-semibold">
                        {{ group.brand.name }}
                    </h2>
                    <Badge variant="secondary">{{
                        group.taskTypes.length
                    }}</Badge>
                    <span class="ml-auto text-xs text-muted-foreground">
                        Drag to reorder
                    </span>
                </div>

                <ul class="divide-y">
                    <li
                        v-if="group.taskTypes.length === 0"
                        class="px-5 py-6 text-sm text-muted-foreground"
                    >
                        No task types yet. Agents of {{ group.brand.name }}
                        won't see any category until you add one.
                    </li>

                    <li
                        v-for="(taskType, index) in group.taskTypes"
                        :key="taskType.id"
                        draggable="true"
                        class="flex items-center gap-3 px-4 py-2.5 transition-colors"
                        :class="
                            dragOverId === taskType.id
                                ? 'bg-accent/60'
                                : 'hover:bg-accent/30'
                        "
                        @dragstart="onDragStart(taskType, $event)"
                        @dragend="
                            dragState = null;
                            dragOverId = null;
                        "
                        @dragover.prevent="dragOverId = taskType.id"
                        @drop.prevent="onDrop(group, taskType)"
                    >
                        <GripVertical
                            class="h-4 w-4 shrink-0 cursor-grab text-muted-foreground"
                        />

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">
                                {{ taskType.name }}
                            </p>
                            <p
                                class="mt-0.5 flex flex-wrap items-center gap-3 text-xs text-muted-foreground"
                            >
                                <span
                                    v-if="taskType.instructions"
                                    class="inline-flex items-center gap-1"
                                >
                                    <FileText class="h-3 w-3" />
                                    Instructions
                                </span>
                                <span
                                    v-if="taskType.keywords.length > 0"
                                    class="inline-flex items-center gap-1"
                                >
                                    <Tags class="h-3 w-3" />
                                    {{ taskType.keywords.length }}
                                    {{
                                        taskType.keywords.length === 1
                                            ? 'keyword'
                                            : 'keywords'
                                    }}
                                </span>
                                <span
                                    v-if="taskType.agent_notes_enabled"
                                    class="inline-flex items-center gap-1"
                                >
                                    <StickyNote class="h-3 w-3" />
                                    Agent notes
                                </span>
                                <span
                                    v-if="taskType.images.length > 0"
                                    class="inline-flex items-center gap-1"
                                >
                                    <ImageIcon class="h-3 w-3" />
                                    {{ taskType.images.length }}
                                    {{
                                        taskType.images.length === 1
                                            ? 'image'
                                            : 'images'
                                    }}
                                </span>
                                <span
                                    v-if="
                                        !taskType.instructions &&
                                        taskType.images.length === 0
                                    "
                                >
                                    No instructions
                                </span>
                            </p>
                        </div>

                        <div class="flex items-center gap-0.5">
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                title="Move up"
                                :disabled="index === 0"
                                @click="move(group, taskType, -1)"
                            >
                                <ArrowUp class="h-4 w-4" />
                                <span class="sr-only">Move up</span>
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                title="Move down"
                                :disabled="index === group.taskTypes.length - 1"
                                @click="move(group, taskType, 1)"
                            >
                                <ArrowDown class="h-4 w-4" />
                                <span class="sr-only">Move down</span>
                            </Button>
                            <Button
                                variant="ghost"
                                size="sm"
                                title="Edit task type"
                                @click="openEdit(taskType)"
                            >
                                <Pencil class="h-4 w-4" />
                                Edit
                            </Button>
                            <Popover
                                :open="deletingId === taskType.id"
                                @update:open="
                                    (open: boolean) =>
                                        open
                                            ? startDeleting(taskType)
                                            : (deletingId = null)
                                "
                            >
                                <PopoverTrigger as-child>
                                    <Button
                                        variant="ghost"
                                        size="icon-sm"
                                        class="text-destructive hover:text-destructive"
                                        title="Delete"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                        <span class="sr-only">Delete</span>
                                    </Button>
                                </PopoverTrigger>
                                <PopoverContent
                                    align="end"
                                    class="w-72 space-y-3"
                                >
                                    <p class="text-sm">
                                        Delete
                                        <span class="font-medium"
                                            >"{{
                                                deletingTaskType?.name
                                            }}"</span
                                        >? This permanently deletes every timer
                                        logged under it. This can't be undone.
                                    </p>
                                    <div class="grid gap-1.5">
                                        <Label
                                            :for="`delete-${taskType.id}`"
                                            class="text-xs"
                                        >
                                            Confirm with your password
                                        </Label>
                                        <Input
                                            :id="`delete-${taskType.id}`"
                                            v-model="deletePassword"
                                            type="password"
                                            autocomplete="current-password"
                                            @keydown.enter="
                                                confirmDestroy(taskType)
                                            "
                                        />
                                        <p
                                            v-if="deleteError"
                                            class="text-xs text-destructive"
                                        >
                                            {{ deleteError }}
                                        </p>
                                    </div>
                                    <div class="flex justify-end gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            @click="deletingId = null"
                                        >
                                            Cancel
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            size="sm"
                                            :disabled="
                                                !deletePassword || deleting
                                            "
                                            @click="confirmDestroy(taskType)"
                                        >
                                            <Spinner v-if="deleting" />
                                            Delete
                                        </Button>
                                    </div>
                                </PopoverContent>
                            </Popover>
                        </div>
                    </li>
                </ul>
            </div>
        </section>

        <Dialog
            v-model:open="dialogOpen"
            @update:open="(open) => !open && closeDialog()"
        >
            <DialogContent class="sm:max-w-4xl">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            editingTaskType ? 'Edit task type' : 'Add task type'
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        Brand, name, instructions and reference screenshots all
                        show up for the agent when they pick this task type.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-6 md:grid-cols-[minmax(0,1fr)_18rem]">
                    <div class="grid gap-4">
                        <div class="grid gap-2">
                            <Label for="task-type-name">Name</Label>
                            <Input
                                id="task-type-name"
                                v-model="form.name"
                                placeholder="e.g. Content update"
                                autocomplete="off"
                            />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="task-type-keyword">Keywords</Label>
                            <div class="flex gap-2">
                                <Input
                                    id="task-type-keyword"
                                    v-model="keywordDraft"
                                    placeholder="Add a keyword and press Enter…"
                                    autocomplete="off"
                                    @keydown.enter.prevent="addKeyword"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    :disabled="keywordDraft.trim() === ''"
                                    @click="addKeyword"
                                >
                                    Add
                                </Button>
                            </div>
                            <div
                                v-if="form.keywords.length > 0"
                                class="flex flex-wrap gap-1.5"
                            >
                                <Badge
                                    v-for="(keyword, index) in form.keywords"
                                    :key="keyword"
                                    variant="secondary"
                                    class="gap-1 pr-1.5"
                                >
                                    {{ keyword }}
                                    <button
                                        type="button"
                                        class="rounded-full text-muted-foreground transition hover:text-foreground"
                                        :title="`Remove ${keyword}`"
                                        @click="removeKeyword(index)"
                                    >
                                        <X class="h-3 w-3" />
                                        <span class="sr-only">
                                            Remove {{ keyword }}
                                        </span>
                                    </button>
                                </Badge>
                            </div>
                            <p class="text-xs text-muted-foreground">
                                Short terms agents can copy to the clipboard
                                from their timer page.
                            </p>
                            <InputError :message="form.errors.keywords" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="task-type-agent-notes">
                                Agent notes
                            </Label>
                            <Label
                                for="task-type-agent-notes"
                                class="flex cursor-pointer items-start gap-2 rounded-md border px-3 py-2 text-sm font-normal"
                            >
                                <Checkbox
                                    id="task-type-agent-notes"
                                    :model-value="form.agent_notes_enabled"
                                    @update:model-value="
                                        (value: boolean | 'indeterminate') =>
                                            (form.agent_notes_enabled =
                                                value === true)
                                    "
                                />
                                <span class="min-w-0">
                                    Let the agent write free notes on this task
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        A notes panel shows up next to their
                                        timer and saves as they type.
                                    </span>
                                </span>
                            </Label>
                        </div>

                        <div class="grid gap-2">
                            <Label>Brand</Label>
                            <div class="grid gap-2">
                                <Label
                                    v-for="brand in brands"
                                    :key="brand.id"
                                    class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm font-normal"
                                    :style="
                                        form.brand_id === brand.id
                                            ? { borderColor: brand.color }
                                            : undefined
                                    "
                                    @click="form.brand_id = brand.id"
                                >
                                    <Checkbox
                                        :model-value="
                                            form.brand_id === brand.id
                                        "
                                        @click.stop
                                        @update:model-value="
                                            form.brand_id = brand.id
                                        "
                                    />
                                    <span
                                        class="h-2 w-2 shrink-0 rounded-full"
                                        :style="{
                                            backgroundColor: brand.color,
                                        }"
                                    />
                                    {{ brand.name }}
                                </Label>
                            </div>
                            <InputError :message="form.errors.brand_id" />
                        </div>

                        <div class="grid gap-2">
                            <Label>Instructions</Label>
                            <RichTextEditor
                                v-model="form.instructions"
                                placeholder="Steps, links and notes for this task type…"
                            />
                            <InputError :message="form.errors.instructions" />
                        </div>
                    </div>

                    <div class="grid content-start gap-3">
                        <Label>Reference images</Label>

                        <div
                            v-if="
                                editingTaskType &&
                                editingTaskType.images.length > 0
                            "
                            class="grid gap-2"
                        >
                            <div
                                v-for="image in editingTaskType.images"
                                :key="image.id"
                                class="group relative overflow-hidden rounded-lg border"
                            >
                                <img
                                    :src="image.url"
                                    :alt="image.name"
                                    class="h-24 w-full object-cover"
                                />
                                <button
                                    type="button"
                                    class="absolute top-1 right-1 rounded-full bg-background/90 p-1 text-destructive shadow-sm"
                                    :title="`Remove ${image.name}`"
                                    @click="removeImage(image)"
                                >
                                    <X class="h-3.5 w-3.5" />
                                    <span class="sr-only">
                                        Remove {{ image.name }}
                                    </span>
                                </button>
                            </div>
                        </div>

                        <label
                            class="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-lg border border-dashed px-3 py-8 text-center text-xs text-muted-foreground transition hover:border-primary/60 hover:text-foreground"
                        >
                            <ImageIcon class="h-5 w-5" />
                            Click to upload images
                            <span class="text-[11px]">
                                PNG, JPG or WebP up to 5 MB
                            </span>
                            <input
                                type="file"
                                accept="image/*"
                                multiple
                                class="sr-only"
                                @change="addFiles"
                            />
                        </label>

                        <ul v-if="form.images.length > 0" class="grid gap-1.5">
                            <li
                                v-for="(file, index) in form.images"
                                :key="`${file.name}-${index}`"
                                class="flex items-center gap-2 rounded-md border px-2 py-1.5 text-xs"
                            >
                                <ImageIcon
                                    class="h-3.5 w-3.5 shrink-0 text-muted-foreground"
                                />
                                <span class="truncate">{{ file.name }}</span>
                                <button
                                    type="button"
                                    class="ml-auto text-muted-foreground hover:text-destructive"
                                    title="Remove file"
                                    @click="removeFile(index)"
                                >
                                    <X class="h-3.5 w-3.5" />
                                    <span class="sr-only">Remove file</span>
                                </button>
                            </li>
                        </ul>
                        <InputError :message="form.errors.images" />
                    </div>
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="closeDialog"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        :disabled="form.processing"
                        @click="submit"
                    >
                        <Spinner v-if="form.processing" />
                        {{
                            editingTaskType
                                ? 'Save changes'
                                : 'Create task type'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
