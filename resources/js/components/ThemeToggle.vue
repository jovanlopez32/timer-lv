<script setup lang="ts">
import { Moon, Sun } from 'lucide-vue-next';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/composables/useAppearance';

const { resolvedAppearance, updateAppearance } = useAppearance();

const isDark = computed(() => resolvedAppearance.value === 'dark');

const toggle = (event: MouseEvent) => {
    updateAppearance(isDark.value ? 'light' : 'dark', event);
};
</script>

<template>
    <Button
        type="button"
        variant="outline"
        size="icon"
        class="rounded-full backdrop-blur"
        :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
        @click="toggle"
    >
        <Sun v-if="isDark" class="h-4 w-4" />
        <Moon v-else class="h-4 w-4" />
        <span class="sr-only">
            {{ isDark ? 'Switch to light mode' : 'Switch to dark mode' }}
        </span>
    </Button>
</template>
