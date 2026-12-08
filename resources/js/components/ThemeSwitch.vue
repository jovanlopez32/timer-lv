<script setup lang="ts">
import { Moon } from 'lucide-vue-next';
import { computed } from 'vue';
import { useAppearance } from '@/composables/useAppearance';
import { cn } from '@/lib/utils';

const { resolvedAppearance, updateAppearance } = useAppearance();

const isDark = computed(() => resolvedAppearance.value === 'dark');

const toggle = () => {
    updateAppearance(isDark.value ? 'light' : 'dark');
};
</script>

<template>
    <div
        class="flex items-center justify-between gap-3 rounded-md px-2 py-1.5 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
    >
        <span
            class="flex min-w-0 items-center gap-2 text-sm text-sidebar-foreground/80 group-data-[collapsible=icon]:hidden"
        >
            <Moon class="h-4 w-4 shrink-0" />
            <span class="truncate">Dark mode</span>
        </span>

        <button
            type="button"
            role="switch"
            :aria-checked="isDark"
            :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
            :class="
                cn(
                    'relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    isDark ? 'bg-primary' : 'bg-input',
                )
            "
            @click="toggle"
        >
            <span
                :class="
                    cn(
                        'inline-block h-4 w-4 rounded-full bg-background transition-transform',
                        isDark ? 'translate-x-[18px]' : 'translate-x-0.5',
                    )
                "
            />
            <span class="sr-only">Dark mode</span>
        </button>
    </div>
</template>
