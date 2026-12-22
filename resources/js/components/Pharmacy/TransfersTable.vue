<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import {
    Search, Printer, Pencil, Trash2, X, AlertCircle, CheckCircle2,
    ArrowRightLeft, History, ChevronLeft, ChevronRight,
} from '@lucide/vue'
import PrintTransferModal from '@/components/Pharmacy/modals/PrintTransferModal.vue'
import EditTransferModal from '@/components/Pharmacy/modals/EditTransferModal.vue'

const props = defineProps({
    transfers: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
})

const emit = defineEmits(['edit', 'delete', 'refresh'])

/* ---------- Tabs ---------- */
const activeTab = ref('transfers') // 'transfers' | 'history'

function switchTab(tab) {
    activeTab.value = tab
    if (tab === 'history' && !historyLoaded.value) {
        loadPrintHistory(1)
    }
}

/* ---------- Messages ---------- */
const successMessage = ref('')
const errorMessage = ref('')
let messageTimer = null

function showSuccess(msg) {
    errorMessage.value = ''
    successMessage.value = msg
    clearTimeout(messageTimer)
    messageTimer = setTimeout(() => (successMessage.value = ''), 4000)
}

function showError(msg) {
    successMessage.value = ''
    errorMessage.value = msg
}

/* ---------- Modals ---------- */
const showPrintModal = ref(false)
const showEditModal = ref(false)
const editingTransfer = ref(null)

/* ---------- Local copy of transfers for instant UI updates ---------- */
const localTransfers = ref([])

watch(
    () => props.transfers,
    (val) => {
        localTransfers.value = [...(val || [])]
    },
    { deep: true, immediate: true },
)

/* ---------- Transfers table ---------- */
const searchQuery = ref('')

const itemsById = computed(() => {
    const map = new Map()
    for (const i of props.items) map.set(Number(i.id), i)
    return map
})

const enrichedTransfers = computed(() =>
    (localTransfers.value || [])
        .map((t) => {
            const item = itemsById.value.get(Number(t.item_id))
            return {
                raw: t,
                id: t.id,
                item_id: t.item_id,
                date: t.date ?? null,
                created_at: t.created_at ?? null,
                qty: Number(t.qty ?? 0),
                destination: t.destination ?? '',
                remarks: t.remarks ?? '',
                item_name: item?.name ?? t.item_name ?? 'Unknown item',
                item_unit: item?.unit || 'pcs',
            }
        })
        .sort((a, b) => {
            const byDate = String(b.date ?? '').localeCompare(String(a.date ?? ''))
            if (byDate !== 0) return byDate
            return new Date(b.created_at || 0) - new Date(a.created_at || 0)
        }),
)

const filteredTransfers = computed(() => {
    const q = searchQuery.value.toLowerCase().trim()
    if (!q) return enrichedTransfers.value
    return enrichedTransfers.value.filter(
        (t) =>
            t.item_name.toLowerCase().includes(q) ||
            t.remarks.toLowerCase().includes(q) ||
            t.destination.toLowerCase().includes(q),
    )
})

/* ---------- Transfers pagination (client-side) ---------- */
const PER_PAGE_OPTIONS = [10, 20, 50, 100]
const tPage = ref(1)
const tPerPage = ref(20)

const tLastPage = computed(() =>
    Math.max(1, Math.ceil(filteredTransfers.value.length / tPerPage.value)),
)
const tFrom = computed(() =>
    filteredTransfers.value.length ? (tPage.value - 1) * tPerPage.value + 1 : 0,
)
const tTo = computed(() =>
    Math.min(tPage.value * tPerPage.value, filteredTransfers.value.length),
)

const pagedTransfers = computed(() => {
    const start = (tPage.value - 1) * tPerPage.value
    return filteredTransfers.value.slice(start, start + tPerPage.value)
})

watch([searchQuery, tPerPage], () => {
    tPage.value = 1
})

watch(tLastPage, (last) => {
    if (tPage.value > last) tPage.value = last
})

function goToTransfersPage(p) {
    if (p < 1 || p > tLastPage.value) return
    tPage.value = p
}

/* Page numbers with ellipses, e.g. 1 … 4 5 6 … 12 */
function pageList(current, last) {
    if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1)
    const pages = [1]
    const start = Math.max(2, current - 1)
    const end = Math.min(last - 1, current + 1)
    if (start > 2) pages.push('…')
    for (let p = start; p <= end; p++) pages.push(p)
    if (end < last - 1) pages.push('…')
    pages.push(last)
    return pages
}

/* ---------- Print history (server-side pagination) ---------- */
const printHistory = ref([])
const historyLoaded = ref(false)
const historyLoading = ref(false)
const historyError = ref('')
const historyPage = ref(1)
const historyLastPage = ref(1)
const historyTotal = ref(0)
const historyFrom = ref(0)
const historyTo = ref(0)
const reprintingId = ref(null)

async function loadPrintHistory(page = 1) {
    historyLoading.value = true
    historyError.value = ''
    try {
        const { data } = await axios.get('/transfers/print-history', {
            params: { page },
            headers: { Accept: 'application/json' },
        })
        printHistory.value = data.data || []
        historyPage.value = data.current_page || 1
        historyLastPage.value = data.last_page || 1
        historyTotal.value = data.total ?? printHistory.value.length
        historyFrom.value = data.from ?? 0
        historyTo.value = data.to ?? 0
        historyLoaded.value = true
    } catch (err) {
        historyError.value = err.response?.data?.message || 'Failed to load print history.'
    } finally {
        historyLoading.value = false
    }
}

function goToHistoryPage(p) {
    if (p < 1 || p > historyLastPage.value || p === historyPage.value) return
    loadPrintHistory(p)
}

async function reprint(record) {
    reprintingId.value = record.id
    // Open the tab inside the click so the browser doesn't block it
    const win = window.open('', '_blank')
    try {
        const response = await axios.get(`/transfers/print/${record.reference_id}`, {
            responseType: 'blob',
        })
        const blobUrl = window.URL.createObjectURL(
            new Blob([response.data], { type: 'application/pdf' }),
        )
        if (win) win.location.href = blobUrl
        else window.open(blobUrl, '_blank')
        setTimeout(() => window.URL.revokeObjectURL(blobUrl), 60_000)
    } catch {
        win?.close()
        showError('Failed to reprint. The original data for this reference may no longer be available.')
    } finally {
        reprintingId.value = null
    }
}

function handlePrinted(info) {
    showSuccess(`Report ${info?.reference_id ?? ''} generated.`)
    historyLoaded.value = false
    if (activeTab.value === 'history') loadPrintHistory(1)
}

/* ---------- Edit ---------- */
function onEdit(transfer) {
    editingTransfer.value = transfer.raw
    showEditModal.value = true
    emit('edit', transfer.raw)
}

function onUpdated(updatedRecord) {
    editingTransfer.value = null
    if (updatedRecord?.id) {
        const idx = localTransfers.value.findIndex((t) => t.id === updatedRecord.id)
        if (idx !== -1) {
            localTransfers.value[idx] = { ...localTransfers.value[idx], ...updatedRecord }
        }
    }
    showSuccess('Transfer updated successfully.')
    emit('refresh')
}

/* ---------- Delete (transfers + print history) ---------- */
const deleteTarget = ref(null) // { type: 'transfer' | 'history', record }
const deleteBusy = ref(false)

const deleteDialog = computed(() => {
    const target = deleteTarget.value
    if (!target) return { title: '', message: '' }
    if (target.type === 'transfer') {
        const t = target.record
        return {
            title: 'Delete this transfer?',
            message: `This removes the transfer of ${t.qty} ${t.item_unit} of ${t.item_name} and returns the quantity to stock. This cannot be undone.`,
        }
    }
    return {
        title: 'Delete this print record?',
        message: `This permanently removes reference "${target.record.reference_id}". You won't be able to reprint it afterward.`,
    }
})

function askDeleteTransfer(transfer) {
    deleteTarget.value = { type: 'transfer', record: transfer }
}

function askDeleteHistory(record) {
    deleteTarget.value = { type: 'history', record }
}

function cancelDelete() {
    if (deleteBusy.value) return
    deleteTarget.value = null
}

async function confirmDelete() {
    if (!deleteTarget.value) return
    deleteBusy.value = true

    try {
        if (deleteTarget.value.type === 'transfer') {
            const transfer = deleteTarget.value.record
            await axios.delete(`/transfers/${transfer.id}`)
            localTransfers.value = localTransfers.value.filter((t) => t.id !== transfer.id)
            emit('delete', transfer.raw)
            emit('refresh')
            showSuccess('Transfer deleted successfully.')
        } else {
            const record = deleteTarget.value.record
            await axios.delete(`/transfers/print-history/${record.id}`)
            const wasLastOnPage = printHistory.value.length === 1 && historyPage.value > 1
            await loadPrintHistory(wasLastOnPage ? historyPage.value - 1 : historyPage.value)
            showSuccess('Print record deleted successfully.')
        }
        deleteTarget.value = null
    } catch (err) {
        deleteTarget.value = null
        showError(err.response?.data?.message || 'Failed to delete. Please try again.')
    } finally {
        deleteBusy.value = false
    }
}

/* ---------- Esc closes the delete dialog ---------- */
function onKeydown(e) {
    if (e.key === 'Escape' && deleteTarget.value) cancelDelete()
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown)
    clearTimeout(messageTimer)
})

/* ---------- Formatting ---------- */
function formatDateOnly(value) {
    if (!value) return '—'
    const match = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/)
    if (!match) return String(value)
    const [, y, m, d] = match.map(Number)
    return new Date(y, m - 1, d).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    })
}

function formatDateTime(value) {
    if (!value) return '—'
    const d = new Date(value)
    if (isNaN(d.getTime())) return String(value)
    return (
        d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) +
        ' · ' +
        d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })
    )
}

const pageBtn =
    'inline-flex min-w-9 items-center justify-center rounded-md border px-3 py-1.5 transition disabled:cursor-not-allowed disabled:opacity-40'
</script>

<template>
    <div class="flex w-full flex-col gap-6 p-4 md:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Item transfers</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Stock sent out to other offices, with printable reports.
                </p>
            </div>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-sm transition hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                @click="showPrintModal = true"
            >
                <Printer class="size-4" />
                Print transfers
            </button>
        </div>

        <!-- Messages -->
        <div
            v-if="successMessage"
            class="flex items-center gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700 dark:text-emerald-400"
            role="status"
        >
            <CheckCircle2 class="size-4 shrink-0" />
            {{ successMessage }}
        </div>
        <div
            v-if="errorMessage"
            class="flex items-center gap-2 rounded-lg border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive"
            role="alert"
        >
            <AlertCircle class="size-4 shrink-0" />
            <span class="flex-1">{{ errorMessage }}</span>
            <button type="button" class="rounded p-1 hover:bg-destructive/10" aria-label="Dismiss" @click="errorMessage = ''">
                <X class="size-4" />
            </button>
        </div>

        <!-- Card -->
        <div class="overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm">
            <!-- Tabs -->
            <div class="flex gap-1 border-b border-border px-4" role="tablist">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'transfers'"
                    class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-medium transition"
                    :class="activeTab === 'transfers' ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'"
                    @click="switchTab('transfers')"
                >
                    <ArrowRightLeft class="size-4" />
                    Transfers
                    <span class="rounded-full bg-muted px-2 py-0.5 text-xs tabular-nums">{{ enrichedTransfers.length }}</span>
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === 'history'"
                    class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-3 text-sm font-medium transition"
                    :class="activeTab === 'history' ? 'border-primary text-foreground' : 'border-transparent text-muted-foreground hover:text-foreground'"
                    @click="switchTab('history')"
                >
                    <History class="size-4" />
                    Print history
                </button>
            </div>

            <!-- ================= Transfers tab ================= -->
            <template v-if="activeTab === 'transfers'">
                <!-- Toolbar -->
                <div class="flex flex-wrap items-center gap-3 border-b border-border p-4">
                    <div class="relative w-full sm:max-w-xs">
                        <label for="transfer-search" class="sr-only">Search transfers</label>
                        <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <input
                            id="transfer-search"
                            v-model="searchQuery"
                            type="search"
                            placeholder="Search item, destination or remarks"
                            class="w-full rounded-lg border border-input bg-background py-2 pl-9 pr-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        />
                    </div>

                    <button
                        v-if="searchQuery"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-2 py-2 text-sm text-muted-foreground hover:text-foreground"
                        @click="searchQuery = ''"
                    >
                        <X class="size-4" />
                        Clear
                    </button>

                    <p class="ml-auto text-sm text-muted-foreground">
                        {{ filteredTransfers.length }} {{ filteredTransfers.length === 1 ? 'transfer' : 'transfers' }}
                    </p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[800px] text-sm">
                        <thead>
                            <tr class="border-b border-border bg-muted/40 text-left text-muted-foreground">
                                <th scope="col" class="px-4 py-3 font-medium">Date</th>
                                <th scope="col" class="px-4 py-3 font-medium">Item</th>
                                <th scope="col" class="px-4 py-3 text-right font-medium">Qty</th>
                                <th scope="col" class="px-4 py-3 font-medium">Destination</th>
                                <th scope="col" class="px-4 py-3 font-medium">Remarks</th>
                                <th scope="col" class="px-4 py-3 text-right font-medium">
                                    <span class="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="t in pagedTransfers" :key="t.id" class="transition-colors hover:bg-muted/40">
                                <td class="whitespace-nowrap px-4 py-3">
                                    <p>{{ formatDateOnly(t.date || t.created_at) }}</p>
                                    <p v-if="t.created_at" class="text-xs text-muted-foreground">
                                        Logged {{ formatDateTime(t.created_at) }}
                                    </p>
                                </td>
                                <td class="max-w-xs px-4 py-3 font-medium">{{ t.item_name }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums">
                                    {{ t.qty }}
                                    <span class="text-xs font-normal text-muted-foreground">{{ t.item_unit }}</span>
                                </td>
                                <td class="px-4 py-3 text-muted-foreground">{{ t.destination || '—' }}</td>
                                <td class="px-4 py-3">
                                    <span
                                        v-if="t.remarks"
                                        class="inline-flex rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
                                    >
                                        {{ t.remarks }}
                                    </span>
                                    <span v-else class="text-muted-foreground">—</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex justify-end gap-1">
                                        <button
                                            type="button"
                                            class="rounded-md p-2 text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            aria-label="Edit transfer"
                                            title="Edit"
                                            @click="onEdit(t)"
                                        >
                                            <Pencil class="size-4" />
                                        </button>
                                        <button
                                            type="button"
                                            class="rounded-md p-2 text-muted-foreground transition hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            aria-label="Delete transfer"
                                            title="Delete"
                                            @click="askDeleteTransfer(t)"
                                        >
                                            <Trash2 class="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!pagedTransfers.length">
                                <td colspan="6" class="px-4 py-16 text-center">
                                    <p class="font-medium">{{ searchQuery ? 'No matches' : 'No transfers yet' }}</p>
                                    <p class="mt-1 text-sm text-muted-foreground">
                                        {{ searchQuery ? 'Try a different search or clear it.' : 'Transfers you make from the Items page will appear here.' }}
                                    </p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Transfers pagination -->
                <nav
                    v-if="filteredTransfers.length"
                    class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4 text-sm"
                    aria-label="Transfers pagination"
                >
                    <div class="flex flex-wrap items-center gap-3 text-muted-foreground">
                        <span>Showing {{ tFrom }}–{{ tTo }} of {{ filteredTransfers.length }}</span>
                        <label class="flex items-center gap-2">
                            <span>Rows</span>
                            <select
                                v-model.number="tPerPage"
                                class="rounded-md border border-input bg-background px-2 py-1 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <option v-for="n in PER_PAGE_OPTIONS" :key="n" :value="n">{{ n }}</option>
                            </select>
                        </label>
                    </div>

                    <div v-if="tLastPage > 1" class="flex flex-wrap gap-1">
                        <button
                            type="button"
                            :class="[pageBtn, 'border-input hover:bg-muted']"
                            :disabled="tPage === 1"
                            aria-label="Previous page"
                            @click="goToTransfersPage(tPage - 1)"
                        >
                            <ChevronLeft class="size-4" />
                        </button>
                        <template v-for="(p, i) in pageList(tPage, tLastPage)" :key="`t-${i}-${p}`">
                            <span v-if="p === '…'" class="px-2 py-1.5 text-muted-foreground">…</span>
                            <button
                                v-else
                                type="button"
                                :class="[pageBtn, p === tPage ? 'border-primary bg-primary text-primary-foreground' : 'border-input hover:bg-muted']"
                                :aria-current="p === tPage ? 'page' : undefined"
                                @click="goToTransfersPage(p)"
                            >
                                {{ p }}
                            </button>
                        </template>
                        <button
                            type="button"
                            :class="[pageBtn, 'border-input hover:bg-muted']"
                            :disabled="tPage === tLastPage"
                            aria-label="Next page"
                            @click="goToTransfersPage(tPage + 1)"
                        >
                            <ChevronRight class="size-4" />
                        </button>
                    </div>
                </nav>
            </template>

            <!-- ================= Print history tab ================= -->
            <template v-else>
                <div v-if="historyLoading && !printHistory.length" class="px-4 py-16 text-center text-sm text-muted-foreground">
                    Loading print history…
                </div>

                <div v-else-if="historyError" class="px-4 py-16 text-center">
                    <p class="font-medium text-destructive">{{ historyError }}</p>
                    <button
                        type="button"
                        class="mt-4 inline-flex items-center gap-2 rounded-lg border border-input px-3 py-1.5 text-sm font-medium hover:bg-muted"
                        @click="loadPrintHistory(historyPage)"
                    >
                        Try again
                    </button>
                </div>

                <template v-else>
                    <div class="overflow-x-auto transition-opacity" :class="{ 'pointer-events-none opacity-60': historyLoading }">
                        <table class="w-full min-w-[800px] text-sm">
                            <thead>
                                <tr class="border-b border-border bg-muted/40 text-left text-muted-foreground">
                                    <th scope="col" class="px-4 py-3 font-medium">Reference #</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Period</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Destination</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Prepared by</th>
                                    <th scope="col" class="px-4 py-3 font-medium">Printed at</th>
                                    <th scope="col" class="px-4 py-3 text-right font-medium">
                                        <span class="sr-only">Actions</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr v-for="record in printHistory" :key="record.id" class="transition-colors hover:bg-muted/40">
                                    <td class="px-4 py-3 font-mono text-xs font-semibold">{{ record.reference_id }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">
                                        {{ formatDateOnly(record.date_from) }} – {{ formatDateOnly(record.date_to) }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="inline-flex rounded-full bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary">
                                            {{ record.remarks || 'All' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-medium">{{ record.prepared_by }}</p>
                                        <p v-if="record.prepared_by_position" class="text-xs text-muted-foreground">
                                            {{ record.prepared_by_position }}
                                        </p>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">
                                        {{ formatDateTime(record.printed_at) }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex justify-end gap-1">
                                            <button
                                                type="button"
                                                class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-medium text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50"
                                                :disabled="reprintingId === record.id"
                                                title="Reprint this report"
                                                @click="reprint(record)"
                                            >
                                                <Printer class="size-4" />
                                                {{ reprintingId === record.id ? 'Preparing…' : 'Reprint' }}
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-md p-2 text-muted-foreground transition hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                aria-label="Delete print record"
                                                title="Delete"
                                                @click="askDeleteHistory(record)"
                                            >
                                                <Trash2 class="size-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="!printHistory.length">
                                    <td colspan="6" class="px-4 py-16 text-center">
                                        <p class="font-medium">No prints yet</p>
                                        <p class="mt-1 text-sm text-muted-foreground">
                                            Reports made with "Print transfers" will appear here for reprinting.
                                        </p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- History pagination -->
                    <nav
                        v-if="historyTotal > 0"
                        class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4 text-sm"
                        aria-label="Print history pagination"
                    >
                        <p class="text-muted-foreground">
                            Showing {{ historyFrom }}–{{ historyTo }} of {{ historyTotal }}
                        </p>

                        <div v-if="historyLastPage > 1" class="flex flex-wrap gap-1">
                            <button
                                type="button"
                                :class="[pageBtn, 'border-input hover:bg-muted']"
                                :disabled="historyPage === 1 || historyLoading"
                                aria-label="Previous page"
                                @click="goToHistoryPage(historyPage - 1)"
                            >
                                <ChevronLeft class="size-4" />
                            </button>
                            <template v-for="(p, i) in pageList(historyPage, historyLastPage)" :key="`h-${i}-${p}`">
                                <span v-if="p === '…'" class="px-2 py-1.5 text-muted-foreground">…</span>
                                <button
                                    v-else
                                    type="button"
                                    :class="[pageBtn, p === historyPage ? 'border-primary bg-primary text-primary-foreground' : 'border-input hover:bg-muted']"
                                    :disabled="historyLoading"
                                    :aria-current="p === historyPage ? 'page' : undefined"
                                    @click="goToHistoryPage(p)"
                                >
                                    {{ p }}
                                </button>
                            </template>
                            <button
                                type="button"
                                :class="[pageBtn, 'border-input hover:bg-muted']"
                                :disabled="historyPage === historyLastPage || historyLoading"
                                aria-label="Next page"
                                @click="goToHistoryPage(historyPage + 1)"
                            >
                                <ChevronRight class="size-4" />
                            </button>
                        </div>
                    </nav>
                </template>
            </template>
        </div>
    </div>

    <!-- Delete confirm dialog -->
    <div
        v-if="deleteTarget"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
        @click.self="cancelDelete"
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
            <h2 id="delete-title" class="mt-4 text-lg font-semibold">{{ deleteDialog.title }}</h2>
            <p class="mt-1 text-sm text-muted-foreground">{{ deleteDialog.message }}</p>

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

    <PrintTransferModal v-model:show="showPrintModal" @printed="handlePrinted" />

    <EditTransferModal
        v-model:show="showEditModal"
        :transfer="editingTransfer"
        :items="items"
        @updated="onUpdated"
    />
</template>