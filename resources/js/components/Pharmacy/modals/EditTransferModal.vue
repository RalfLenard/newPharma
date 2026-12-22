<script setup>
import { ref, watch, computed, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import { X, AlertCircle } from '@lucide/vue'

const props = defineProps({
    show: { type: Boolean, default: false },
    transfer: { type: Object, default: null },
    items: { type: Array, default: () => [] },
})

const emit = defineEmits(['update:show', 'updated'])

const REMARK_OPTIONS = ['MHO', 'Dental', 'RHU II', 'RHU III', 'RHU IV', 'RHU V', 'Others']

const form = ref({
    id: null,
    item_id: '',
    qty: 1,
    destination: '',
    remarks: '',
    date: '',
})
const customRemarks = ref('')
const submitting = ref(false)
const errors = ref({})

// Fill the form whenever a transfer is passed in
watch(
    () => props.transfer,
    (t) => {
        if (!t) return

        form.value.id = t.id
        form.value.item_id = t.item_id ?? t.item?.id ?? ''
        form.value.qty = Number(t.qty ?? 1)
        form.value.destination = t.destination ?? ''
        form.value.date = normalizeDate(t.date ?? t.created_at ?? '')

        // A saved remark that isn't in the list is an "Others" value
        const stored = t.remarks ?? ''
        if (stored && !REMARK_OPTIONS.includes(stored)) {
            form.value.remarks = 'Others'
            customRemarks.value = stored
        } else {
            form.value.remarks = stored
            customRemarks.value = ''
        }

        errors.value = {}
    },
    { immediate: true },
)

// Read YYYY-MM-DD directly so the date never shifts by a day
function normalizeDate(value) {
    if (!value) return ''
    const match = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/)
    if (match) return `${match[1]}-${match[2]}-${match[3]}`
    const d = new Date(value)
    if (isNaN(d.getTime())) return ''
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const selectedItem = computed(() =>
    props.items.find((i) => Number(i.id) === Number(form.value.item_id)),
)

// Stock you can use for this edit: current stock, plus this transfer's own qty
// if it's the same item (that qty goes back into stock when the edit saves).
const availableStock = computed(() => {
    if (!selectedItem.value || selectedItem.value.current_stock == null) return null
    let stock = Number(selectedItem.value.current_stock)
    if (props.transfer && Number(props.transfer.item_id) === Number(form.value.item_id)) {
        stock += Number(props.transfer.qty ?? 0)
    }
    return stock
})

// Earliest allowed transfer date: the day the selected batch was received
const minDate = computed(() => normalizeDate(selectedItem.value?.received_date || ''))

const dateTooEarly = computed(() => !!form.value.date && !!minDate.value && form.value.date < minDate.value)

function formatShort(value) {
    if (!value) return ''
    const [y, m, d] = value.split('-').map(Number)
    return new Date(y, m - 1, d).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' })
}

const overStock = computed(
    () => availableStock.value !== null && Number(form.value.qty) > availableStock.value,
)

const resolvedRemarks = computed(() =>
    form.value.remarks === 'Others'
        ? customRemarks.value.trim()
        : (form.value.remarks ?? '').trim(),
)

const canSubmit = computed(() => {
    if (submitting.value) return false
    if (!form.value.item_id) return false
    if (!form.value.qty || form.value.qty < 1 || overStock.value) return false
    if (!form.value.destination?.trim()) return false
    if (!form.value.date || dateTooEarly.value) return false
    if (!resolvedRemarks.value) return false
    return true
})

function close() {
    if (submitting.value) return
    errors.value = {}
    emit('update:show', false)
}

async function submit() {
    if (!form.value.id || !canSubmit.value) return
    submitting.value = true
    errors.value = {}

    const payload = {
        item_id: form.value.item_id,
        qty: form.value.qty,
        destination: form.value.destination.trim(),
        remarks: resolvedRemarks.value,
        date: form.value.date,
    }

    try {
        const { data } = await axios.put(`/transfers/${form.value.id}`, payload)

        emit('updated', {
            ...props.transfer,
            ...(data?.transfer || {}),
            ...payload,
            id: form.value.id,
        })
        emit('update:show', false)
    } catch (err) {
        if (err.response?.status === 422) {
            errors.value = err.response.data.errors || {}
        } else {
            errors.value = {
                general: [err.response?.data?.message || 'Something went wrong. Please try again.'],
            }
        }
    } finally {
        submitting.value = false
    }
}

function firstError(field) {
    return errors.value[field]?.[0] || null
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
    <teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
            @click.self="close"
        >
            <div
                class="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-xl border border-border bg-background p-6 text-foreground shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="edit-transfer-title"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="edit-transfer-title" class="text-lg font-semibold">Edit transfer</h2>
                        <p class="mt-1 text-sm text-muted-foreground">Fields marked * are required.</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        aria-label="Close"
                        :disabled="submitting"
                        @click="close"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <div
                    v-if="firstError('general')"
                    class="mt-4 flex items-center gap-2 rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    role="alert"
                >
                    <AlertCircle class="size-4 shrink-0" />
                    {{ firstError('general') }}
                </div>

                <form class="mt-5 grid gap-4" @submit.prevent="submit">
                    <div>
                        <label for="edit_item_id" class="mb-1.5 block text-sm font-medium">Item *</label>
                        <select
                            id="edit_item_id"
                            v-model="form.item_id"
                            :class="[inputClass, firstError('item_id') ? 'border-destructive' : 'border-input']"
                        >
                            <option value="" disabled>Select item</option>
                            <option v-for="i in items" :key="i.id" :value="i.id">{{ i.name }}</option>
                        </select>
                        <p v-if="firstError('item_id')" class="mt-1.5 text-sm text-destructive">{{ firstError('item_id') }}</p>
                        <p v-else-if="availableStock !== null" class="mt-1.5 text-xs text-muted-foreground">
                            Available for this transfer:
                            <span class="font-medium tabular-nums text-foreground">{{ availableStock }}</span>
                            {{ selectedItem?.unit || 'pcs' }}
                        </p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="edit_qty" class="mb-1.5 block text-sm font-medium">
                                Quantity *
                                <span v-if="selectedItem" class="font-normal text-muted-foreground">({{ selectedItem.unit || 'pcs' }})</span>
                            </label>
                            <input
                                id="edit_qty"
                                v-model.number="form.qty"
                                type="number"
                                min="1"
                                :max="availableStock ?? undefined"
                                step="1"
                                :class="[inputClass, firstError('qty') || overStock ? 'border-destructive' : 'border-input']"
                            />
                            <p v-if="firstError('qty')" class="mt-1.5 text-sm text-destructive">{{ firstError('qty') }}</p>
                            <p v-else-if="overStock" class="mt-1.5 text-sm text-destructive">Only {{ availableStock }} available.</p>
                        </div>

                        <div>
                            <label for="edit_date" class="mb-1.5 block text-sm font-medium">Date *</label>
                            <input
                                id="edit_date"
                                v-model="form.date"
                                type="date"
                                :min="minDate || undefined"
                                :class="[inputClass, firstError('date') || dateTooEarly ? 'border-destructive' : 'border-input']"
                            />
                            <p v-if="firstError('date')" class="mt-1.5 text-sm text-destructive">{{ firstError('date') }}</p>
                            <p v-else-if="dateTooEarly" class="mt-1.5 text-sm text-destructive">
                                Can't be before it was received ({{ formatShort(minDate) }}).
                            </p>
                            <p v-else-if="minDate" class="mt-1.5 text-xs text-muted-foreground">
                                Received {{ formatShort(minDate) }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <label for="edit_destination" class="mb-1.5 block text-sm font-medium">Destination *</label>
                        <input
                            id="edit_destination"
                            v-model="form.destination"
                            type="text"
                            maxlength="255"
                            placeholder="Enter destination…"
                            :class="[inputClass, firstError('destination') ? 'border-destructive' : 'border-input']"
                        />
                        <p v-if="firstError('destination')" class="mt-1.5 text-sm text-destructive">{{ firstError('destination') }}</p>
                    </div>

                    <div>
                        <label for="edit_remarks" class="mb-1.5 block text-sm font-medium">Remarks / Destination *</label>
                        <select
                            id="edit_remarks"
                            v-model="form.remarks"
                            :class="[inputClass, firstError('remarks') ? 'border-destructive' : 'border-input']"
                        >
                            <option value="" disabled>Select destination…</option>
                            <option v-for="option in REMARK_OPTIONS" :key="option" :value="option">{{ option }}</option>
                        </select>
                        <input
                            v-if="form.remarks === 'Others'"
                            v-model="customRemarks"
                            type="text"
                            maxlength="255"
                            placeholder="Please specify…"
                            aria-label="Other remarks"
                            :class="[inputClass, 'mt-2', firstError('remarks') ? 'border-destructive' : 'border-input']"
                        />
                        <p v-if="firstError('remarks')" class="mt-1.5 text-sm text-destructive">{{ firstError('remarks') }}</p>
                    </div>

                    <div class="mt-2 flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50"
                            :disabled="submitting"
                            @click="close"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                            :disabled="!canSubmit"
                        >
                            {{ submitting ? 'Saving…' : 'Save changes' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </teleport>
</template>