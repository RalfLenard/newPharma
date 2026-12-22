<script setup>
import { ref, watch, computed, nextTick, onMounted, onUnmounted } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { Search, Plus, Pencil, Trash2, X, CheckCircle2, AlertCircle } from '@lucide/vue'

const props = defineProps({
    itemNames: Object,
    filters: Object,
})

// Plain URLs, so this page doesn't depend on Ziggy or Wayfinder.
const BASE_URL = '/item-names'

const page = usePage()
const flash = computed(() => page.props.flash ?? {})

/* ---------- Search (debounced) ---------- */
const search = ref(props.filters?.search ?? '')
let timer = null

watch(search, (value) => {
    clearTimeout(timer)
    timer = setTimeout(() => {
        router.get(
            BASE_URL,
            { search: value || undefined },
            { preserveState: true, replace: true },
        )
    }, 300)
})

/* ---------- Add / Edit modal ---------- */
const showModal = ref(false)
const editing = ref(null) // the ItemName being edited, or null when adding
const nameInput = ref(null)

const form = useForm({ name: '' })

function focusInput() {
    nextTick(() => nameInput.value?.focus())
}

function openAdd() {
    editing.value = null
    form.reset()
    form.clearErrors()
    showModal.value = true
    focusInput()
}

function openEdit(itemName) {
    editing.value = itemName
    form.name = itemName.name
    form.clearErrors()
    showModal.value = true
    focusInput()
}

function closeModal() {
    showModal.value = false
    form.reset()
    form.clearErrors()
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: closeModal,
    }

    if (editing.value) {
        form.put(`${BASE_URL}/${editing.value.id}`, options)
    } else {
        form.post(BASE_URL, options)
    }
}

/* ---------- Delete ---------- */
const deleting = ref(null)
const deletingBusy = ref(false)

function destroy() {
    deletingBusy.value = true
    router.delete(`${BASE_URL}/${deleting.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = null
            deletingBusy.value = false
        },
    })
}

/* ---------- Esc closes whichever dialog is open ---------- */
function onKeydown(e) {
    if (e.key !== 'Escape') return
    if (showModal.value) closeModal()
    else if (deleting.value) deleting.value = null
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown)
    clearTimeout(timer)
})

/* ---------- Helpers ---------- */
function formatDate(value) {
    return new Date(value).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    })
}

function cleanLabel(label) {
    // Laravel paginator labels contain HTML entities (&laquo; Previous, Next &raquo;)
    return label.replace('&laquo;', '«').replace('&raquo;', '»')
}
</script>

<template>
    <Head title="Item names" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Item names</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    The names people can pick from when adding an item.
                </p>
            </div>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-sm transition hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                @click="openAdd"
            >
                <Plus class="size-4" />
                Add item name
            </button>
        </div>

        <!-- Flash messages -->
        <div
            v-if="flash.success"
            class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-400"
            role="status"
        >
            <CheckCircle2 class="size-4 shrink-0" />
            {{ flash.success }}
        </div>
        <div
            v-if="flash.error"
            class="flex items-center gap-2 rounded-lg border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive"
            role="alert"
        >
            <AlertCircle class="size-4 shrink-0" />
            {{ flash.error }}
        </div>

        <!-- Table card -->
        <div class="overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm">
            <!-- Toolbar -->
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4">
                <div class="relative w-full sm:max-w-xs">
                    <label for="search" class="sr-only">Search item names</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        id="search"
                        v-model="search"
                        type="search"
                        placeholder="Search item names"
                        class="w-full rounded-lg border border-input bg-background py-2 pl-9 pr-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    />
                </div>
                <p class="text-sm text-muted-foreground">
                    {{ itemNames.total }}
                    {{ itemNames.total === 1 ? 'item name' : 'item names' }}
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-border bg-muted/40 text-left text-muted-foreground">
                            <th scope="col" class="px-4 py-3 font-medium">Name</th>
                            <th scope="col" class="px-4 py-3 font-medium">Usage</th>
                            <th scope="col" class="px-4 py-3 font-medium">Added</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr
                            v-for="itemName in itemNames.data"
                            :key="itemName.id"
                            class="transition-colors hover:bg-muted/40"
                        >
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-md bg-primary/10 text-xs font-semibold uppercase text-primary"
                                        aria-hidden="true"
                                    >
                                        {{ itemName.name.charAt(0) }}
                                    </span>
                                    <span class="font-medium">{{ itemName.name }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    v-if="itemName.items_count > 0"
                                    class="inline-flex items-center rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium"
                                >
                                    {{ itemName.items_count }}
                                    {{ itemName.items_count === 1 ? 'item' : 'items' }}
                                </span>
                                <span v-else class="text-muted-foreground">Not used</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">
                                {{ formatDate(itemName.created_at) }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        :aria-label="`Edit ${itemName.name}`"
                                        @click="openEdit(itemName)"
                                    >
                                        <Pencil class="size-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-30"
                                        :disabled="itemName.items_count > 0"
                                        :title="itemName.items_count > 0 ? 'In use by existing items' : undefined"
                                        :aria-label="`Delete ${itemName.name}`"
                                        @click="deleting = itemName"
                                    >
                                        <Trash2 class="size-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="!itemNames.data.length">
                            <td colspan="4" class="px-4 py-16 text-center">
                                <p class="font-medium">
                                    {{ search ? 'No matches' : 'No item names yet' }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    <template v-if="search">
                                        Nothing matches “{{ search }}”. Try a different search.
                                    </template>
                                    <template v-else>
                                        Add your first item name to get started.
                                    </template>
                                </p>
                                <button
                                    v-if="!search"
                                    type="button"
                                    class="mt-4 inline-flex items-center gap-2 rounded-lg border border-input px-3 py-1.5 text-sm font-medium hover:bg-muted"
                                    @click="openAdd"
                                >
                                    <Plus class="size-4" />
                                    Add item name
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <nav
                v-if="itemNames.last_page > 1"
                class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4 text-sm"
                aria-label="Pagination"
            >
                <p class="text-muted-foreground">
                    Showing {{ itemNames.from }}–{{ itemNames.to }} of {{ itemNames.total }}
                </p>
                <div class="flex flex-wrap gap-1">
                    <template v-for="link in itemNames.links" :key="link.label">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            class="rounded-md border px-3 py-1.5 transition"
                            :class="
                                link.active
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-input hover:bg-muted'
                            "
                        >
                            {{ cleanLabel(link.label) }}
                        </Link>
                        <span
                            v-else
                            class="rounded-md border border-border px-3 py-1.5 text-muted-foreground/50"
                        >
                            {{ cleanLabel(link.label) }}
                        </span>
                    </template>
                </div>
            </nav>
        </div>
    </div>

    <!-- Add / Edit modal -->
    <div
        v-if="showModal"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
        @click.self="closeModal"
    >
        <div
            class="w-full max-w-md rounded-xl border border-border bg-background p-6 shadow-xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-title"
        >
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="modal-title" class="text-lg font-semibold">
                        {{ editing ? 'Edit item name' : 'Add item name' }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            editing
                                ? 'Changes apply to every item that uses this name.'
                                : 'This name will be available when adding items.'
                        }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                    aria-label="Close"
                    @click="closeModal"
                >
                    <X class="size-4" />
                </button>
            </div>

            <form class="mt-5" @submit.prevent="submit">
                <label for="name" class="block text-sm font-medium">Name</label>
                <input
                    id="name"
                    ref="nameInput"
                    v-model="form.name"
                    type="text"
                    maxlength="255"
                    class="mt-1.5 w-full rounded-lg border bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="form.errors.name ? 'border-destructive' : 'border-input'"
                    :aria-invalid="!!form.errors.name"
                />
                <p v-if="form.errors.name" class="mt-1.5 text-sm text-destructive">
                    {{ form.errors.name }}
                </p>

                <div class="mt-6 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted"
                        @click="closeModal"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                        :disabled="form.processing"
                    >
                        {{ editing ? 'Save changes' : 'Add item name' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete confirmation -->
    <div
        v-if="deleting"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
        @click.self="deleting = null"
    >
        <div
            class="w-full max-w-sm rounded-xl border border-border bg-background p-6 shadow-xl"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="delete-title"
        >
            <div class="flex size-10 items-center justify-center rounded-full bg-destructive/10 text-destructive">
                <Trash2 class="size-5" />
            </div>
            <h2 id="delete-title" class="mt-4 text-lg font-semibold">
                Delete “{{ deleting.name }}”?
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">This can’t be undone.</p>
            <div class="mt-6 flex justify-end gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted"
                    @click="deleting = null"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-destructive px-4 py-2 text-sm font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                    :disabled="deletingBusy"
                    @click="destroy"
                >
                    Delete
                </button>
            </div>
        </div>
    </div>
</template>