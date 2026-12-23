<script setup>
import { ref, watch, computed, onMounted, onUnmounted } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import {
    Search, X, CheckCircle2, AlertCircle, Pencil, Trash2,
    ArrowDownToLine, ArrowUpFromLine, ChevronLeft, ChevronRight, Package,
} from '@lucide/vue'
import EditTxnModal from '@/components/Pharmacy/modals/Edittxnmodal.vue'
import StockModal from '@/components/Pharmacy/modals/StockModal.vue'
import SuccessMessage from '@/components/SuccessMessage.vue'

const props = defineProps({
    transactions: Object, // Laravel paginator: { data, links, total, from, to, last_page }
    items: { type: Array, default: () => [] }, // active items for Stock in / out
    months: { type: Array, default: () => [] }, // [{ value: '2026-11', label: 'November 2026' }]
    filters: Object, // { search, type, month, per_page }
})

// Plain URLs, so this page doesn't depend on Ziggy or Wayfinder
const BASE_URL = '/transactions'
const ITEMS_URL = '/items'

const page = usePage()
const flash = computed(() => page.props.flash ?? {})

/* ---------- Search + filters (server-side) ---------- */
const search = ref(props.filters?.search ?? '')
const type = ref(props.filters?.type ?? '')
const month = ref(props.filters?.month ?? '')

const PER_PAGE_OPTIONS = [10, 15, 25, 50, 100]
const perPage = ref(Number(props.filters?.per_page ?? props.transactions?.per_page ?? 15))

const hasFilters = computed(() => !!(search.value || type.value || month.value))

function reload() {
    router.get(
        BASE_URL,
        {
            search: search.value || undefined,
            type: type.value || undefined,
            month: month.value || undefined,
            per_page: perPage.value !== 15 ? perPage.value : undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    )
}

let timer = null
watch([search, type, month], () => {
    clearTimeout(timer)
    timer = setTimeout(reload, 300)
})

watch(perPage, reload)

function clearFilters() {
    search.value = ''
    type.value = ''
    month.value = ''
}

/* ---------- Stock in / out ---------- */
const stockModal = ref({ show: false, type: 'in' })

function openStock(kind) {
    stockModal.value = { show: true, type: kind }
}

/* ---------- Edit ---------- */
const editModal = ref({ show: false, txn: null })

function openEdit(t) {
    editModal.value = { show: true, txn: t }
}

/* ---------- Delete ---------- */
const deleting = ref(null)
const deleteBusy = ref(false)

function cancelDelete() {
    if (deleteBusy.value) return
    deleting.value = null
}

function confirmDelete() {
    if (!deleting.value) return
    deleteBusy.value = true
    router.delete(`${BASE_URL}/${deleting.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleting.value = null
            deleteBusy.value = false
        },
    })
}

function onKeydown(e) {
    if (e.key === 'Escape' && deleting.value) cancelDelete()
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown)
    clearTimeout(timer)
})

/* ---------- Helpers ---------- */
const TYPE_LABEL = { in: 'Stock in', out: 'Stock out', adj: 'Adjustment' }
const TYPE_CLASS = {
    in: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    out: 'bg-destructive/10 text-destructive',
    adj: 'bg-purple-500/10 text-purple-700 dark:text-purple-400',
}

function itemName(t) {
    return t.item?.item_name?.name ?? t.item?.name ?? 'Deleted item'
}

function isWastage(t) {
    return (t.note || '').startsWith('[WASTAGE/')
}

function formatDate(value) {
    if (!value) return '—'
    const [y, m, d] = String(value).slice(0, 10).split('-').map(Number)
    if (!y) return String(value)
    return new Date(y, m - 1, d).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' })
}

function cleanLabel(label) {
    return label.replace('&laquo;', '').replace('&raquo;', '').trim()
}

function linkKind(label) {
    if (/previous|&laquo;/i.test(label)) return 'prev'
    if (/next|&raquo;/i.test(label)) return 'next'
    return 'page'
}

const selectClass =
    'rounded-lg border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
</script>

<template>
    <Head title="Transaction log" />
    <SuccessMessage />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Transaction log</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Every stock movement: received, issued, adjusted and wasted.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link
                    :href="ITEMS_URL"
                    class="inline-flex items-center gap-2 rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <Package class="size-4" />
                    Items
                </Link>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg border border-emerald-500/40 bg-emerald-500/10 px-4 py-2 text-sm font-medium text-emerald-700 transition hover:bg-emerald-500/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring dark:text-emerald-400"
                    @click="openStock('in')"
                >
                    <ArrowDownToLine class="size-4" />
                    Stock in
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-4 py-2 text-sm font-medium text-destructive transition hover:bg-destructive/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    @click="openStock('out')"
                >
                    <ArrowUpFromLine class="size-4" />
                    Stock out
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

        <!-- Table card -->
        <div class="overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm">
            <!-- Toolbar -->
            <div class="flex flex-wrap items-center gap-3 border-b border-border p-4">
                <div class="relative w-full sm:max-w-xs">
                    <label for="txn-search" class="sr-only">Search transactions</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        id="txn-search"
                        v-model="search"
                        type="search"
                        placeholder="Search item, lot, note or staff"
                        class="w-full rounded-lg border border-input bg-background py-2 pl-9 pr-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    />
                </div>

                <label class="sr-only" for="filter-type">Type</label>
                <select id="filter-type" v-model="type" :class="selectClass">
                    <option value="">All types</option>
                    <option value="in">Stock in</option>
                    <option value="out">Stock out</option>
                    <option value="adj">Adjustment</option>
                    <option value="wastage">Wastage only</option>
                </select>

                <label class="sr-only" for="filter-month">Month</label>
                <select id="filter-month" v-model="month" :class="selectClass">
                    <option value="">All months</option>
                    <option v-for="m in months" :key="m.value" :value="m.value">{{ m.label }}</option>
                </select>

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
                    {{ transactions.total }} {{ transactions.total === 1 ? 'transaction' : 'transactions' }}
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-sm">
                    <thead>
                        <tr class="border-b border-border bg-muted/40 text-left text-muted-foreground">
                            <th scope="col" class="px-4 py-3 font-medium">Date</th>
                            <th scope="col" class="px-4 py-3 font-medium">Item</th>
                            <th scope="col" class="px-4 py-3 font-medium">Lot</th>
                            <th scope="col" class="px-4 py-3 font-medium">Type</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Qty</th>
                            <th scope="col" class="px-4 py-3 font-medium">Note</th>
                            <th scope="col" class="px-4 py-3 font-medium">By</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="t in transactions.data" :key="t.id" class="transition-colors hover:bg-muted/40">
                            <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ formatDate(t.date) }}</td>
                            <td class="max-w-xs px-4 py-3">
                                <Link v-if="t.item" :href="`${ITEMS_URL}/${t.item.id}`" class="font-medium hover:underline">
                                    {{ itemName(t) }}
                                </Link>
                                <span v-else class="font-medium text-muted-foreground">{{ itemName(t) }}</span>
                                <p v-if="t.item?.brand" class="text-xs text-muted-foreground">{{ t.item.brand }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-muted-foreground">{{ t.item?.lot || '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium" :class="TYPE_CLASS[t.type]">
                                    {{ TYPE_LABEL[t.type] ?? t.type }}
                                </span>
                                <span
                                    v-if="isWastage(t)"
                                    class="ml-1 inline-flex rounded-full bg-orange-500/15 px-2.5 py-0.5 text-xs font-medium text-orange-700 dark:text-orange-400"
                                >
                                    Wastage
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums">
                                <span :class="t.type === 'in' ? 'text-emerald-700 dark:text-emerald-400' : t.type === 'out' ? 'text-destructive' : ''">
                                    {{ t.type === 'in' ? '+' : t.type === 'out' ? '−' : '' }}{{ t.qty }}
                                </span>
                                <span class="text-xs font-normal text-muted-foreground"> {{ t.item?.unit }}</span>
                            </td>
                            <td class="max-w-sm px-4 py-3 text-muted-foreground">
                                <span class="line-clamp-2" :title="t.note || ''">{{ t.note || '—' }}</span>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ t.performed_by || '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label="Edit transaction"
                                        title="Edit"
                                        @click="openEdit(t)"
                                    >
                                        <Pencil class="size-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label="Delete transaction"
                                        title="Delete"
                                        @click="deleting = t"
                                    >
                                        <Trash2 class="size-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="!transactions.data.length">
                            <td colspan="8" class="px-4 py-16 text-center">
                                <p class="font-medium">{{ hasFilters ? 'No matches' : 'No transactions yet' }}</p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ hasFilters ? 'Try a different search or clear the filters.' : 'Record a stock in or stock out to get started.' }}
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <nav
                v-if="transactions.total > 0"
                class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4 text-sm"
                aria-label="Pagination"
            >
                <div class="flex flex-wrap items-center gap-3 text-muted-foreground">
                    <span>Showing {{ transactions.from }}–{{ transactions.to }} of {{ transactions.total }}</span>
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

                <div v-if="transactions.last_page > 1" class="flex flex-wrap gap-1">
                    <template v-for="(link, i) in transactions.links" :key="`${i}-${link.label}`">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            preserve-state
                            class="inline-flex min-w-9 items-center justify-center rounded-md border px-3 py-1.5 transition"
                            :class="link.active ? 'border-primary bg-primary text-primary-foreground' : 'border-input hover:bg-muted'"
                            :aria-current="link.active ? 'page' : undefined"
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

    <!-- Delete dialog -->
    <div
        v-if="deleting"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
        @click.self="cancelDelete"
    >
        <div
            class="w-full max-w-sm rounded-xl border border-border bg-background p-6 shadow-xl"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="delete-txn-title"
        >
            <div class="flex size-10 items-center justify-center rounded-full bg-destructive/10 text-destructive">
                <Trash2 class="size-5" />
            </div>
            <h2 id="delete-txn-title" class="mt-4 text-lg font-semibold">Delete this transaction?</h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ TYPE_LABEL[deleting.type] }} of {{ deleting.qty }} {{ deleting.item?.unit }} — {{ itemName(deleting) }}.
                The item's stock will be recalculated. This cannot be undone.
            </p>

            <div class="mt-6 flex justify-end gap-2">
                <button
                    type="button"
                    class="rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50"
                    :disabled="deleteBusy"
                    @click="cancelDelete"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-destructive px-4 py-2 text-sm font-medium text-white transition hover:opacity-90 disabled:opacity-50"
                    :disabled="deleteBusy"
                    @click="confirmDelete"
                >
                    {{ deleteBusy ? 'Deleting…' : 'Delete' }}
                </button>
            </div>
        </div>
    </div>

    <StockModal v-model:show="stockModal.show" :type="stockModal.type" :items="items" />

    <EditTxnModal v-model:show="editModal.show" :txn="editModal.txn" :item-name="editModal.txn ? itemName(editModal.txn) : ''" />
</template>