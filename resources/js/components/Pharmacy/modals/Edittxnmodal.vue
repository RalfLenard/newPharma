<script setup>
import { watch, onMounted, onUnmounted } from 'vue'
import { useForm } from '@inertiajs/vue3'
import { X } from '@lucide/vue'

const props = defineProps({
    show: { type: Boolean, required: true },
    txn: { type: Object, default: null },
    itemName: { type: String, default: '' },
})

const emit = defineEmits(['update:show'])

const BASE_URL = '/transactions'

const TYPE_LABEL = { in: 'Stock in', out: 'Stock out', adj: 'Adjustment' }
const TYPE_CLASS = {
    in: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    out: 'bg-destructive/10 text-destructive',
    adj: 'bg-purple-500/10 text-purple-700 dark:text-purple-400',
}

const form = useForm({
    item_id: null,
    qty: 1,
    date: '',
    type: 'in',
    note: '',
})

watch(
    () => props.show,
    (visible) => {
        if (!visible || !props.txn) return
        form.clearErrors()
        form.item_id = props.txn.item_id
        form.qty = Number(props.txn.qty)
        form.date = String(props.txn.date ?? '').slice(0, 10)
        form.type = props.txn.type
        form.note = props.txn.note || ''
    },
    { immediate: true },
)

function close() {
    if (form.processing) return
    form.clearErrors()
    emit('update:show', false)
}

function submit() {
    if (!props.txn) return

    form
        .transform((data) => ({
            item_id: data.item_id,
            qty: Number(data.qty),
            date: data.date,
            type: data.type,
            note: data.note?.trim() || null,
        }))
        .put(`${BASE_URL}/${props.txn.id}`, {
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
                class="w-full max-w-md rounded-xl border border-border bg-background p-6 text-foreground shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="edit-txn-title"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="edit-txn-title" class="text-lg font-semibold">Edit transaction</h2>
                        <p class="mt-1 text-sm text-muted-foreground">The item's stock is recalculated when you save.</p>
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

                <div class="mt-4 flex flex-wrap items-center gap-2 rounded-lg bg-muted/50 px-3 py-2 text-sm">
                    <span class="font-medium">{{ itemName || '(unknown item)' }}</span>
                    <span v-if="txn" class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium" :class="TYPE_CLASS[txn.type]">
                        {{ TYPE_LABEL[txn.type] }}
                    </span>
                    <span v-if="txn?.item?.lot" class="font-mono text-xs text-muted-foreground">Lot {{ txn.item.lot }}</span>
                </div>

                <form class="mt-4 grid gap-4" @submit.prevent="submit">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="edit_txn_qty" class="mb-1.5 block text-sm font-medium">Quantity *</label>
                            <input
                                id="edit_txn_qty"
                                v-model.number="form.qty"
                                type="number"
                                min="1"
                                step="1"
                                :class="[inputClass, form.errors.qty ? 'border-destructive' : 'border-input']"
                            />
                            <p v-if="form.errors.qty" class="mt-1.5 text-sm text-destructive">{{ form.errors.qty }}</p>
                        </div>

                        <div>
                            <label for="edit_txn_date" class="mb-1.5 block text-sm font-medium">Date *</label>
                            <input
                                id="edit_txn_date"
                                v-model="form.date"
                                type="date"
                                :class="[inputClass, form.errors.date ? 'border-destructive' : 'border-input']"
                            />
                            <p v-if="form.errors.date" class="mt-1.5 text-sm text-destructive">{{ form.errors.date }}</p>
                        </div>
                    </div>

                    <div>
                        <label for="edit_txn_type" class="mb-1.5 block text-sm font-medium">Type *</label>
                        <select
                            id="edit_txn_type"
                            v-model="form.type"
                            :class="[inputClass, form.errors.type ? 'border-destructive' : 'border-input']"
                        >
                            <option value="in">Stock in</option>
                            <option value="out">Stock out</option>
                            <option value="adj">Adjustment</option>
                        </select>
                        <p v-if="form.errors.type" class="mt-1.5 text-sm text-destructive">{{ form.errors.type }}</p>
                    </div>

                    <div>
                        <label for="edit_txn_note" class="mb-1.5 block text-sm font-medium">Note</label>
                        <input
                            id="edit_txn_note"
                            v-model="form.note"
                            type="text"
                            placeholder="Optional…"
                            :class="[inputClass, form.errors.note ? 'border-destructive' : 'border-input']"
                        />
                        <p v-if="form.errors.note" class="mt-1.5 text-sm text-destructive">{{ form.errors.note }}</p>
                    </div>

                    <p v-if="form.errors.item_id" class="text-sm text-destructive">{{ form.errors.item_id }}</p>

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
                            :disabled="form.processing || !form.qty || form.qty < 1 || !form.date"
                        >
                            {{ form.processing ? 'Saving…' : 'Save changes' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>