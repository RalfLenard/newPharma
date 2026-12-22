<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { X, Search, ArrowDownToLine, ArrowUpFromLine, SlidersHorizontal } from '@lucide/vue'

const props = defineProps({
    show: { type: Boolean, default: false },
    type: { type: String, default: 'in' }, // 'in' | 'out' | 'adj'
    items: { type: Array, default: () => [] }, // [{ id, name, brand, lot, unit, current_stock }]
})

const emit = defineEmits(['update:show'])

const BASE_URL = '/transactions'

const TYPES = [
    { value: 'in', label: 'Stock in', icon: ArrowDownToLine, active: 'border-emerald-500 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' },
    { value: 'out', label: 'Stock out', icon: ArrowUpFromLine, active: 'border-destructive bg-destructive/10 text-destructive' },
    { value: 'adj', label: 'Adjustment', icon: SlidersHorizontal, active: 'border-purple-500 bg-purple-500/10 text-purple-700 dark:text-purple-400' },
]

function todayLocal() {
    const d = new Date()
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const form = useForm({
    item_id: null,
    type: 'in',
    qty: 1,
    date: '',
    note: '',
})

const search = ref('')
const searchInput = ref(null)

watch(
    () => props.show,
    async (open) => {
        if (!open) return
        form.reset()
        form.clearErrors()
        form.type = props.type || 'in'
        form.date = todayLocal()
        search.value = ''
        await nextTick()
        searchInput.value?.focus()
    },
)

const filteredItems = computed(() => {
    const q = search.value.trim().toLowerCase()
    return props.items
        .filter((i) => !q
            || (i.name || '').toLowerCase().includes(q)
            || (i.brand || '').toLowerCase().includes(q)
            || (i.lot || '').toLowerCase().includes(q))
        .slice(0, 50)
})

const selectedItem = computed(() => props.items.find((i) => Number(i.id) === Number(form.item_id)) ?? null)

const overStock = computed(
    () => form.type === 'out' && !!selectedItem.value && Number(form.qty) > Number(selectedItem.value.current_stock),
)

const canSubmit = computed(() =>
    !form.processing && !!form.item_id && Number(form.qty) >= 1 && !!form.date && !overStock.value,
)

const title = computed(() => TYPES.find((t) => t.value === form.type)?.label ?? 'Transaction')

function pick(item) {
    form.item_id = item.id
    form.clearErrors('item_id')
}

function close() {
    if (form.processing) return
    emit('update:show', false)
}

function submit() {
    if (!canSubmit.value) return
    form
        .transform((data) => ({ ...data, qty: Number(data.qty), note: data.note?.trim() || null }))
        .post(BASE_URL, {
            preserveScroll: true,
            onSuccess: () => emit('update:show', false),
        })
}

function onKeydown(e) {
    if (e.key === 'Escape' && props.show) close()
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => window.removeEventListener('keydown', onKeydown))

const inputClass =
    'w-full rounded-lg border bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
            @click.self="close"
        >
            <div
                class="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-xl border border-border bg-background p-6 text-foreground shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="stock-modal-title"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="stock-modal-title" class="text-lg font-semibold">{{ title }}</h2>
                        <p class="mt-1 text-sm text-muted-foreground">Fields marked * are required.</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        aria-label="Close"
                        :disabled="form.processing"
                        @click="close"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <form class="mt-5 grid gap-4" @submit.prevent="submit">
                    <!-- Type -->
                    <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Transaction type">
                        <button
                            v-for="t in TYPES"
                            :key="t.value"
                            type="button"
                            role="radio"
                            :aria-checked="form.type === t.value"
                            class="inline-flex items-center justify-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition"
                            :class="form.type === t.value ? t.active : 'border-input text-muted-foreground hover:bg-muted'"
                            @click="form.type = t.value"
                        >
                            <component :is="t.icon" class="size-4" />
                            {{ t.label }}
                        </button>
                    </div>

                    <!-- Item picker -->
                    <div>
                        <label for="stock_search" class="mb-1.5 block text-sm font-medium">Item *</label>
                        <div class="relative">
                            <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                            <input
                                id="stock_search"
                                ref="searchInput"
                                v-model="search"
                                type="search"
                                placeholder="Search name, brand or lot"
                                autocomplete="off"
                                :class="[inputClass, 'border-input pl-9']"
                            />
                        </div>
                        <div
                            class="mt-2 max-h-52 overflow-y-auto rounded-lg border"
                            :class="form.errors.item_id ? 'border-destructive' : 'border-border'"
                        >
                            <p v-if="!filteredItems.length" class="px-3 py-4 text-center text-sm text-muted-foreground">No matching items.</p>
                            <button
                                v-for="i in filteredItems"
                                :key="i.id"
                                type="button"
                                class="flex w-full items-center justify-between gap-3 border-b border-border px-3 py-2 text-left last:border-b-0"
                                :class="Number(form.item_id) === Number(i.id) ? 'bg-primary/10' : 'hover:bg-muted'"
                                @click="pick(i)"
                            >
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium">{{ i.name }}</span>
                                    <span class="block truncate text-xs text-muted-foreground">
                                        {{ [i.brand, i.lot ? `Lot ${i.lot}` : ''].filter(Boolean).join(' · ') || '—' }}
                                    </span>
                                </span>
                                <span
                                    class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium tabular-nums"
                                    :class="i.current_stock > 0 ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400' : 'bg-destructive/10 text-destructive'"
                                >
                                    {{ i.current_stock }} {{ i.unit }}
                                </span>
                            </button>
                        </div>
                        <p v-if="form.errors.item_id" class="mt-1.5 text-sm text-destructive">{{ form.errors.item_id }}</p>
                    </div>

                    <div v-if="selectedItem" class="rounded-lg bg-muted/50 px-3 py-2 text-sm">
                        <span class="font-medium">{{ selectedItem.name }}</span>
                        · current stock
                        <span class="font-semibold tabular-nums">{{ selectedItem.current_stock }}</span>
                        <span class="text-muted-foreground"> {{ selectedItem.unit }}</span>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="stock_qty" class="mb-1.5 block text-sm font-medium">
                                Quantity *
                                <span v-if="selectedItem" class="font-normal text-muted-foreground">({{ selectedItem.unit }})</span>
                            </label>
                            <input
                                id="stock_qty"
                                v-model.number="form.qty"
                                type="number"
                                min="1"
                                step="1"
                                :max="form.type === 'out' && selectedItem ? selectedItem.current_stock : undefined"
                                :class="[inputClass, form.errors.qty || overStock ? 'border-destructive' : 'border-input']"
                            />
                            <p v-if="form.errors.qty" class="mt-1.5 text-sm text-destructive">{{ form.errors.qty }}</p>
                            <p v-else-if="overStock" class="mt-1.5 text-sm text-destructive">
                                Only {{ selectedItem.current_stock }} available.
                            </p>
                        </div>

                        <div>
                            <label for="stock_date" class="mb-1.5 block text-sm font-medium">Date *</label>
                            <input
                                id="stock_date"
                                v-model="form.date"
                                type="date"
                                :class="[inputClass, form.errors.date ? 'border-destructive' : 'border-input']"
                            />
                            <p v-if="form.errors.date" class="mt-1.5 text-sm text-destructive">{{ form.errors.date }}</p>
                        </div>
                    </div>

                    <div>
                        <label for="stock_note" class="mb-1.5 block text-sm font-medium">Note</label>
                        <input
                            id="stock_note"
                            v-model="form.note"
                            type="text"
                            placeholder="e.g. Delivery from DOH, PO #123"
                            :class="[inputClass, form.errors.note ? 'border-destructive' : 'border-input']"
                        />
                        <p v-if="form.errors.note" class="mt-1.5 text-sm text-destructive">{{ form.errors.note }}</p>
                    </div>

                    <div class="mt-2 flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50"
                            :disabled="form.processing"
                            @click="close"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                            :disabled="!canSubmit"
                        >
                            {{ form.processing ? 'Saving…' : `Save ${title.toLowerCase()}` }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>