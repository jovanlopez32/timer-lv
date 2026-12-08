<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AgentTaskChecklist from '@/components/AgentTaskChecklist.vue';

type AgentTask = {
    id: number;
    timer_id: number | null;
    body: string;
    notes: string;
    completed: boolean;
};

defineProps<{
    agent: { id: number; name: string; slug: string };
    tasks: AgentTask[];
    accent?: string | null;
}>();
</script>

<template>
    <!-- Plain-http sites have no Document PiP API, so the checklist pops out
    into this small real window instead. It is a normal Inertia page: theme,
    dialogs and the clipboard all behave like they do on the timer page. -->
    <Head :title="`Checklist · ${agent.name}`" />
    <main
        class="h-dvh overflow-hidden bg-background text-foreground antialiased"
    >
        <AgentTaskChecklist
            :agent-slug="agent.slug"
            :tasks="tasks"
            :accent="accent ?? undefined"
            windowed
        />
    </main>
</template>
