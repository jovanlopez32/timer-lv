<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    Check,
    Copy,
    Pencil,
    Plus,
    Search,
    Trash2,
    TriangleAlert,
    X,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { copyText } from '@/lib/clipboard';
import { dashboard } from '@/routes';

type Brand = { id: number; name: string; color: string };

type Agent = {
    id: number;
    name: string;
    slug: string;
    brand_ids: number[];
    brands: Brand[];
    created_at: string;
};

const props = defineProps<{ agents: Agent[]; brands: Brand[] }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Settings', href: '/admin/agents' },
            { title: 'Agents', href: '/admin/agents' },
        ],
    },
});

const search = ref('');
const brandFilter = ref<number | null>(null);

const filteredAgents = computed(() => {
    const term = search.value.trim().toLowerCase();

    return props.agents.filter((agent) => {
        const matchesBrand =
            brandFilter.value === null ||
            agent.brand_ids.includes(brandFilter.value);
        const matchesSearch =
            term === '' ||
            agent.name.toLowerCase().includes(term) ||
            agent.slug.toLowerCase().includes(term);

        return matchesBrand && matchesSearch;
    });
});

// One section per brand so each team reads as its own block; an agent tagged
// with several brands intentionally shows up in each of them.
const groups = computed(() =>
    props.brands
        .map((brand) => ({
            brand,
            agents: filteredAgents.value.filter((agent) =>
                agent.brand_ids.includes(brand.id),
            ),
        }))
        .filter((group) => group.agents.length > 0),
);

const justCopied = ref<number | null>(null);
const copyFailed = ref<number | null>(null);
const editing = ref<Agent | null>(null);
const deleting = ref<Agent | null>(null);

const createOpen = ref(false);
const newBrandIds = ref<number[]>([]);
const editBrandIds = ref<number[]>([]);

const toggleBrand = (selected: number[], brandId: number) => {
    const index = selected.indexOf(brandId);

    if (index === -1) {
        selected.push(brandId);
    } else {
        selected.splice(index, 1);
    }
};

const openCreate = () => {
    newBrandIds.value = [];
    createOpen.value = true;
};

const publicUrl = (slug: string) => `${window.location.origin}/${slug}`;

const copyLink = async (agent: Agent) => {
    const copied = await copyText(publicUrl(agent.slug));

    if (!copied) {
        copyFailed.value = agent.id;

        return;
    }

    justCopied.value = agent.id;
    window.setTimeout(() => {
        if (justCopied.value === agent.id) {
            justCopied.value = null;
        }
    }, 1600);
};

const destroy = (agent: Agent) => {
    deleting.value = agent;
};

const confirmDestroy = () => {
    if (!deleting.value) {
        return;
    }

    const agent = deleting.value;
    deleting.value = null;
    router.delete(`/admin/agents/${agent.id}`, { preserveScroll: true });
};

const openEdit = (agent: Agent) => {
    editing.value = agent;
    editBrandIds.value = [...agent.brand_ids];
};

const clearFilters = () => {
    search.value = '';
    brandFilter.value = null;
};
</script>

<template>
    <Head title="Agents" />

    <div class="flex flex-1 flex-col gap-6 p-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold">Agents</h1>
                <p class="text-sm text-muted-foreground">
                    Grouped by brand. Copy a public link and share it with the
                    person tracking their time.
                </p>
            </div>
            <Button v-if="brands.length > 0" @click="openCreate">
                <Plus class="h-4 w-4" />
                Add agent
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
                create a brand
            </Link>
            before adding agents.
        </section>

        <template v-else>
            <div class="flex flex-wrap items-center gap-3">
                <div class="relative w-full sm:max-w-xs">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        v-model="search"
                        placeholder="Search agents…"
                        class="pl-8"
                        autocomplete="off"
                    />
                    <button
                        v-if="search"
                        type="button"
                        class="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                        title="Clear search"
                        @click="search = ''"
                    >
                        <X class="h-4 w-4" />
                        <span class="sr-only">Clear search</span>
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        :class="[
                            'rounded-full border px-3 py-1 text-xs font-medium transition',
                            brandFilter === null
                                ? 'bg-accent text-accent-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        ]"
                        @click="brandFilter = null"
                    >
                        All teams
                    </button>
                    <button
                        v-for="brand in brands"
                        :key="brand.id"
                        type="button"
                        :class="[
                            'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition',
                            brandFilter === brand.id
                                ? 'bg-accent text-accent-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        ]"
                        :style="
                            brandFilter === brand.id
                                ? { borderColor: brand.color }
                                : undefined
                        "
                        @click="brandFilter = brand.id"
                    >
                        <span
                            class="h-2 w-2 shrink-0 rounded-full"
                            :style="{ backgroundColor: brand.color }"
                        />
                        {{ brand.name }}
                    </button>
                </div>

                <span class="ml-auto text-xs text-muted-foreground">
                    {{ filteredAgents.length }} of {{ agents.length }}
                </span>
            </div>

            <section
                v-if="filteredAgents.length === 0"
                class="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground"
            >
                No agents match these filters.
                <button
                    type="button"
                    class="ml-1 font-medium text-primary hover:underline"
                    @click="clearFilters"
                >
                    Clear filters
                </button>
            </section>

            <section
                v-for="group in groups"
                :key="group.brand.id"
                class="space-y-2"
            >
                <div class="flex items-center gap-2">
                    <span
                        class="h-2.5 w-2.5 rounded-full"
                        :style="{ backgroundColor: group.brand.color }"
                    />
                    <h2 class="text-sm font-semibold">
                        {{ group.brand.name }}
                    </h2>
                    <span class="text-xs text-muted-foreground">
                        {{ group.agents.length }}
                        {{ group.agents.length === 1 ? 'agent' : 'agents' }}
                    </span>
                </div>

                <div
                    class="overflow-x-auto rounded-xl border-2 text-card-foreground"
                    :style="{ borderColor: group.brand.color }"
                >
                    <Table class="min-w-[760px]">
                        <TableHeader>
                            <TableRow>
                                <TableHead class="px-5">Name</TableHead>
                                <TableHead class="px-5">Brands</TableHead>
                                <TableHead class="px-5">Public link</TableHead>
                                <TableHead class="w-80 px-5 text-right">
                                    Actions
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="agent in group.agents"
                                :key="agent.id"
                            >
                                <TableCell class="px-5 py-4 font-medium">
                                    {{ agent.name }}
                                </TableCell>
                                <TableCell class="px-5 py-4">
                                    <div class="flex flex-wrap gap-1.5">
                                        <span
                                            v-for="brand in agent.brands"
                                            :key="brand.id"
                                            class="inline-flex items-center gap-1.5 rounded-full border px-2 py-0.5 text-xs font-medium"
                                        >
                                            <span
                                                class="h-2 w-2 shrink-0 rounded-full"
                                                :style="{
                                                    backgroundColor:
                                                        brand.color,
                                                }"
                                            />
                                            {{ brand.name }}
                                        </span>
                                    </div>
                                </TableCell>
                                <TableCell class="px-5 py-4">
                                    <Link
                                        :href="`/${agent.slug}`"
                                        class="font-mono text-sm text-primary hover:underline"
                                    >
                                        /{{ agent.slug }}
                                    </Link>
                                </TableCell>
                                <TableCell class="px-5 py-4 text-right">
                                    <div class="flex justify-end gap-2">
                                        <Button
                                            :variant="
                                                justCopied === agent.id
                                                    ? 'secondary'
                                                    : 'outline'
                                            "
                                            size="sm"
                                            :title="
                                                copyFailed === agent.id
                                                    ? 'Copy failed — select the link manually'
                                                    : 'Copy public link'
                                            "
                                            @click="copyLink(agent)"
                                        >
                                            <Check
                                                v-if="justCopied === agent.id"
                                                class="h-4 w-4 text-emerald-500"
                                            />
                                            <Copy v-else class="h-4 w-4" />
                                            {{
                                                justCopied === agent.id
                                                    ? 'Copied'
                                                    : 'Copy URL'
                                            }}
                                        </Button>
                                        <Button
                                            variant="default"
                                            size="sm"
                                            title="Edit"
                                            @click="openEdit(agent)"
                                        >
                                            <Pencil class="h-4 w-4" />
                                            Edit
                                        </Button>
                                        <Button
                                            variant="destructive"
                                            size="sm"
                                            title="Delete"
                                            @click="destroy(agent)"
                                        >
                                            <Trash2 class="h-4 w-4" />
                                            Delete
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </section>
        </template>

        <Dialog v-model:open="createOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add agent</DialogTitle>
                </DialogHeader>
                <Form
                    action="/admin/agents"
                    method="post"
                    :reset-on-success="true"
                    v-slot="{ errors, processing }"
                    @success="createOpen = false"
                    class="grid gap-4"
                >
                    <div class="grid gap-2">
                        <Label for="create-name">Name</Label>
                        <Input
                            id="create-name"
                            name="name"
                            required
                            autocomplete="off"
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label>Brands</Label>
                        <div class="grid gap-2">
                            <Label
                                v-for="brand in brands"
                                :key="brand.id"
                                class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm font-normal"
                                :style="
                                    newBrandIds.includes(brand.id)
                                        ? { borderColor: brand.color }
                                        : undefined
                                "
                            >
                                <Checkbox
                                    :model-value="
                                        newBrandIds.includes(brand.id)
                                    "
                                    @click.stop
                                    @update:model-value="
                                        toggleBrand(newBrandIds, brand.id)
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
                        <input
                            v-for="id in newBrandIds"
                            :key="id"
                            type="hidden"
                            name="brand_ids[]"
                            :value="id"
                        />
                        <InputError :message="errors.brand_ids" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="createOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Create agent
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="editing !== null"
            @update:open="(open) => !open && (editing = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Edit agent</DialogTitle>
                </DialogHeader>
                <Form
                    v-if="editing"
                    :action="`/admin/agents/${editing.id}`"
                    method="patch"
                    v-slot="{ errors, processing }"
                    @success="editing = null"
                    class="grid gap-4"
                >
                    <div class="grid gap-2">
                        <Label for="edit-name">Name</Label>
                        <Input
                            id="edit-name"
                            name="name"
                            :default-value="editing.name"
                            required
                        />
                        <InputError :message="errors.name" />
                    </div>
                    <div class="grid gap-2">
                        <Label>Brands</Label>
                        <div class="grid gap-2">
                            <Label
                                v-for="brand in brands"
                                :key="brand.id"
                                class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm font-normal"
                                :style="
                                    editBrandIds.includes(brand.id)
                                        ? { borderColor: brand.color }
                                        : undefined
                                "
                            >
                                <Checkbox
                                    :model-value="
                                        editBrandIds.includes(brand.id)
                                    "
                                    @click.stop
                                    @update:model-value="
                                        toggleBrand(editBrandIds, brand.id)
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
                        <input
                            v-for="id in editBrandIds"
                            :key="id"
                            type="hidden"
                            name="brand_ids[]"
                            :value="id"
                        />
                        <InputError :message="errors.brand_ids" />
                    </div>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="editing = null"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="processing">
                            <Spinner v-if="processing" />
                            Save changes
                        </Button>
                    </DialogFooter>
                </Form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="deleting !== null"
            @update:open="(open) => !open && (deleting = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete agent</DialogTitle>
                </DialogHeader>
                <Alert variant="destructive">
                    <TriangleAlert class="h-4 w-4" />
                    <AlertTitle>Confirm deletion</AlertTitle>
                    <AlertDescription>
                        This will delete "{{ deleting?.name }}". This action
                        cannot be undone.
                    </AlertDescription>
                </Alert>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="deleting = null"
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        @click="confirmDestroy"
                    >
                        Delete agent
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
