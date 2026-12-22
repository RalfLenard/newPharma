<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import { X, Search, AlertCircle, AlertTriangle } from '@lucide/vue'

const props = defineProps({
    show: Boolean,
    items: { type: Array, default: () => [] },
    dispense: { type: Object, default: null }, // pass a record to edit it
})

const emit = defineEmits(['update:show'])

const page = usePage()

// Plain URLs, so this modal doesn't depend on Ziggy or Wayfinder
const BASE_URL = '/dispenses'

/* "Dispensed by" is the logged-in user (the server sets it on save).
   When editing, the original dispenser is kept. */
const currentUser = computed(() => page.props.auth?.user ?? {})
const dispenserName = computed(() =>
    props.dispense?.dispense_by || currentUser.value.name || '',
)
const dispenserPosition = computed(() =>
    props.dispense
        ? (props.dispense.dispense_by_position || '')
        : (currentUser.value.position || ''),
)

/* FEFO: set to true to block picking a lot when an earlier-expiring lot still has stock */
const STRICT_FEFO = false

/* Use the items prop if given, otherwise fall back to the Inertia page props */
const inventory = computed(() => (props.items?.length ? props.items : (page.props.items || [])))

const isEdit = computed(() => !!props.dispense)
const nameInput = ref(null)
const search = ref('')
const open = ref(false)
const clientError = ref('')
const fefoNotice = ref('')

const form = useForm({
    // Patient details
    full_name: '',
    brgy: '',
    date_of_birth: '',
    sex: '',
    has_philhealth: false,
    philhealth_number: '',
    philhealth_facility: '',
    // Items (dispense_items rows)
    items: [],
    // Dispensing details
    received_by: '',
    receiver_relationship: '',
})

/* ---------- Stock per item: uses current_stock sent by the controller ---------- */
const stockMap = computed(() => {
    const m = new Map()
    inventory.value.forEach((i) => m.set(Number(i.id), Number(i.current_stock) || 0))
    return m
})

function isExpired(item) {
    return !!item.exp && new Date(item.exp) < new Date()
}

/* Expiration date, e.g. "Mar 05, 2027" */
function formatExp(exp) {
    if (!exp) return ''
    const [y, m, d] = String(exp).slice(0, 10).split('-').map(Number)
    if (!y || !m || !d) return ''
    return new Date(y, m - 1, d).toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' })
}

/* ---------- FEFO helpers ---------- */
const itemKey = (i) => String(i.name || '').trim().toLowerCase().replace(/\s+/g, ' ')
const expTime = (i) => (i.exp ? new Date(i.exp).getTime() : Infinity)

/* Earliest-expiring usable lot per product (not expired, has stock, not already picked) */
const fefoFirst = computed(() => {
    const picked = new Set(form.items.map((l) => l.item_id))
    const best = new Map()
    inventory.value.forEach((i) => {
        if (i.archived || picked.has(i.id) || isExpired(i)) return
        if ((stockMap.value.get(Number(i.id)) ?? 0) <= 0) return
        const key = itemKey(i)
        const cur = best.get(key)
        if (!cur || expTime(i) < expTime(cur)) best.set(key, i)
    })
    return best
})

/* ---------- Searchable item list (FEFO within the same product) ---------- */
const options = computed(() => {
    const s = search.value.trim().toLowerCase()
    const picked = new Set(form.items.map((l) => l.item_id))
    const rows = inventory.value
        .filter((i) => !i.archived && !picked.has(i.id))
        .filter((i) => !s
            || (i.name || '').toLowerCase().includes(s)
            || (i.brand || '').toLowerCase().includes(s)
            || (i.lot || '').toLowerCase().includes(s)
            || (i.vol || '').toLowerCase().includes(s)
            || (i.sec || '').toLowerCase().includes(s))
        .map((i) => {
            const stock = stockMap.value.get(Number(i.id)) ?? 0
            const expired = isExpired(i)
            const first = fefoFirst.value.get(itemKey(i))
            const isFirst = !!first && first.id === i.id && !expired && stock > 0
            const earlier = first && first.id !== i.id && expTime(first) < expTime(i) ? first : null
            return {
                item: i, stock, expired, isFirst, earlier,
                disabled: expired || stock <= 0 || (STRICT_FEFO && !!earlier),
            }
        })

    /* One row per product: keep only the first-out lot (earliest usable expiry).
       Once it is added or runs out, the next lot takes its place. */
    const byProduct = new Map()
    rows.forEach((o) => {
        const key = itemKey(o.item)
        const cur = byProduct.get(key)
        const usable = !o.expired && o.stock > 0
        const curUsable = !!cur && !cur.expired && cur.stock > 0
        if (!cur
            || (usable && !curUsable)
            || (usable === curUsable && expTime(o.item) < expTime(cur.item))) {
            byProduct.set(key, o)
        }
    })

    return [...byProduct.values()]
        .sort((a, b) =>
            Number(a.disabled) - Number(b.disabled)
            || (a.item.name || '').localeCompare(b.item.name || '')
            || expTime(a.item) - expTime(b.item))
        .slice(0, 50)
})

function addItem(o) {
    if (o.disabled) return
    form.items.push({
        item_id: o.item.id,
        name: o.item.name,
        brand: o.item.brand || '',
        vol: o.item.vol || '',
        lot: o.item.lot || '',
        exp: o.item.exp || '',
        unit: o.item.unit || 'pcs',
        stock: o.stock,
        qty: 1,
    })
    fefoNotice.value = o.earlier
        ? `"${o.item.name}" Lot ${o.earlier.lot || '—'} expires earlier (${formatExp(o.earlier.exp)}). Consider dispensing it first.`
        : ''
    search.value = ''
    clientError.value = ''
}

function addFirst() {
    const first = options.value.find((o) => !o.disabled)
    if (first) addItem(first)
}

function removeLine(idx) {
    form.items.splice(idx, 1)
    fefoNotice.value = ''
}

const totalQty = computed(() => form.items.reduce((s, l) => s + (Number(l.qty) || 0), 0))

/* ---------- Load an existing record into the form (edit mode) ---------- */
function fillFromRecord(d) {
    form.full_name = d.full_name || ''
    form.brgy = d.brgy || ''
    form.date_of_birth = d.date_of_birth ? String(d.date_of_birth).slice(0, 10) : ''
    form.sex = d.sex || ''
    form.has_philhealth = !!d.has_philhealth
    form.philhealth_number = d.philhealth_number || ''
    form.philhealth_facility = d.philhealth_facility || ''
    form.received_by = d.received_by || ''
    form.receiver_relationship = d.receiver_relationship || ''

    form.items = (d.dispense_items || []).map((l) => {
        const inv = inventory.value.find((i) => Number(i.id) === Number(l.item_id)) || l.item || {}
        return {
            item_id: l.item_id,
            name: inv.name || 'Unknown item',
            brand: inv.brand || '',
            vol: inv.vol || '',
            lot: inv.lot || '',
            exp: inv.exp || '',
            unit: inv.unit || 'pcs',
            // stock already had this record's qty deducted, so add it back for editing
            stock: (stockMap.value.get(Number(l.item_id)) ?? 0) + Number(l.qty),
            qty: Number(l.qty),
        }
    })
}

/* ---------- Lifecycle ---------- */
watch(() => props.show, async (v) => {
    if (!v) return
    form.reset()
    form.clearErrors()
    search.value = ''
    open.value = false
    clientError.value = ''
    fefoNotice.value = ''
    if (props.dispense) fillFromRecord(props.dispense)
    await nextTick()
    nameInput.value?.focus()
})

function close() {
    if (form.processing) return
    emit('update:show', false)
}

function onKeydown(e) {
    if (e.key !== 'Escape' || !props.show) return
    if (open.value) {
        open.value = false
        return
    }
    close()
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => window.removeEventListener('keydown', onKeydown))

/* PhilHealth ID mask: 00-000000000-0 (12 digits) */
function onPhilhealthInput(e) {
    const d = e.target.value.replace(/\D/g, '').slice(0, 12)
    let out = d
    if (d.length > 2) out = d.slice(0, 2) + '-' + d.slice(2)
    if (d.length > 11) out = out.slice(0, 12) + '-' + d.slice(11)
    form.philhealth_number = out
    e.target.value = out
}

function submit() {
    clientError.value = ''
    if (!form.items.length) {
        clientError.value = 'Add at least one item to dispense.'
        return
    }
    const bad = form.items.find((l) => !(Number(l.qty) >= 1) || Number(l.qty) > l.stock)
    if (bad) {
        clientError.value = `Invalid quantity for "${bad.name}" (available: ${bad.stock}).`
        return
    }

    if (!form.has_philhealth) {
        form.philhealth_number = ''
        form.philhealth_facility = ''
    }

    const opts = { preserveScroll: true, onSuccess: () => emit('update:show', false) }
    const f = form.transform((d) => ({
        ...d,
        items: d.items.map((l) => ({ item_id: l.item_id, qty: Number(l.qty) })),
    }))

    if (isEdit.value) f.put(`${BASE_URL}/${props.dispense.id}`, opts)
    else f.post(BASE_URL, opts)
}

const inputClass =
    'w-full rounded-lg border bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
const sectionClass =
    'flex items-center gap-2 border-b border-border pb-2 text-xs font-semibold uppercase tracking-wide text-primary sm:col-span-2'
const numClass =
    'inline-flex size-5 items-center justify-center rounded-full bg-primary text-[10px] text-primary-foreground'
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
            @click.self="close"
        >
            <div
                class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-xl border border-border bg-background p-6 text-foreground shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="dispense-modal-title"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="dispense-modal-title" class="text-lg font-semibold">
                            {{ isEdit ? 'Edit dispense record' : 'New dispense record' }}
                        </h2>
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

                <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <!-- 1. Patient details -->
                    <div :class="sectionClass"><span :class="numClass">1</span> Patient details</div>

                    <div class="sm:col-span-2">
                        <label for="d_full_name" class="mb-1.5 block text-sm font-medium">Full name *</label>
                        <input
                            id="d_full_name"
                            ref="nameInput"
                            v-model="form.full_name"
                            type="text"
                            maxlength="255"
                            required
                            :class="[inputClass, form.errors.full_name ? 'border-destructive' : 'border-input']"
                        />
                        <p v-if="form.errors.full_name" class="mt-1.5 text-sm text-destructive">{{ form.errors.full_name }}</p>
                    </div>

                    <div>
                        <label for="d_brgy" class="mb-1.5 block text-sm font-medium">Barangay</label>
                        <input id="d_brgy" v-model="form.brgy" type="text" maxlength="255" :class="[inputClass, form.errors.brgy ? 'border-destructive' : 'border-input']" />
                        <p v-if="form.errors.brgy" class="mt-1.5 text-sm text-destructive">{{ form.errors.brgy }}</p>
                    </div>

                    <div>
                        <label for="d_dob" class="mb-1.5 block text-sm font-medium">Date of birth</label>
                        <input id="d_dob" v-model="form.date_of_birth" type="date" :class="[inputClass, form.errors.date_of_birth ? 'border-destructive' : 'border-input']" />
                        <p v-if="form.errors.date_of_birth" class="mt-1.5 text-sm text-destructive">{{ form.errors.date_of_birth }}</p>
                    </div>

                    <div>
                        <label for="d_sex" class="mb-1.5 block text-sm font-medium">Sex</label>
                        <select id="d_sex" v-model="form.sex" :class="[inputClass, form.errors.sex ? 'border-destructive' : 'border-input']">
                            <option value="">—</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                    </div>

                    <div class="flex items-end">
                        <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-input px-3 py-2 text-sm">
                            <input v-model="form.has_philhealth" type="checkbox" class="size-4 accent-primary" />
                            Has PhilHealth
                        </label>
                    </div>

                    <template v-if="form.has_philhealth">
                        <div>
                            <label for="d_ph_no" class="mb-1.5 block text-sm font-medium">PhilHealth number</label>
                            <input
                                id="d_ph_no"
                                :value="form.philhealth_number"
                                type="text"
                                inputmode="numeric"
                                maxlength="14"
                                placeholder="00-000000000-0"
                                :class="[inputClass, 'font-mono', form.errors.philhealth_number ? 'border-destructive' : 'border-input']"
                                @input="onPhilhealthInput"
                            />
                            <p v-if="form.errors.philhealth_number" class="mt-1.5 text-sm text-destructive">{{ form.errors.philhealth_number }}</p>
                        </div>
                        <div>
                            <label for="d_ph_fac" class="mb-1.5 block text-sm font-medium">PhilHealth facility</label>
                            <input id="d_ph_fac" v-model="form.philhealth_facility" type="text" maxlength="255" :class="[inputClass, form.errors.philhealth_facility ? 'border-destructive' : 'border-input']" />
                            <p v-if="form.errors.philhealth_facility" class="mt-1.5 text-sm text-destructive">{{ form.errors.philhealth_facility }}</p>
                        </div>
                    </template>

                    <!-- 2. Items -->
                    <div :class="[sectionClass, 'mt-2']"><span :class="numClass">2</span> Items to dispense</div>

                    <div class="relative sm:col-span-2">
                        <label for="d_item_search" class="sr-only">Search items</label>
                        <Search class="pointer-events-none absolute left-3 top-2.5 size-4 text-muted-foreground" />
                        <input
                            id="d_item_search"
                            v-model="search"
                            type="text"
                            placeholder="Search item, brand, or lot number…"
                            autocomplete="off"
                            :class="[inputClass, 'border-input pl-9']"
                            @focus="open = true"
                            @blur="open = false"
                            @keydown.enter.prevent="addFirst"
                        />

                        <div
                            v-if="open"
                            class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-border bg-popover text-popover-foreground shadow-lg"
                        >
                            <p v-if="!options.length" class="px-3 py-4 text-center text-sm text-muted-foreground">No matching items.</p>
                            <button
                                v-for="o in options"
                                :key="o.item.id"
                                type="button"
                                class="flex w-full items-center justify-between gap-3 border-b border-border px-3 py-2 text-left last:border-b-0"
                                :class="o.disabled ? 'cursor-not-allowed opacity-50' : 'hover:bg-muted'"
                                @mousedown.prevent="addItem(o)"
                            >
                                <span class="flex min-w-0 flex-col">
                                    <span class="truncate text-sm font-medium">{{ o.item.name }}</span>
                                    <span class="truncate text-xs text-muted-foreground">
                                        {{ [o.item.brand, o.item.vol, o.item.lot ? 'Lot ' + o.item.lot : ''].filter(Boolean).join(' · ') || '—' }}
                                    </span>
                                    <span
                                        v-if="o.item.exp"
                                        class="text-xs font-medium"
                                        :class="o.expired ? 'text-destructive' : 'text-amber-600 dark:text-amber-400'"
                                    >
                                        Exp: {{ formatExp(o.item.exp) }}
                                    </span>
                                </span>
                                <span class="flex shrink-0 gap-1">
                                    <span v-if="o.expired" class="rounded-full bg-destructive/10 px-2 py-0.5 text-xs font-medium text-destructive">Expired</span>
                                    <span v-else-if="o.stock <= 0" class="rounded-full bg-destructive/10 px-2 py-0.5 text-xs font-medium text-destructive">Out of stock</span>
                                    <span v-else-if="STRICT_FEFO && o.earlier" class="rounded-full bg-amber-500/10 px-2 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-400">Use earlier lot</span>
                                    <template v-else>
                                        <span v-if="o.isFirst" class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">First out</span>
                                        <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-xs font-medium tabular-nums text-emerald-700 dark:text-emerald-400">
                                            {{ o.stock }} {{ o.item.unit || 'pcs' }}
                                        </span>
                                    </template>
                                </span>
                            </button>
                        </div>
                    </div>

                    <p v-if="!inventory.length" class="text-sm text-destructive sm:col-span-2">
                        No inventory items were received. Make sure the page passes <code>items</code> to this modal.
                    </p>

                    <div
                        v-if="!form.items.length"
                        class="rounded-lg border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground sm:col-span-2"
                    >
                        No items added yet. Search above and click an item.
                    </div>

                    <div v-else class="divide-y divide-border rounded-lg border border-border sm:col-span-2">
                        <div v-for="(l, idx) in form.items" :key="l.item_id" class="flex items-center gap-3 px-3 py-2">
                            <div class="flex min-w-0 flex-1 flex-col">
                                <span class="truncate text-sm font-medium">{{ l.name }}</span>
                                <span class="truncate text-xs text-muted-foreground">
                                    {{ [l.brand, l.vol, l.lot ? 'Lot ' + l.lot : ''].filter(Boolean).join(' · ') }}
                                    <template v-if="[l.brand, l.vol, l.lot].some(Boolean)"> · </template>Available: {{ l.stock }} {{ l.unit }}
                                </span>
                                <span
                                    v-if="l.exp"
                                    class="text-xs font-medium"
                                    :class="isExpired(l) ? 'text-destructive' : 'text-amber-600 dark:text-amber-400'"
                                >
                                    Exp: {{ formatExp(l.exp) }}
                                </span>
                                <span v-if="form.errors['items.' + idx + '.qty']" class="text-xs text-destructive">
                                    {{ form.errors['items.' + idx + '.qty'] }}
                                </span>
                            </div>
                            <input
                                v-model.number="l.qty"
                                type="number"
                                min="1"
                                :max="l.stock"
                                aria-label="Quantity"
                                class="w-20 rounded-lg border bg-background px-2 py-1.5 text-right text-sm tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                :class="Number(l.qty) > l.stock || Number(l.qty) < 1 ? 'border-destructive' : 'border-input'"
                            />
                            <button
                                type="button"
                                class="rounded-md p-1.5 text-muted-foreground transition hover:bg-destructive/10 hover:text-destructive"
                                aria-label="Remove item"
                                title="Remove"
                                @click="removeLine(idx)"
                            >
                                <X class="size-4" />
                            </button>
                        </div>
                    </div>

                    <div v-if="form.errors.items || clientError" class="flex items-center gap-2 text-sm text-destructive sm:col-span-2">
                        <AlertCircle class="size-4 shrink-0" />
                        {{ form.errors.items || clientError }}
                    </div>
                    <div
                        v-if="fefoNotice"
                        class="flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-300 sm:col-span-2"
                    >
                        <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                        {{ fefoNotice }}
                    </div>

                    <!-- 3. Dispensing details -->
                    <div :class="[sectionClass, 'mt-2']"><span :class="numClass">3</span> Dispensing details</div>

                    <div>
                        <label for="d_dispense_by" class="mb-1.5 block text-sm font-medium">Dispensed by</label>
                        <input
                            id="d_dispense_by"
                            :value="dispenserName"
                            type="text"
                            readonly
                            :class="[inputClass, 'cursor-not-allowed border-input bg-muted/50 text-muted-foreground']"
                        />
                        <p class="mt-1.5 text-xs text-muted-foreground">
                            <template v-if="dispenserPosition">{{ dispenserPosition }} · </template>
                            {{ isEdit ? 'Original dispenser is kept.' : 'Filled in from your account.' }}
                        </p>
                    </div>

                    <div>
                        <label for="d_received_by" class="mb-1.5 block text-sm font-medium">Received by *</label>
                        <input
                            id="d_received_by"
                            v-model="form.received_by"
                            type="text"
                            maxlength="255"
                            required
                            :class="[inputClass, form.errors.received_by ? 'border-destructive' : 'border-input']"
                        />
                        <p v-if="form.errors.received_by" class="mt-1.5 text-sm text-destructive">{{ form.errors.received_by }}</p>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="d_relationship" class="mb-1.5 block text-sm font-medium">Receiver relationship</label>
                        <input
                            id="d_relationship"
                            v-model="form.receiver_relationship"
                            type="text"
                            maxlength="255"
                            placeholder="e.g. Self, Mother, Spouse"
                            :class="[inputClass, form.errors.receiver_relationship ? 'border-destructive' : 'border-input']"
                        />
                    </div>

                    <div class="mt-2 flex flex-wrap items-center gap-2 border-t border-border pt-4 sm:col-span-2">
                        <span class="text-sm text-muted-foreground">
                            Total qty: <span class="text-base font-semibold tabular-nums text-foreground">{{ totalQty }}</span>
                        </span>
                        <span class="flex-1"></span>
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
                            :disabled="form.processing"
                        >
                            {{ form.processing ? 'Saving…' : (isEdit ? 'Save changes' : 'Save') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>