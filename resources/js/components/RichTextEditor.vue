<script setup lang="ts">
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import {
    Bold,
    Heading2,
    Italic,
    Link2,
    List,
    ListOrdered,
    Quote,
    Redo2,
    Strikethrough,
    Underline,
    Undo2,
} from 'lucide-vue-next';
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

const props = withDefaults(
    defineProps<{ modelValue: string; placeholder?: string }>(),
    { placeholder: 'Add instructions for this task type…' },
);

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const isEmpty = ref(props.modelValue.trim() === '');

const editor = useEditor({
    content: props.modelValue,
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3] },
            link: {
                openOnClick: false,
                HTMLAttributes: {
                    rel: 'noopener noreferrer',
                    target: '_blank',
                    class: 'underline',
                },
            },
        }),
    ],
    editorProps: {
        attributes: {
            class: cn(
                'min-h-32 w-full px-3 py-2 text-sm leading-relaxed outline-none',
                '[&_a]:text-primary [&_blockquote]:border-l-2 [&_blockquote]:pl-3 [&_blockquote]:text-muted-foreground',
                '[&_h2]:mt-3 [&_h2]:text-base [&_h2]:font-semibold [&_h3]:mt-2 [&_h3]:text-sm [&_h3]:font-semibold',
                '[&_ol]:list-decimal [&_ol]:pl-5 [&_p]:my-1.5 [&_pre]:rounded-md [&_pre]:bg-muted [&_pre]:p-2',
                '[&_ul]:list-disc [&_ul]:pl-5',
            ),
        },
    },
    onUpdate: ({ editor: instance }) => {
        isEmpty.value = instance.isEmpty;
        emit('update:modelValue', instance.getHTML());
    },
});

watch(
    () => props.modelValue,
    (value) => {
        if (!editor.value || value === editor.value.getHTML()) {
            return;
        }

        isEmpty.value = value.trim() === '';
        editor.value.commands.setContent(value, { emitUpdate: false });
    },
);

const setLink = () => {
    if (!editor.value) {
        return;
    }

    const previous =
        (editor.value.getAttributes('link').href as string | undefined) ??
        'https://';
    const url = window.prompt('Link URL', previous);

    if (url === null) {
        return;
    }

    if (url.trim() === '') {
        editor.value.chain().focus().extendMarkRange('link').unsetLink().run();

        return;
    }

    editor.value
        .chain()
        .focus()
        .extendMarkRange('link')
        .setLink({ href: url.trim() })
        .run();
};

const toolbar = [
    {
        label: 'Bold',
        icon: Bold,
        isActive: () => editor.value?.isActive('bold') ?? false,
        run: () => editor.value?.chain().focus().toggleBold().run(),
    },
    {
        label: 'Italic',
        icon: Italic,
        isActive: () => editor.value?.isActive('italic') ?? false,
        run: () => editor.value?.chain().focus().toggleItalic().run(),
    },
    {
        label: 'Underline',
        icon: Underline,
        isActive: () => editor.value?.isActive('underline') ?? false,
        run: () => editor.value?.chain().focus().toggleUnderline().run(),
    },
    {
        label: 'Strikethrough',
        icon: Strikethrough,
        isActive: () => editor.value?.isActive('strike') ?? false,
        run: () => editor.value?.chain().focus().toggleStrike().run(),
    },
    {
        label: 'Heading',
        icon: Heading2,
        isActive: () =>
            editor.value?.isActive('heading', { level: 2 }) ?? false,
        run: () =>
            editor.value?.chain().focus().toggleHeading({ level: 2 }).run(),
    },
    {
        label: 'Bullet list',
        icon: List,
        isActive: () => editor.value?.isActive('bulletList') ?? false,
        run: () => editor.value?.chain().focus().toggleBulletList().run(),
    },
    {
        label: 'Numbered list',
        icon: ListOrdered,
        isActive: () => editor.value?.isActive('orderedList') ?? false,
        run: () => editor.value?.chain().focus().toggleOrderedList().run(),
    },
    {
        label: 'Quote',
        icon: Quote,
        isActive: () => editor.value?.isActive('blockquote') ?? false,
        run: () => editor.value?.chain().focus().toggleBlockquote().run(),
    },
    {
        label: 'Link',
        icon: Link2,
        isActive: () => editor.value?.isActive('link') ?? false,
        run: setLink,
    },
    {
        label: 'Undo',
        icon: Undo2,
        isActive: () => false,
        run: () => editor.value?.chain().focus().undo().run(),
    },
    {
        label: 'Redo',
        icon: Redo2,
        isActive: () => false,
        run: () => editor.value?.chain().focus().redo().run(),
    },
];
</script>

<template>
    <div
        class="rounded-lg border focus-within:ring-[3px] focus-within:ring-ring/50"
    >
        <div
            class="flex flex-wrap items-center gap-0.5 border-b bg-muted/40 px-1.5 py-1"
        >
            <Button
                v-for="item in toolbar"
                :key="item.label"
                type="button"
                variant="ghost"
                size="icon-sm"
                :title="item.label"
                :class="
                    item.isActive()
                        ? 'bg-accent text-foreground'
                        : 'text-muted-foreground'
                "
                @click="item.run()"
            >
                <component :is="item.icon" class="h-4 w-4" />
                <span class="sr-only">{{ item.label }}</span>
            </Button>
        </div>

        <div class="relative">
            <p
                v-if="isEmpty"
                class="pointer-events-none absolute top-2 left-3 text-sm text-muted-foreground"
            >
                {{ placeholder }}
            </p>
            <EditorContent :editor="editor" />
        </div>
    </div>
</template>
