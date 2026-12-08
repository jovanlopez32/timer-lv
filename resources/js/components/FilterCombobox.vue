<script setup lang="ts">
import { Check, ChevronsUpDown } from 'lucide-vue-next';
import { computed, ref } from 'vue';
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
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

type Option = { id: number; label: string };

const props = defineProps<{
    options: Option[];
    placeholder: string;
    searchPlaceholder: string;
    emptyLabel: string;
}>();

const model = defineModel<number | null>({ default: null });

const open = ref(false);

const selected = computed(
    () => props.options.find((option) => option.id === model.value) ?? null,
);

const select = (option: Option | null) => {
    model.value = option?.id ?? null;
    open.value = false;
};
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                variant="outline"
                role="combobox"
                :aria-expanded="open"
                class="justify-between font-normal"
            >
                <span class="truncate">
                    {{ selected ? selected.label : placeholder }}
                </span>
                <ChevronsUpDown class="ml-2 h-4 w-4 shrink-0 opacity-50" />
            </Button>
        </PopoverTrigger>
        <PopoverContent class="w-[--reka-popover-trigger-width] p-0">
            <Command>
                <CommandInput :placeholder="searchPlaceholder" />
                <CommandList>
                    <CommandEmpty>{{ emptyLabel }}</CommandEmpty>
                    <CommandGroup>
                        <CommandItem value="all" @select="select(null)">
                            <Check
                                :class="
                                    cn(
                                        'mr-2 h-4 w-4',
                                        model === null
                                            ? 'opacity-100'
                                            : 'opacity-0',
                                    )
                                "
                            />
                            {{ placeholder }}
                        </CommandItem>
                    </CommandGroup>
                    <CommandGroup>
                        <CommandItem
                            v-for="option in options"
                            :key="option.id"
                            :value="option.label"
                            @select="select(option)"
                        >
                            <Check
                                :class="
                                    cn(
                                        'mr-2 h-4 w-4',
                                        model === option.id
                                            ? 'opacity-100'
                                            : 'opacity-0',
                                    )
                                "
                            />
                            {{ option.label }}
                        </CommandItem>
                    </CommandGroup>
                </CommandList>
            </Command>
        </PopoverContent>
    </Popover>
</template>
