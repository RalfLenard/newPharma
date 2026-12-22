<script setup>
import { ref, watch, computed, onMounted, onUnmounted } from 'vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import {
    Search, Plus, Pencil, Archive, ArchiveRestore, X, CheckCircle2, AlertCircle,
    History, ArrowRightLeft, ChevronLeft, ChevronRight,
    CalendarX, CalendarClock, TrendingDown, PackageX, ShoppingCart, Truck, PackageCheck,
    ChevronDown,
} from '@lucide/vue'
import ItemNameSelect from '@/components/ItemNameSelect.vue'

const props = defineProps({
    items: Object, // Laravel paginator: { data, links, total, from, to, last_page }
    itemNames: Array, // [{ id, name }]
    sections: { type: Array, default: null }, // distinct categories already saved
    filters: Object, // { search, section, status, alert, per_page }
    alerts: { type: Object, default: () => ({}) }, // counts per alert group
    alertSettings: { type: Object, default: () => ({ near_expiry_days: 90, low_stock_percent: 20 }) },
    coveredItemNames: { type: Array, default: () => [] }, // item_name_ids with a healthy or on-order batch
})

// Plain URLs, so this page doesn't depend on Ziggy or Wayfinder.
// Adjust these if your routes use a different prefix or method.
const BASE_URL = '/items'
const restoreUrl = (item) => `${BASE_URL}/${item.id}/restore` // PATCH

const FUNDS = [
    'General Fund (MOOE)', 'Trust Fund', 'DOH Subsidy',
    'Local Fund', 'Donation/Grant', 'Others',
]

const page = usePage()
const flash = computed(() => page.props.flash ?? {})

/* ---------- Search + filters (server-side) ---------- */
const search = ref(props.filters?.search ?? '')
const section = ref(props.filters?.section ?? '')
const status = ref(props.filters?.status ?? '')
const alert = ref(props.filters?.alert ?? '')

/* Rows per page (sent to the server as ?per_page=) */
const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100]
const perPage = ref(Number(props.filters?.per_page ?? props.items?.per_page ?? 15))

const hasFilters = computed(() => !!(search.value || section.value || status.value || alert.value))

function reload(extra = {}) {
    router.get(
        BASE_URL,
        {
            search: search.value || undefined,
            section: section.value || undefined,
            status: status.value || undefined,
            alert: alert.value || undefined,
            per_page: perPage.value !== 15 ? perPage.value : undefined,
            ...extra,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    )
}

let timer = null
watch([search, section, status, alert], () => {
    clearTimeout(timer)
    timer = setTimeout(() => reload(), 300)
})

// Changing rows per page goes back to page 1
watch(perPage, () => reload())

function clearFilters() {
    search.value = ''
    section.value = ''
    status.value = ''
    alert.value = ''
}

/* ---------- Alert cards ---------- */
const NEAR_DAYS = computed(() => Number(props.alertSettings?.near_expiry_days ?? 90))
const LOW_PCT = computed(() => Number(props.alertSettings?.low_stock_percent ?? 20))

const alertCards = computed(() => [
    {
        key: 'expired',
        label: 'Expired',
        hint: 'Past expiry, still in stock',
        icon: CalendarX,
        tone: 'text-red-700 dark:text-red-400',
        iconBg: 'bg-red-700 text-white',
        ring: 'ring-red-700',
    },
    {
        key: 'near_expiry',
        label: 'Expiring soon',
        hint: `Within ${NEAR_DAYS.value} days`,
        icon: CalendarClock,
        tone: 'text-orange-700 dark:text-orange-400',
        iconBg: 'bg-orange-500/15 text-orange-700 dark:text-orange-400',
        ring: 'ring-orange-500',
    },
    {
        key: 'low_stock',
        label: 'Low stock',
        hint: `${LOW_PCT.value}% or less of received`,
        icon: TrendingDown,
        tone: 'text-amber-700 dark:text-amber-400',
        iconBg: 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
        ring: 'ring-amber-500',
    },
    {
        key: 'out_of_stock',
        label: 'Out of stock',
        hint: 'Nothing left on the shelf',
        icon: PackageX,
        tone: 'text-destructive',
        iconBg: 'bg-destructive/10 text-destructive',
        ring: 'ring-destructive',
    },
    {
        key: 'needs_order',
        label: 'Needs ordering',
        hint: 'Low or out, no other batch in stock',
        icon: ShoppingCart,
        tone: 'text-primary',
        iconBg: 'bg-primary/10 text-primary',
        ring: 'ring-primary',
    },
    {
        key: 'on_order',
        label: 'On order',
        hint: 'Has a quantity on order',
        icon: Truck,
        tone: 'text-emerald-700 dark:text-emerald-400',
        iconBg: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
        ring: 'ring-emerald-500',
    },
])

const activeAlertLabel = computed(() => alertCards.value.find((c) => c.key === alert.value)?.label ?? '')

function toggleAlert(key) {
    alert.value = alert.value === key ? '' : key
}

/* Per-row stock status, same rules as the controller */
function isOut(item) {
    return !item.archived && Number(item.current_stock ?? 0) <= 0
}

function isLow(item) {
    const stock = Number(item.current_stock ?? 0)
    const received = Number(item.beginning_balance ?? 0)
    return !item.archived && stock > 0 && received > 0 && stock <= received * (LOW_PCT.value / 100)
}

const coveredSet = computed(() => new Set((props.coveredItemNames || []).map(Number)))

// Another batch of the same item name was received / is on order / is well stocked
function isCovered(item) {
    return coveredSet.value.has(Number(item.item_name_id))
}

function needsOrder(item) {
    return (isOut(item) || isLow(item)) && !(Number(item.order_qty) > 0) && !isCovered(item)
}

function isRestocked(item) {
    return (isOut(item) || isLow(item)) && !(Number(item.order_qty) > 0) && isCovered(item)
}

// Every category you have typed on an item. Uses the full list from the controller
// when it is sent, otherwise falls back to the categories on the current page.
const sectionFilterOptions = computed(() => {
    const list = props.sections ?? props.items.data.map((i) => i.sec)
    return [...new Set([...list, section.value].map((v) => v?.trim()).filter(Boolean))]
        .sort((a, b) => a.localeCompare(b))
})

/* ---------- Add / Edit modal ---------- */
const blank = {
    item_name_id: null,
    vol: '',
    brand: '',
    sec: '',
    lot: '',
    exp: '',
    fund: '',
    order_qty: '',
    beginning_balance: '',
    date_received: '',
    unit: '',
    unit_cost: '',
    quarter_delivered: '',
    notes: '',
}

const showModal = ref(false)
const editing = ref(null)
const receivingFrom = ref(null) // the item whose order is being received
const form = useForm({ ...blank })

// Fund source: pick from the list, or choose "Others" and type your own.
// The typed text is what gets saved, not the word "Others".
const fundChoice = ref('')
const fundOther = ref('')

function splitChoice(value, list) {
    if (!value) return { choice: '', other: '' }
    return list.includes(value)
        ? { choice: value, other: '' }
        : { choice: 'Others', other: value }
}

function resolveChoice(choice, other) {
    if (choice === 'Others') return other.trim() || 'Others'
    return choice
}

function dateOnly(value) {
    return value ? String(value).slice(0, 10) : ''
}

function openAdd() {
    editing.value = null
    receivingFrom.value = null
    form.defaults({ ...blank })
    form.reset()
    form.clearErrors()
    fundChoice.value = ''
    fundOther.value = ''
    showModal.value = true
}

function openEdit(item) {
    editing.value = item
    receivingFrom.value = null
    form.defaults({
        item_name_id: item.item_name_id,
        vol: item.vol ?? '',
        brand: item.brand ?? '',
        sec: item.sec ?? '',
        lot: item.lot ?? '',
        exp: dateOnly(item.exp),
        fund: item.fund ?? '',
        order_qty: item.order_qty ?? '',
        beginning_balance: item.beginning_balance ?? '',
        date_received: dateOnly(item.date_received),
        unit: item.unit ?? '',
        unit_cost: item.unit_cost ?? '',
        quarter_delivered: item.quarter_delivered ?? '',
        notes: item.notes ?? '',
    })
    form.reset()
    form.clearErrors()

    const fund = splitChoice(item.fund, FUNDS)
    fundChoice.value = fund.choice
    fundOther.value = fund.other

    showModal.value = true
}

function currentQuarter() {
    const d = new Date()
    return `Q${Math.floor(d.getMonth() / 3) + 1} ${d.getFullYear()}`
}

/* Received: open "Add item" pre-filled from the ordered item, as a new batch.
   The ordered quantity becomes the new batch's beginning balance. */
function openReceive(item) {
    editing.value = null
    receivingFrom.value = item
    form.defaults({
        ...blank,
        item_name_id: item.item_name_id,
        vol: item.vol ?? '',
        brand: item.brand ?? '',
        sec: item.sec ?? '',
        fund: item.fund ?? '',
        unit: item.unit ?? '',
        unit_cost: item.unit_cost ?? '',
        beginning_balance: item.order_qty ?? '',
        order_qty: 0,
        date_received: todayLocal(),
        quarter_delivered: currentQuarter(),
    })
    form.reset()
    form.clearErrors()

    const fund = splitChoice(item.fund, FUNDS)
    fundChoice.value = fund.choice
    fundOther.value = fund.other

    showModal.value = true
}

function closeModal() {
    showModal.value = false
    receivingFrom.value = null
    form.clearErrors()
}

/* Partial delivery: what will still be on order after saving */
const orderedQty = computed(() => Number(receivingFrom.value?.order_qty || 0))
const receivedQty = computed(() => Number(form.beginning_balance || 0))
const remainingOnOrder = computed(() => Math.max(0, orderedQty.value - receivedQty.value))

function submit() {
    const options = { preserveScroll: true, onSuccess: closeModal }

    form.transform((data) => ({
        ...data,
        sec: (data.sec ?? '').trim(),
        fund: resolveChoice(fundChoice.value, fundOther.value),
        received_from_id: receivingFrom.value?.id ?? undefined,
    }))

    if (editing.value) {
        form.put(`${BASE_URL}/${editing.value.id}`, options)
    } else {
        form.post(BASE_URL, options)
    }
}

/* ---------- Archive / restore ---------- */
const archiving = ref(null)
const archiveReason = ref('')
const archiveBusy = ref(false)

function openArchive(item) {
    archiving.value = item
    archiveReason.value = ''
}

function archive() {
    archiveBusy.value = true
    router.delete(`${BASE_URL}/${archiving.value.id}`, {
        data: { reason: archiveReason.value || null },
        preserveScroll: true,
        onFinish: () => {
            archiving.value = null
            archiveBusy.value = false
        },
    })
}

function restore(item) {
    router.patch(restoreUrl(item), {}, { preserveScroll: true })
}

/* ---------- Transfer ---------- */
const TRANSFERS_URL = '/transfers'

const TRANSFER_REMARKS = [
    'MHO', 'Dental', 'RHU II', 'RHU III', 'RHU IV', 'RHU V', 'Others',
]

function todayLocal() {
    const d = new Date()
    const m = String(d.getMonth() + 1).padStart(2, '0')
    const day = String(d.getDate()).padStart(2, '0')
    return `${d.getFullYear()}-${m}-${day}`
}

const transferring = ref(null)
const transferRemarksOther = ref('')
const transferForm = useForm({
    item_id: null,
    qty: 1,
    destination: '',
    remarks: '',
    date: '',
})

const transferStock = computed(() => Number(transferring.value?.current_stock ?? 0))

// Earliest allowed transfer date: the day the batch was received
const transferMinDate = computed(() => {
    const i = transferring.value
    if (!i) return ''
    return dateOnly(i.date_received || i.created_at)
})

const transferDateTooEarly = computed(
    () => !!transferForm.date && !!transferMinDate.value && transferForm.date < transferMinDate.value,
)

const canTransfer = computed(() => {
    const f = transferForm
    if (f.processing) return false
    if (!f.qty || f.qty < 1 || f.qty > transferStock.value) return false
    if (!f.destination.trim() || !f.date || !f.remarks) return false
    if (transferDateTooEarly.value) return false
    if (f.remarks === 'Others' && !transferRemarksOther.value.trim()) return false
    return true
})

function openTransfer(item) {
    transferring.value = item
    transferForm.reset()
    transferForm.clearErrors()
    transferForm.item_id = item.id
    transferForm.qty = 1
    transferForm.date = todayLocal()
    transferRemarksOther.value = ''
}

function closeTransfer() {
    if (transferForm.processing) return
    transferring.value = null
    transferForm.clearErrors()
}

function submitTransfer() {
    if (!canTransfer.value) return

    transferForm
        .transform((data) => ({
            ...data,
            destination: data.destination.trim(),
            remarks: data.remarks === 'Others'
                ? transferRemarksOther.value.trim()
                : data.remarks,
        }))
        .post(TRANSFERS_URL, {
            preserveScroll: true,
            onSuccess: () => {
                transferring.value = null
            },
        })
}

/* ---------- Transaction log link ---------- */
const TXN_URL = '/transactions'

/* ---------- Rows grouped per category ---------- */
const collapsedSections = ref(new Set())

const itemsBySection = computed(() => {
    const groups = []
    const byName = new Map()
    for (const item of props.items.data) {
        const name = item.sec?.trim() || 'Uncategorized'
        let g = byName.get(name)
        if (!g) {
            g = { name, items: [], stock: 0 }
            byName.set(name, g)
            groups.push(g)
        }
        g.items.push(item)
        if (!item.archived) g.stock += Number(item.current_stock || 0)
    }
    return groups
})

function toggleSection(name) {
    const s = new Set(collapsedSections.value)
    s.has(name) ? s.delete(name) : s.add(name)
    collapsedSections.value = s
}

/* ---------- Esc closes whichever dialog is open ---------- */
function onKeydown(e) {
    if (e.key !== 'Escape') return
    if (showModal.value) closeModal()
    else if (transferring.value) closeTransfer()
    else if (archiving.value) archiving.value = null
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown)
    clearTimeout(timer)
})

/* ---------- Expiry ---------- */
function daysUntil(value) {
    if (!value) return null
    const [y, m, d] = dateOnly(value).split('-').map(Number)
    if (!y) return null
    const target = new Date(y, m - 1, d)
    const today = new Date()
    today.setHours(0, 0, 0, 0)
    return Math.round((target - today) / 86_400_000)
}

function expClass(days) {
    if (days === null) return ''
    if (days < 0) return 'bg-red-700 text-white'
    if (days <= 30) return 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300'
    if (days <= 60) return 'bg-orange-100 text-orange-800 dark:bg-orange-500/15 dark:text-orange-300'
    if (days <= 90) return 'bg-yellow-100 text-yellow-800 dark:bg-yellow-500/15 dark:text-yellow-300'
    return 'bg-green-100 text-green-800 dark:bg-green-500/15 dark:text-green-300'
}

function expTitle(days) {
    if (days === null) return ''
    if (days < 0) return `Expired ${-days} day${days === -1 ? '' : 's'} ago`
    if (days === 0) return 'Expires today'
    return `Expires in ${days} day${days === 1 ? '' : 's'}`
}

/* ---------- Helpers ---------- */
function formatDate(value) {
    if (!value) return '—'
    const [y, m, d] = dateOnly(value).split('-').map(Number)
    return new Date(y, m - 1, d).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    })
}

function formatMoney(value) {
    const n = Number(value)
    if (!n) return '—'
    return n.toLocaleString('en-PH', { style: 'currency', currency: 'PHP' })
}

function cleanLabel(label) {
    return label.replace('&laquo;', '').replace('&raquo;', '').trim()
}

// "Previous" / "Next" links get arrow icons instead of text
function linkKind(label) {
    if (/previous|&laquo;/i.test(label)) return 'prev'
    if (/next|&raquo;/i.test(label)) return 'next'
    return 'page'
}

const inputClass =
    'w-full rounded-lg border bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
</script>

<template>
    <Head title="Items" />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Items</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Batches of supplies, with their lot, expiry and cost.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link
                    :href="TRANSFERS_URL"
                    class="inline-flex items-center gap-2 rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <ArrowRightLeft class="size-4" />
                    Transfers
                </Link>
                <Link
                    :href="TXN_URL"
                    class="inline-flex items-center gap-2 rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <History class="size-4" />
                    Transaction log
                </Link>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-sm transition hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                    @click="openAdd"
                >
                    <Plus class="size-4" />
                    Add item
                </button>
            </div>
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

        <!-- Alert cards -->
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            <button
                v-for="card in alertCards"
                :key="card.key"
                type="button"
                class="flex items-start gap-3 rounded-xl border border-border bg-card p-4 text-left shadow-sm transition hover:bg-muted/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                :class="alert === card.key ? ['ring-2', card.ring] : ''"
                :aria-pressed="alert === card.key"
                :title="alert === card.key ? 'Click to show all items' : `Show only: ${card.label}`"
                @click="toggleAlert(card.key)"
            >
                <span class="flex size-9 shrink-0 items-center justify-center rounded-lg" :class="card.iconBg">
                    <component :is="card.icon" class="size-4" />
                </span>
                <span class="min-w-0">
                    <span class="block text-2xl font-semibold leading-none tabular-nums" :class="(alerts[card.key] ?? 0) > 0 ? card.tone : 'text-muted-foreground'">
                        {{ alerts[card.key] ?? 0 }}
                    </span>
                    <span class="mt-1 block text-sm font-medium">{{ card.label }}</span>
                    <span class="block text-xs text-muted-foreground">{{ card.hint }}</span>
                </span>
            </button>
        </div>

        <!-- Table card -->
        <div class="overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm">
            <!-- Toolbar -->
            <div class="flex flex-wrap items-center gap-3 border-b border-border p-4">
                <div class="relative w-full sm:max-w-xs">
                    <label for="search" class="sr-only">Search items</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        id="search"
                        v-model="search"
                        type="search"
                        placeholder="Search name, brand or lot"
                        class="w-full rounded-lg border border-input bg-background py-2 pl-9 pr-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    />
                </div>

                <label class="sr-only" for="filter-section">Category</label>
                <select
                    id="filter-section"
                    v-model="section"
                    class="rounded-lg border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <option value="">All categories</option>
                    <option v-for="s in sectionFilterOptions" :key="s" :value="s">{{ s }}</option>
                </select>

                <label class="sr-only" for="filter-status">Status</label>
                <select
                    id="filter-status"
                    v-model="status"
                    class="rounded-lg border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <option value="">Active and archived</option>
                    <option value="active">Active only</option>
                    <option value="archived">Archived only</option>
                </select>

                <span
                    v-if="alert"
                    class="inline-flex items-center gap-1 rounded-full bg-primary/10 py-1 pl-3 pr-1 text-xs font-medium text-primary"
                >
                    {{ activeAlertLabel }}
                    <button
                        type="button"
                        class="rounded-full p-0.5 hover:bg-primary/20"
                        aria-label="Remove alert filter"
                        @click="alert = ''"
                    >
                        <X class="size-3.5" />
                    </button>
                </span>

                <button
                    v-if="hasFilters"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg px-2 py-2 text-sm text-muted-foreground hover:text-foreground"
                    @click="clearFilters"
                >
                    <X class="size-4" />
                    Clear
                </button>

                <p class="ml-auto text-sm text-muted-foreground">
                    {{ items.total }} {{ items.total === 1 ? 'item' : 'items' }}
                </p>
            </div>

            <!-- Expiry legend -->
            <div class="flex flex-wrap items-center gap-2 border-b border-border px-4 py-2.5 text-xs text-muted-foreground">
                <span>Expiry</span>
                <span class="rounded-full bg-red-700 px-2 py-0.5 font-medium text-white">Expired</span>
                <span class="rounded-full bg-red-100 px-2 py-0.5 font-medium text-red-800 dark:bg-red-500/15 dark:text-red-300">30 days or less</span>
                <span class="rounded-full bg-orange-100 px-2 py-0.5 font-medium text-orange-800 dark:bg-orange-500/15 dark:text-orange-300">31–60 days</span>
                <span class="rounded-full bg-yellow-100 px-2 py-0.5 font-medium text-yellow-800 dark:bg-yellow-500/15 dark:text-yellow-300">61–90 days</span>
                <span class="rounded-full bg-green-100 px-2 py-0.5 font-medium text-green-800 dark:bg-green-500/15 dark:text-green-300">Over 90 days</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[1100px] text-sm">
                    <thead>
                        <tr class="border-b border-border bg-muted/40 text-left text-muted-foreground">
                            <th scope="col" class="px-4 py-3 font-medium">Item</th>
                            <th scope="col" class="px-4 py-3 font-medium">Category</th>
                            <th scope="col" class="px-4 py-3 font-medium">Fund</th>
                            <th scope="col" class="px-4 py-3 font-medium">Lot</th>
                            <th scope="col" class="px-4 py-3 font-medium">Expiry</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Received</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Stock</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">On Order</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Unit cost</th>
                            <th scope="col" class="px-4 py-3 font-medium">Received Date</th>
                            <th scope="col" class="px-4 py-3 font-medium">Quarter Delivered</th>
                            <th scope="col" class="px-4 py-3 font-medium">Status</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody v-for="group in itemsBySection" :key="group.name" class="divide-y divide-border">
                        <!-- Category header -->
                        <tr
                            class="cursor-pointer bg-muted/60 hover:bg-muted"
                            :aria-expanded="!collapsedSections.has(group.name)"
                            @click="toggleSection(group.name)"
                        >
                            <td colspan="13" class="border-y border-border px-4 py-2.5">
                                <div class="flex items-center gap-2">
                                    <ChevronDown
                                        class="size-4 text-muted-foreground transition-transform"
                                        :class="{ '-rotate-90': collapsedSections.has(group.name) }"
                                    />
                                    <span class="text-xs font-semibold uppercase tracking-wider text-primary">{{ group.name }}</span>
                                    <span class="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary">
                                        {{ group.items.length }} {{ group.items.length === 1 ? 'item' : 'items' }}
                                    </span>
                                    <span class="ml-auto text-xs text-muted-foreground">
                                        {{ group.stock.toLocaleString() }} in stock
                                    </span>
                                </div>
                            </td>
                        </tr>

                        <template v-if="!collapsedSections.has(group.name)">
                        <tr
                            v-for="item in group.items"
                            :key="item.id"
                            class="transition-colors hover:bg-muted/40"
                            :class="{ 'opacity-60': item.archived }"
                        >
                            <td class="max-w-xs px-4 py-3">
                                <Link :href="`${BASE_URL}/${item.id}`" class="font-medium hover:underline">
                                    {{ item.item_name?.name ?? '—' }}
                                </Link>
                                <p class="text-xs text-muted-foreground">
                                    {{ [item.brand, item.vol].filter(Boolean).join(' · ') || 'No brand or pack size' }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    v-if="item.sec"
                                    class="inline-flex rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                                >
                                    {{ item.sec }}
                                </span>
                                <span v-else class="text-muted-foreground">—</span>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">{{ item.fund || '—' }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-muted-foreground">{{ item.lot || '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span
                                    v-if="item.exp"
                                    class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
                                    :class="expClass(daysUntil(item.exp))"
                                    :title="expTitle(daysUntil(item.exp))"
                                >
                                    {{ formatDate(item.exp) }}
                                </span>
                                <span v-else class="text-muted-foreground">—</span>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-muted-foreground">
                                {{ item.beginning_balance ?? 0 }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums">
                                <span :class="isOut(item) ? 'text-destructive' : isLow(item) ? 'text-amber-700 dark:text-amber-400' : ''">
                                    {{ item.current_stock ?? '—' }}
                                </span>
                                <span v-if="item.current_stock != null" class="text-xs font-normal text-muted-foreground">{{ item.unit }}</span>
                                <span
                                    v-if="isOut(item)"
                                    class="mt-1 block w-fit rounded-full bg-destructive/10 px-2 py-0.5 text-xs font-medium text-destructive ml-auto"
                                >
                                    Out of stock
                                </span>
                                <span
                                    v-else-if="isLow(item)"
                                    class="mt-1 block w-fit rounded-full bg-amber-500/15 px-2 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-400 ml-auto"
                                >
                                    Low stock
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                {{ item.order_qty }} <span class="text-xs text-muted-foreground">{{ item.unit }}</span>
                                <span
                                    v-if="needsOrder(item)"
                                    class="mt-1 ml-auto flex w-fit items-center gap-1 rounded-full bg-primary/10 px-2 py-0.5 text-xs font-medium text-primary"
                                >
                                    <ShoppingCart class="size-3" />
                                    Needs order
                                </span>
                                <span
                                    v-else-if="isRestocked(item)"
                                    class="mt-1 ml-auto flex w-fit items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                                    title="Another batch of this item has stock or is on order"
                                >
                                    <PackageCheck class="size-3" />
                                    Restocked
                                </span>
                                <span
                                    v-else-if="Number(item.order_qty) > 0 && !item.archived"
                                    class="mt-1 ml-auto flex w-fit items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                    <Truck class="size-3" />
                                    On order
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                {{ formatMoney(item.unit_cost) }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ formatDate(item.date_received) }}</td>
                            <td class="px-4 py-3 text-muted-foreground">{{ item.quarter_delivered || '—' }}</td>
                            <td class="px-4 py-3">
                                <span
                                    v-if="item.archived"
                                    class="inline-flex rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium"
                                    :title="item.archived_reason ? `${item.archived_reason} (${formatDate(item.archived_date)})` : formatDate(item.archived_date)"
                                >
                                    Archived
                                </span>
                                <span
                                    v-else
                                    class="inline-flex rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                    Active
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <button
                                        v-if="!item.archived && Number(item.order_qty) > 0"
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-md border border-emerald-500/40 bg-emerald-500/10 px-2.5 py-1.5 text-xs font-medium text-emerald-700 transition hover:bg-emerald-500/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring dark:text-emerald-400"
                                        :title="`Mark ${item.order_qty} ${item.unit} as received and add a new batch`"
                                        @click="openReceive(item)"
                                    >
                                        <PackageCheck class="size-4" />
                                        Received
                                    </button>
                                    <button
                                        v-if="!item.archived"
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-primary/10 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-40"
                                        aria-label="Transfer item"
                                        :title="Number(item.current_stock) > 0 ? 'Transfer' : 'No stock to transfer'"
                                        :disabled="!(Number(item.current_stock) > 0)"
                                        @click="openTransfer(item)"
                                    >
                                        <ArrowRightLeft class="size-4" />
                                    </button>
                                    <button
                                        v-if="!item.archived"
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label="Edit item"
                                        title="Edit"
                                        @click="openEdit(item)"
                                    >
                                        <Pencil class="size-4" />
                                    </button>
                                    <button
                                        v-if="!item.archived"
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label="Archive item"
                                        title="Archive"
                                        @click="openArchive(item)"
                                    >
                                        <Archive class="size-4" />
                                    </button>
                                    <button
                                        v-else
                                        type="button"
                                        class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        @click="restore(item)"
                                    >
                                        <ArchiveRestore class="size-4" />
                                        Restore
                                    </button>
                                </div>
                            </td>
                        </tr>
                        </template>
                    </tbody>

                    <tbody v-if="!items.data.length">
                        <tr>
                            <td colspan="13" class="px-4 py-16 text-center">
                                <p class="font-medium">{{ hasFilters ? 'No matches' : 'No items yet' }}</p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ hasFilters ? 'Try a different search or clear the filters.' : 'Add your first item to get started.' }}
                                </p>
                                <button
                                    v-if="!hasFilters"
                                    type="button"
                                    class="mt-4 inline-flex items-center gap-2 rounded-lg border border-input px-3 py-1.5 text-sm font-medium hover:bg-muted"
                                    @click="openAdd"
                                >
                                    <Plus class="size-4" />
                                    Add item
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <nav
                v-if="items.total > 0"
                class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4 text-sm"
                aria-label="Pagination"
            >
                <div class="flex flex-wrap items-center gap-3 text-muted-foreground">
                    <span>Showing {{ items.from }}–{{ items.to }} of {{ items.total }}</span>
                    <label class="flex items-center gap-2">
                        <span>Rows</span>
                        <select
                            v-model.number="perPage"
                            class="rounded-md border border-input bg-background px-2 py-1 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        >
                            <option v-for="n in PER_PAGE_OPTIONS" :key="n" :value="n">{{ n }}</option>
                        </select>
                    </label>
                </div>

                <div v-if="items.last_page > 1" class="flex flex-wrap gap-1">
                    <template v-for="(link, i) in items.links" :key="`${i}-${link.label}`">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            preserve-state
                            class="inline-flex min-w-9 items-center justify-center rounded-md border px-3 py-1.5 transition"
                            :class="
                                link.active
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-input hover:bg-muted'
                            "
                            :aria-current="link.active ? 'page' : undefined"
                            :aria-label="linkKind(link.label) === 'prev' ? 'Previous page' : linkKind(link.label) === 'next' ? 'Next page' : undefined"
                        >
                            <ChevronLeft v-if="linkKind(link.label) === 'prev'" class="size-4" />
                            <ChevronRight v-else-if="linkKind(link.label) === 'next'" class="size-4" />
                            <template v-else>{{ cleanLabel(link.label) }}</template>
                        </Link>
                        <span
                            v-else
                            class="inline-flex min-w-9 items-center justify-center rounded-md border border-border px-3 py-1.5 text-muted-foreground/50"
                        >
                            <ChevronLeft v-if="linkKind(link.label) === 'prev'" class="size-4" />
                            <ChevronRight v-else-if="linkKind(link.label) === 'next'" class="size-4" />
                            <template v-else>{{ cleanLabel(link.label) }}</template>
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
            class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-xl border border-border bg-background p-6 shadow-xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="item-modal-title"
        >
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="item-modal-title" class="text-lg font-semibold">
                        {{ editing ? 'Edit item' : receivingFrom ? 'Receive order' : 'Add item' }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Fields marked * are required.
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

            <div
                v-if="receivingFrom"
                class="mt-4 flex items-start gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-800 dark:text-emerald-300"
            >
                <PackageCheck class="mt-0.5 size-4 shrink-0" />
                <span>
                    <strong>{{ orderedQty }} {{ receivingFrom.unit }}</strong>
                    of <strong>{{ receivingFrom.item_name?.name }}</strong> is on order.
                    Put the quantity that actually arrived in <strong>Beginning balance</strong>,
                    and enter the new lot number and expiry.
                    <span class="mt-1.5 block font-medium">
                        <template v-if="receivedQty <= 0">Enter how many arrived.</template>
                        <template v-else-if="remainingOnOrder > 0">
                            Receiving {{ receivedQty }} → {{ remainingOnOrder }} {{ receivingFrom.unit }} will stay on order.
                        </template>
                        <template v-else>
                            Receiving {{ receivedQty }} → the order will be fully cleared.
                        </template>
                    </span>
                </span>
            </div>

            <form class="mt-5 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                <!-- Item name: searchable dropdown -->
                <div class="sm:col-span-2">
                    <label for="item_name_id" class="mb-1.5 block text-sm font-medium">Item name *</label>
                    <ItemNameSelect
                        id="item_name_id"
                        v-model="form.item_name_id"
                        :options="itemNames"
                        :invalid="!!form.errors.item_name_id"
                    />
                    <p v-if="form.errors.item_name_id" class="mt-1.5 text-sm text-destructive">
                        {{ form.errors.item_name_id }}
                    </p>
                </div>

                <div>
                    <label for="brand" class="mb-1.5 block text-sm font-medium">Brand</label>
                    <input id="brand" v-model="form.brand" type="text" maxlength="255" :class="[inputClass, form.errors.brand ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.brand" class="mt-1.5 text-sm text-destructive">{{ form.errors.brand }}</p>
                </div>

                <div>
                    <label for="vol" class="mb-1.5 block text-sm font-medium">Pack size</label>
                    <input id="vol" v-model="form.vol" type="text" maxlength="255" :class="[inputClass, form.errors.vol ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.vol" class="mt-1.5 text-sm text-destructive">{{ form.errors.vol }}</p>
                </div>

                <div>
                    <label for="sec" class="mb-1.5 block text-sm font-medium">Category</label>
                    <input id="sec" v-model="form.sec" type="text" maxlength="255" placeholder="e.g. Wound Care" :class="[inputClass, form.errors.sec ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.sec" class="mt-1.5 text-sm text-destructive">{{ form.errors.sec }}</p>
                </div>

                <div>
                    <label for="fund" class="mb-1.5 block text-sm font-medium">Fund source</label>
                    <select id="fund" v-model="fundChoice" :class="[inputClass, form.errors.fund ? 'border-destructive' : 'border-input']">
                        <option value="">None</option>
                        <option v-for="f in FUNDS" :key="f" :value="f">{{ f }}</option>
                    </select>
                    <input
                        v-if="fundChoice === 'Others'"
                        v-model="fundOther"
                        type="text"
                        maxlength="255"
                        placeholder="Type the fund source"
                        aria-label="Other fund source"
                        :class="[inputClass, 'mt-2', form.errors.fund ? 'border-destructive' : 'border-input']"
                    />
                    <p v-if="form.errors.fund" class="mt-1.5 text-sm text-destructive">{{ form.errors.fund }}</p>
                </div>

                <div>
                    <label for="lot" class="mb-1.5 block text-sm font-medium">Lot number</label>
                    <input id="lot" v-model="form.lot" type="text" maxlength="255" :class="[inputClass, form.errors.lot ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.lot" class="mt-1.5 text-sm text-destructive">{{ form.errors.lot }}</p>
                </div>

                <div>
                    <label for="exp" class="mb-1.5 block text-sm font-medium">Expiration date</label>
                    <input id="exp" v-model="form.exp" type="date" :class="[inputClass, form.errors.exp ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.exp" class="mt-1.5 text-sm text-destructive">{{ form.errors.exp }}</p>
                </div>

                <div>
                    <label for="unit" class="mb-1.5 block text-sm font-medium">Unit *</label>
                    <input id="unit" v-model="form.unit" type="text" maxlength="255" placeholder="pcs, box, vial…" :class="[inputClass, form.errors.unit ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.unit" class="mt-1.5 text-sm text-destructive">{{ form.errors.unit }}</p>
                </div>

                <div>
                    <label for="beginning_balance" class="mb-1.5 block text-sm font-medium">
                        {{ receivingFrom ? 'Quantity received *' : 'Beginning balance' }}
                    </label>
                    <input id="beginning_balance" v-model="form.beginning_balance" type="number" min="0" step="1" :class="[inputClass, form.errors.beginning_balance ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.beginning_balance" class="mt-1.5 text-sm text-destructive">{{ form.errors.beginning_balance }}</p>
                </div>

                <div>
                    <label for="unit_cost" class="mb-1.5 block text-sm font-medium">Unit cost</label>
                    <input id="unit_cost" v-model="form.unit_cost" type="number" min="0" step="0.01" :class="[inputClass, form.errors.unit_cost ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.unit_cost" class="mt-1.5 text-sm text-destructive">{{ form.errors.unit_cost }}</p>
                </div>

                <div>
                    <label for="order_qty" class="mb-1.5 block text-sm font-medium">Order quantity</label>
                    <input id="order_qty" v-model="form.order_qty" type="number" min="0" step="1" :class="[inputClass, form.errors.order_qty ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.order_qty" class="mt-1.5 text-sm text-destructive">{{ form.errors.order_qty }}</p>
                </div>

                <div>
                    <label for="date_received" class="mb-1.5 block text-sm font-medium">Date received</label>
                    <input id="date_received" v-model="form.date_received" type="date" :class="[inputClass, form.errors.date_received ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.date_received" class="mt-1.5 text-sm text-destructive">{{ form.errors.date_received }}</p>
                </div>

                <div>
                    <label for="quarter_delivered" class="mb-1.5 block text-sm font-medium">Quarter delivered</label>
                    <input id="quarter_delivered" v-model="form.quarter_delivered" type="text" maxlength="255" placeholder="Q1 2026" :class="[inputClass, form.errors.quarter_delivered ? 'border-destructive' : 'border-input']" />
                    <p v-if="form.errors.quarter_delivered" class="mt-1.5 text-sm text-destructive">{{ form.errors.quarter_delivered }}</p>
                </div>

                <div class="sm:col-span-2">
                    <label for="notes" class="mb-1.5 block text-sm font-medium">Notes</label>
                    <textarea id="notes" v-model="form.notes" rows="3" :class="[inputClass, form.errors.notes ? 'border-destructive' : 'border-input']"></textarea>
                    <p v-if="form.errors.notes" class="mt-1.5 text-sm text-destructive">{{ form.errors.notes }}</p>
                </div>

                <div class="mt-2 flex justify-end gap-2 sm:col-span-2">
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
                        :disabled="form.processing || (receivingFrom && receivedQty <= 0)"
                    >
                        {{ editing ? 'Save changes' : receivingFrom ? 'Save received batch' : 'Add item' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Transfer dialog -->
    <div
        v-if="transferring"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
        @click.self="closeTransfer"
    >
        <div
            class="w-full max-w-md rounded-xl border border-border bg-background p-6 shadow-xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="transfer-title"
        >
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 id="transfer-title" class="text-lg font-semibold">Transfer item</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ transferring.item_name?.name ?? '—' }}
                        <span v-if="transferring.lot" class="font-mono text-xs">· Lot {{ transferring.lot }}</span>
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                    aria-label="Close"
                    :disabled="transferForm.processing"
                    @click="closeTransfer"
                >
                    <X class="size-4" />
                </button>
            </div>

            <div class="mt-4 rounded-lg bg-muted/50 px-3 py-2 text-sm">
                Available stock:
                <span class="font-semibold tabular-nums">{{ transferStock }}</span>
                <span class="text-muted-foreground">{{ transferring.unit }}</span>
            </div>

            <form class="mt-4 grid gap-4" @submit.prevent="submitTransfer">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="transfer_qty" class="mb-1.5 block text-sm font-medium">Quantity *</label>
                        <input
                            id="transfer_qty"
                            v-model.number="transferForm.qty"
                            type="number"
                            min="1"
                            :max="transferStock"
                            step="1"
                            :class="[inputClass, transferForm.errors.qty || transferForm.qty > transferStock ? 'border-destructive' : 'border-input']"
                        />
                        <p v-if="transferForm.errors.qty" class="mt-1.5 text-sm text-destructive">{{ transferForm.errors.qty }}</p>
                        <p v-else-if="transferForm.qty > transferStock" class="mt-1.5 text-sm text-destructive">
                            Only {{ transferStock }} available.
                        </p>
                    </div>

                    <div>
                        <label for="transfer_date" class="mb-1.5 block text-sm font-medium">Date *</label>
                        <input
                            id="transfer_date"
                            v-model="transferForm.date"
                            type="date"
                            :min="transferMinDate || undefined"
                            :class="[inputClass, transferForm.errors.date || transferDateTooEarly ? 'border-destructive' : 'border-input']"
                        />
                        <p v-if="transferForm.errors.date" class="mt-1.5 text-sm text-destructive">{{ transferForm.errors.date }}</p>
                        <p v-else-if="transferDateTooEarly" class="mt-1.5 text-sm text-destructive">
                            Can't be before it was received ({{ formatDate(transferMinDate) }}).
                        </p>
                        <p v-else-if="transferMinDate" class="mt-1.5 text-xs text-muted-foreground">
                            Received {{ formatDate(transferMinDate) }}
                        </p>
                    </div>
                </div>

                <div>
                    <label for="transfer_destination" class="mb-1.5 block text-sm font-medium">Destination *</label>
                    <input
                        id="transfer_destination"
                        v-model="transferForm.destination"
                        type="text"
                        maxlength="255"
                        placeholder="Enter destination…"
                        :class="[inputClass, transferForm.errors.destination ? 'border-destructive' : 'border-input']"
                    />
                    <p v-if="transferForm.errors.destination" class="mt-1.5 text-sm text-destructive">{{ transferForm.errors.destination }}</p>
                </div>

                <div>
                    <label for="transfer_remarks" class="mb-1.5 block text-sm font-medium">Remarks / Destination *</label>
                    <select
                        id="transfer_remarks"
                        v-model="transferForm.remarks"
                        :class="[inputClass, transferForm.errors.remarks ? 'border-destructive' : 'border-input']"
                    >
                        <option value="" disabled>Select destination…</option>
                        <option v-for="r in TRANSFER_REMARKS" :key="r" :value="r">{{ r }}</option>
                    </select>
                    <input
                        v-if="transferForm.remarks === 'Others'"
                        v-model="transferRemarksOther"
                        type="text"
                        maxlength="255"
                        placeholder="Please specify…"
                        aria-label="Other remarks"
                        :class="[inputClass, 'mt-2', transferForm.errors.remarks ? 'border-destructive' : 'border-input']"
                    />
                    <p v-if="transferForm.errors.remarks" class="mt-1.5 text-sm text-destructive">{{ transferForm.errors.remarks }}</p>
                </div>

                <p v-if="transferForm.errors.item_id" class="text-sm text-destructive">{{ transferForm.errors.item_id }}</p>

                <div class="mt-2 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted"
                        :disabled="transferForm.processing"
                        @click="closeTransfer"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                        :disabled="!canTransfer"
                    >
                        <ArrowRightLeft class="size-4" />
                        {{ transferForm.processing ? 'Transferring…' : 'Transfer' }}
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Archive dialog -->
    <div
        v-if="archiving"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
        @click.self="archiving = null"
    >
        <div
            class="w-full max-w-sm rounded-xl border border-border bg-background p-6 shadow-xl"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="archive-title"
        >
            <div class="flex size-10 items-center justify-center rounded-full bg-destructive/10 text-destructive">
                <Archive class="size-5" />
            </div>
            <h2 id="archive-title" class="mt-4 text-lg font-semibold">
                Archive “{{ archiving.item_name?.name }}”?
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                You can restore it later from the archived list.
            </p>

            <label for="archive-reason" class="mt-4 block text-sm font-medium">Reason (optional)</label>
            <input
                id="archive-reason"
                v-model="archiveReason"
                type="text"
                maxlength="255"
                placeholder="Expired, damaged, recalled…"
                class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                @keydown.enter.prevent="archive"
            />

            <div class="mt-6 flex justify-end gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted"
                    @click="archiving = null"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-destructive px-4 py-2 text-sm font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                    :disabled="archiveBusy"
                    @click="archive"
                >
                    Archive
                </button>
            </div>
        </div>
    </div>
</template>