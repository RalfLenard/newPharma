<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { Printer, Download, ChevronDown, Search, RotateCcw, Package, History } from '@lucide/vue'
import Pagination from '@/components/Pharmacy/Pagination.vue'
import SuccessMessage from '@/components/SuccessMessage.vue'

const props = defineProps({
    items: { type: Array, default: () => [] },
    transactions: { type: Array, default: () => [] },
    transfers: { type: Array, default: () => [] },
    labSettings: { type: Object, default: () => ({}) },
})

/* ---------- Date helpers (local time) ---------- */
function ymd(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function toDate(v) {
    if (!v) return null
    if (v instanceof Date) return new Date(v.getFullYear(), v.getMonth(), v.getDate())
    const m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})/)
    if (m) return new Date(+m[1], +m[2] - 1, +m[3])
    const d = new Date(v)
    return isNaN(d.getTime()) ? null : new Date(d.getFullYear(), d.getMonth(), d.getDate())
}

function fmtDate(d) {
    if (!d) return '—'
    return `${String(d.getMonth() + 1).padStart(2, '0')}/${String(d.getDate()).padStart(2, '0')}/${d.getFullYear()}`
}

function fmtMonthYear(d) {
    if (!d) return '—'
    return d.toLocaleString('en-US', { month: 'long', year: 'numeric' })
}

const fmtInt = (v) => Number(v || 0).toLocaleString('en-US')
const fmtMoney = (v) => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const pad = (n, len = 5) => String(n).padStart(len, '0')

/* Tidy up messy remarks such as: Transfer | 2026-08-04 | To: " | RHU III */
function cleanRemark(s) {
    if (!s) return ''
    return String(s)
        .replace(/\s*\|\s*To:\s*["'“”]*\s*(?=\|)/gi, ' ')
        .replace(/\s*\|\s*To:\s*["'“”]*\s*$/gi, '')
        .replace(/\s*\(Dispense #\d+\)\s*$/i, '')
        .replace(/\s{2,}/g, ' ')
        .trim()
}

/* ---------- Filters ---------- */
const today = new Date()
const dateFrom = ref(ymd(new Date(today.getFullYear(), 0, 1)))
const dateTo = ref(ymd(today))
const sec = ref('')
const fund = ref('')
const pickedIds = ref([]) // item ids ticked in "Items to print"
const includeArchived = ref(false)
const hideEmpty = ref(false)

const presets = [
    { key: 'month', label: 'This month' },
    { key: 'lastMonth', label: 'Last month' },
    { key: 'quarter', label: 'This quarter' },
    { key: 'year', label: 'Year to date' },
]

function applyPreset(key) {
    const y = today.getFullYear()
    const m = today.getMonth()
    if (key === 'month') {
        dateFrom.value = ymd(new Date(y, m, 1)); dateTo.value = ymd(new Date(y, m + 1, 0))
    } else if (key === 'lastMonth') {
        dateFrom.value = ymd(new Date(y, m - 1, 1)); dateTo.value = ymd(new Date(y, m, 0))
    } else if (key === 'quarter') {
        const q = Math.floor(m / 3) * 3
        dateFrom.value = ymd(new Date(y, q, 1)); dateTo.value = ymd(new Date(y, q + 3, 0))
    } else {
        dateFrom.value = ymd(new Date(y, 0, 1)); dateTo.value = ymd(today)
    }
}

const sections = computed(() => [...new Set(props.items.map((i) => i.sec).filter(Boolean))].sort())
const funds = computed(() => [...new Set(props.items.map((i) => i.fund).filter(Boolean))].sort())

const itemOptions = computed(() => props.items
    .filter((i) => includeArchived.value || !i.archived)
    .map((i) => ({
        value: String(i.id),
        label: [i.name, i.brand, i.lot ? `Lot ${i.lot}` : ''].filter(Boolean).join(' · '),
    }))
    .sort((a, b) => a.label.localeCompare(b.label)))

const rangeError = computed(() => {
    if (!dateFrom.value || !dateTo.value) return 'Choose both dates.'
    if (dateFrom.value > dateTo.value) return '"From" must be on or before "To".'
    return ''
})

/* ---------- "Items to print" dropdown with checkboxes ---------- */
const dropOpen = ref(false)
const dropSearch = ref('')
const dropRef = ref(null)

const visibleOptions = computed(() => {
    const q = dropSearch.value.trim().toLowerCase()
    return q ? itemOptions.value.filter((o) => o.label.toLowerCase().includes(q)) : itemOptions.value
})

const dropLabel = computed(() => {
    const n = pickedIds.value.length
    if (!n) return 'All items'
    if (n === 1) return itemOptions.value.find((o) => o.value === pickedIds.value[0])?.label || '1 item selected'
    return `${n} items selected`
})

function toggleItem(v) {
    pickedIds.value = pickedIds.value.includes(v)
        ? pickedIds.value.filter((x) => x !== v)
        : [...pickedIds.value, v]
}

function pickAllVisible() {
    pickedIds.value = [...new Set([...pickedIds.value, ...visibleOptions.value.map((o) => o.value)])]
}

function clearPicked() {
    pickedIds.value = []
}

function onDocClick(e) {
    if (dropOpen.value && dropRef.value && !dropRef.value.contains(e.target)) dropOpen.value = false
}

function clearScope() {
    sec.value = ''
    fund.value = ''
    pickedIds.value = []
    includeArchived.value = false
    hideEmpty.value = false
}

/* ---------- Stock card calculation ---------- */
const entityName = computed(() => props.labSettings?.name || 'Pharmacy Supplies Inventory')

/* Per item: by date, then Received (in) before Issued, then id */
const txnsByItem = computed(() => {
    const map = new Map()
    props.transactions.forEach((t) => {
        const k = Number(t.item_id)
        if (!map.has(k)) map.set(k, [])
        map.get(k).push(t)
    })
    return map
})

const transferByTxn = computed(() => {
    const map = new Map()
    props.transfers.forEach((tr) => {
        if (tr.transaction_id != null) map.set(Number(tr.transaction_id), tr)
    })
    return map
})

const TYPE_ORDER = { in: 0, adj: 1, out: 2 }

function buildCard(item, from, to) {
    const unitCost = Number(item.unit_cost) || 0
    const openingDate = toDate(item.date_received) || toDate(item.created_at) || toDate(today)
    const entries = []

    /* The quantity received when the batch was added (Beginning balance on the item) */
    const opening = Number(item.beginning_balance) || 0
    if (opening > 0) {
        entries.push({
            no: `BB-${openingDate.getFullYear()}-${pad(item.id)}`,
            type: 'Commodity Received',
            date: openingDate,
            order: -1, // always before other movements on the same day
            id: 0,
            received: opening,
            issued: 0,
            remark: 'Beginning balance (delivery)',
        })
    }

    ;(txnsByItem.value.get(Number(item.id)) || []).forEach((t) => {
        const date = toDate(t.date) || openingDate
        const qty = Number(t.qty) || 0
        const tr = transferByTxn.value.get(Number(t.id))
        const note = t.note || ''
        let type
        let remark

        if (tr) {
            type = 'Commodity Issued (Transfer)'
            const dest = tr.destination || '—'
            remark = `Transferred to ${dest}${tr.remarks ? ` — ${cleanRemark(tr.remarks)}` : ''}`
        } else if (t.type === 'in') {
            type = 'Commodity Received'
            remark = cleanRemark(note)
        } else if (t.type === 'adj') {
            type = 'Adjustment'
            remark = cleanRemark(note)
        } else if (/\(Dispense #\d+\)/.test(note)) {
            type = 'Commodity Issued (Dispensed)'
            remark = cleanRemark(note)
        } else if (note.startsWith('[WASTAGE/')) {
            type = 'Commodity Issued (Wastage)'
            remark = cleanRemark(note)
        } else {
            type = 'Commodity Issued'
            remark = cleanRemark(note)
        }

        entries.push({
            no: `TXN-${date.getFullYear()}-${pad(t.id)}`,
            type,
            date,
            order: TYPE_ORDER[t.type] ?? 2,
            id: Number(t.id),
            received: t.type === 'in' ? qty : 0,
            issued: t.type === 'in' ? 0 : qty, // "out" and "adj" both reduce stock
            remark,
        })
    })

    entries.sort((a, b) => a.date - b.date || a.order - b.order || a.id - b.id)

    /* Earliest date this item was received */
    const receivedDate = entries.find((e) => e.received > 0)?.date ?? null

    let balance = 0
    let received = 0
    let issued = 0
    let opened = 0 // balance on hand when the period starts
    const rows = []
    const fromT = from.getTime()
    const toT = to.getTime()

    entries.forEach((e) => {
        const t = e.date.getTime()
        if (t > toT) return
        balance += e.received - e.issued // the running balance counts everything before the period
        if (t < fromT) {
            opened = balance
            return // earlier rows are not printed
        }
        received += e.received
        issued += e.issued
        rows.push({ ...e, balance, value: balance * unitCost })
    })

    const description = item.name
        + (item.brand ? ` — ${item.brand}` : '')
        + (item.vol ? ` (${item.vol})` : '')

    return {
        item,
        sku: pad(item.id, 6),
        description,
        uom: item.unit || '—',
        unitCost,
        receivedDate,
        procurementMode: fmtMonthYear(receivedDate),
        rows,
        hasMovement: rows.length > 0,
        opened,
        received,
        issued,
        closing: balance,
        closingValue: balance * unitCost,
    }
}

const itemsInScope = computed(() => props.items
    .filter((i) => {
        if (!includeArchived.value && i.archived) return false
        if (sec.value && i.sec !== sec.value) return false
        if (fund.value && i.fund !== fund.value) return false
        if (pickedIds.value.length && !pickedIds.value.includes(String(i.id))) return false
        return true
    })
    .sort((a, b) => (a.sec || '').localeCompare(b.sec || '')
        || (a.name || '').localeCompare(b.name || '')
        || String(a.exp || '').localeCompare(String(b.exp || ''))
        || Number(a.id) - Number(b.id)))

const cards = computed(() => {
    if (rangeError.value) return []
    const from = toDate(dateFrom.value)
    const to = toDate(dateTo.value)
    const out = []
    itemsInScope.value.forEach((item) => {
        const c = buildCard(item, from, to)
        if (!c.hasMovement && Math.abs(c.closing) < 1e-9) return // nothing happened, nothing on hand
        if (hideEmpty.value && !c.hasMovement) return
        out.push(c)
    })
    return out
})

const totals = computed(() => cards.value.reduce((t, c) => ({
    received: t.received + c.received,
    issued: t.issued + c.issued,
    value: t.value + c.closingValue,
}), { received: 0, issued: 0, value: 0 }))

/* ---------- Pagination (screen only) ---------- */
const pageNo = ref(1)
const perPage = ref(10)
const printing = ref(false)

const visibleCards = computed(() => {
    if (printing.value) return cards.value
    const start = (pageNo.value - 1) * perPage.value
    return cards.value.slice(start, start + perPage.value)
})

watch([dateFrom, dateTo, sec, fund, pickedIds, includeArchived, hideEmpty, perPage], () => {
    pageNo.value = 1
})

watch(() => cards.value.length, (len) => {
    const max = Math.max(1, Math.ceil(len / perPage.value))
    if (pageNo.value > max) pageNo.value = max
})

/* ---------- Print (this tab only) ---------- */
async function printReport() {
    if (!cards.value.length) return
    printing.value = true
    await nextTick()
    window.print()
    printing.value = false
}

function onAfterPrint() {
    printing.value = false
}

onMounted(() => {
    window.addEventListener('afterprint', onAfterPrint)
    document.addEventListener('mousedown', onDocClick)
})

onUnmounted(() => {
    window.removeEventListener('afterprint', onAfterPrint)
    document.removeEventListener('mousedown', onDocClick)
})

/* ---------- CSV (opens in Excel) ---------- */
function csvCell(v) {
    const s = v === null || v === undefined ? '' : String(v)
    return /[",\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s
}

function downloadCsv() {
    if (!cards.value.length) return
    const header = [
        'Stock Keeping Unit', 'Item Description', 'UOM', 'Funding Source', 'Mode of Procurement',
        'Transaction No', 'Transaction Type', 'Transaction Date', 'Batch No', 'Expiry Date',
        'Category', 'Unit Cost', 'Received Qty', 'Issued Qty', 'Balance Qty', 'Remark',
    ]
    const lines = [header.map(csvCell).join(',')]
    cards.value.forEach((c) => {
        c.rows.forEach((r) => {
            lines.push([
                c.sku, c.description, c.uom, c.item.fund || '', c.procurementMode,
                r.no, r.type, fmtDate(r.date), c.item.lot || '', c.item.exp ? fmtDate(toDate(c.item.exp)) : '',
                c.item.sec || '', c.unitCost.toFixed(2), r.received, r.issued, r.balance, r.remark,
            ].map(csvCell).join(','))
        })
    })
    const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `stock-card_${dateFrom.value}_${dateTo.value}.csv`
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
}

const inputClass =
    'w-full rounded-lg border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
</script>

<template>
    <Head title="Stock card" />
    <SuccessMessage />

    <div class="flex w-full flex-col gap-6 p-4 md:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Stock card</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Received, issued and running balance for each batch, for the period you choose.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Link
                    href="/items"
                    class="inline-flex items-center gap-2 rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <Package class="size-4" />
                    Items
                </Link>
                <Link
                    href="/transactions"
                    class="inline-flex items-center gap-2 rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <History class="size-4" />
                    Transaction log
                </Link>
            </div>
        </div>

        <!-- Filters -->
        <div class="rounded-xl border border-border bg-card text-card-foreground shadow-sm">
            <!-- Period -->
            <div class="border-b border-border p-4">
                <h2 class="mb-3 text-sm font-semibold">Period</h2>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-44">
                        <label for="sc-from" class="mb-1.5 block text-sm font-medium">From</label>
                        <input id="sc-from" v-model="dateFrom" type="date" :class="inputClass" />
                    </div>
                    <div class="w-44">
                        <label for="sc-to" class="mb-1.5 block text-sm font-medium">To</label>
                        <input id="sc-to" v-model="dateTo" type="date" :class="inputClass" />
                    </div>
                    <div class="flex flex-wrap gap-2 pb-1">
                        <button
                            v-for="p in presets"
                            :key="p.key"
                            type="button"
                            class="rounded-full border border-input px-3 py-1 text-xs font-medium text-muted-foreground transition hover:border-primary hover:bg-primary/10 hover:text-primary"
                            @click="applyPreset(p.key)"
                        >
                            {{ p.label }}
                        </button>
                    </div>
                </div>
                <p v-if="rangeError" class="mt-2 text-sm text-destructive">{{ rangeError }}</p>
            </div>

            <!-- Items -->
            <div class="border-b border-border p-4">
                <h2 class="mb-3 text-sm font-semibold">Items</h2>
                <div class="grid gap-3 md:grid-cols-[1fr_1fr_2fr]">
                    <div>
                        <label for="sc-sec" class="mb-1.5 block text-sm font-medium">Category</label>
                        <select id="sc-sec" v-model="sec" :class="inputClass">
                            <option value="">All categories</option>
                            <option v-for="s in sections" :key="s" :value="s">{{ s }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="sc-fund" class="mb-1.5 block text-sm font-medium">Fund source</label>
                        <select id="sc-fund" v-model="fund" :class="inputClass">
                            <option value="">All fund sources</option>
                            <option v-for="f in funds" :key="f" :value="f">{{ f }}</option>
                        </select>
                    </div>
                    <div>
                        <span class="mb-1.5 block text-sm font-medium">Items to print</span>
                        <div ref="dropRef" class="relative">
                            <button
                                type="button"
                                :class="[inputClass, 'flex items-center justify-between gap-2 text-left hover:bg-muted/40']"
                                :aria-expanded="dropOpen"
                                @click="dropOpen = !dropOpen"
                            >
                                <span class="min-w-0 truncate">{{ dropLabel }}</span>
                                <ChevronDown class="size-4 shrink-0 text-muted-foreground" />
                            </button>

                            <div
                                v-if="dropOpen"
                                class="absolute left-0 top-full z-20 mt-1 w-full min-w-80 rounded-lg border border-border bg-popover p-2 text-popover-foreground shadow-lg"
                            >
                                <div class="relative">
                                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <input v-model="dropSearch" type="search" placeholder="Search items…" :class="[inputClass, 'pl-9']" />
                                </div>
                                <div class="mt-2 flex items-center gap-3 border-b border-border px-1 pb-2 text-xs">
                                    <button type="button" class="font-medium text-primary hover:underline" @click="pickAllVisible">
                                        Select all{{ dropSearch ? ' shown' : '' }}
                                    </button>
                                    <button
                                        type="button"
                                        class="font-medium text-primary hover:underline disabled:cursor-default disabled:opacity-40 disabled:no-underline"
                                        :disabled="!pickedIds.length"
                                        @click="clearPicked"
                                    >
                                        Clear
                                    </button>
                                    <span class="ml-auto text-muted-foreground">{{ pickedIds.length }} selected</span>
                                </div>
                                <div class="max-h-64 overflow-y-auto pt-1">
                                    <label
                                        v-for="o in visibleOptions"
                                        :key="o.value"
                                        class="flex cursor-pointer items-start gap-2.5 rounded-md px-2 py-1.5 text-sm hover:bg-muted"
                                    >
                                        <input
                                            type="checkbox"
                                            class="mt-0.5 size-4 shrink-0 accent-primary"
                                            :checked="pickedIds.includes(o.value)"
                                            @change="toggleItem(o.value)"
                                        />
                                        <span class="min-w-0 break-words">{{ o.label }}</span>
                                    </label>
                                    <p v-if="!visibleOptions.length" class="px-2 py-3 text-sm text-muted-foreground">No items found.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                    <label class="inline-flex cursor-pointer items-center gap-2">
                        <input v-model="hideEmpty" type="checkbox" class="size-4 accent-primary" />
                        Only items with movement in this period
                    </label>
                    <label class="inline-flex cursor-pointer items-center gap-2">
                        <input v-model="includeArchived" type="checkbox" class="size-4 accent-primary" />
                        Include archived items
                    </label>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 text-muted-foreground hover:text-foreground"
                        @click="clearScope"
                    >
                        <RotateCcw class="size-3.5" />
                        Reset items
                    </button>
                </div>
            </div>

            <!-- Summary + actions -->
            <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                <div class="text-sm">
                    <span class="font-semibold">{{ cards.length }}</span>
                    stock card{{ cards.length === 1 ? '' : 's' }}
                    <span class="text-muted-foreground">
                        · received {{ fmtInt(totals.received) }} · issued {{ fmtInt(totals.issued) }}
                        · closing value ₱{{ fmtMoney(totals.value) }}
                    </span>
                    <p class="mt-0.5 text-xs text-muted-foreground">Items with no movement and no stock on hand are left out.</p>
                </div>
                <div class="flex gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!cards.length"
                        @click="downloadCsv"
                    >
                        <Download class="size-4" />
                        Download CSV
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-sm transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!cards.length"
                        @click="printReport"
                    >
                        <Printer class="size-4" />
                        Print all ({{ cards.length }})
                    </button>
                </div>
            </div>
        </div>

        <!-- Report sheet (also what gets printed) -->
        <Teleport to="body" :disabled="!printing">
            <div class="sc-sheet" :class="{ 'pharm-print-root': printing }">
                <div class="report-head">
                    <img src="/images/doh-logo.png" alt="" onerror="this.style.display='none'" />
                    <div class="rh-title">Stock Card</div>
                    <div class="rh-range">From: {{ fmtDate(toDate(dateFrom)) }} To: {{ fmtDate(toDate(dateTo)) }}</div>
                    <div class="rh-entity">{{ entityName }}</div>
                </div>

                <div v-if="!visibleCards.length" class="sc-empty">
                    {{ rangeError || 'No items with stock movement or balance for this period and filters.' }}
                </div>

                <div v-for="c in visibleCards" :key="c.item.id" class="card">
                    <div class="card-head">
                        <div>
                            <div class="kv"><span class="k">Stock Keeping Unit:</span><span>{{ c.sku }}</span></div>
                            <div class="kv"><span class="k">Item Description:</span><span>{{ c.description }}</span></div>
                            <div class="kv"><span class="k">UOM:</span><span>{{ c.uom }}</span></div>
                        </div>
                        <div>
                            <div class="kv"><span class="k">Entity Name:</span><span>{{ entityName }}</span></div>
                            <div class="kv"><span class="k">Funding Source:</span><span>{{ c.item.fund || '—' }}</span></div>
                            <div class="kv"><span class="k">Mode of Procurement:</span><span>{{ c.procurementMode }}</span></div>
                        </div>
                    </div>

                    <div class="tbl-scroll">
                        <table>
                            <colgroup>
                                <col style="width:10%"><col style="width:13%"><col style="width:8%"><col style="width:8%">
                                <col style="width:8%"><col style="width:9%"><col style="width:7%"><col style="width:7%">
                                <col style="width:7%"><col style="width:7%"><col style="width:16%">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Transaction No</th>
                                    <th>Transaction Type</th>
                                    <th>Transaction Date</th>
                                    <th>Batch No</th>
                                    <th>Expiry Date</th>
                                    <th>Category</th>
                                    <th class="r">Unit Cost</th>
                                    <th class="r">Received Qty</th>
                                    <th class="r">Issued Qty</th>
                                    <th class="r">Balance Qty</th>
                                    <th>Remark</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="c.opened && c.rows.length" class="fwd">
                                    <td colspan="9">Balance at start of period</td>
                                    <td class="r">{{ fmtInt(c.opened) }}</td>
                                    <td></td>
                                </tr>
                                <tr v-for="(r, i) in c.rows" :key="i">
                                    <td class="nw">{{ r.no }}</td>
                                    <td>{{ r.type }}</td>
                                    <td class="nw">{{ fmtDate(r.date) }}</td>
                                    <td>{{ c.item.lot || '—' }}</td>
                                    <td class="nw">{{ fmtDate(toDate(c.item.exp)) }}</td>
                                    <td>{{ c.item.sec || '—' }}</td>
                                    <td class="r">{{ fmtMoney(c.unitCost) }}</td>
                                    <td class="r">{{ r.received ? fmtInt(r.received) : '' }}</td>
                                    <td class="r">{{ r.issued ? fmtInt(r.issued) : '' }}</td>
                                    <td class="r">{{ fmtInt(r.balance) }}</td>
                                    <td>{{ r.remark }}</td>
                                </tr>
                                <tr v-if="!c.rows.length" class="fwd">
                                    <td colspan="9">No movement in this period · balance on hand</td>
                                    <td class="r">{{ fmtInt(c.closing) }}</td>
                                    <td></td>
                                </tr>
                                <tr class="tot">
                                    <td colspan="7">Total for period</td>
                                    <td class="r">{{ fmtInt(c.received) }}</td>
                                    <td class="r">{{ fmtInt(c.issued) }}</td>
                                    <td class="r">{{ fmtInt(c.closing) }}</td>
                                    <td>Value: ₱{{ fmtMoney(c.closingValue) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </Teleport>

        <Pagination
            v-model:page="pageNo"
            v-model:perPage="perPage"
            :total="cards.length"
            :sizes="[10, 20, 50]"
            label="stock cards"
        />
    </div>
</template>

<style scoped>
/* Report sheet: fixed colours because it is teleported to <body> and printed */
.sc-sheet { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px 18px 8px; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 11px; line-height: 1.35; }

.report-head { text-align: center; padding-bottom: 10px; border-bottom: 1px solid #111; margin-bottom: 12px; }
.report-head img { height: 60px; width: auto; display: block; margin: 0 auto 6px; }
.rh-title { font-size: 13px; font-weight: 700; }
.rh-range { margin-top: 2px; }
.rh-entity { margin-top: 8px; font-size: 12px; font-weight: 700; text-transform: uppercase; }

.sc-empty { text-align: center; padding: 40px 0; color: #64748b; font-size: 13px; }

.card { margin-bottom: 18px; }
.card-head { display: grid; grid-template-columns: 1.6fr 1fr; gap: 4px 24px; padding: 2px 4px 8px; break-after: avoid; page-break-after: avoid; }
.kv { display: flex; gap: 4px; }
.k { font-weight: 700; white-space: nowrap; }

.tbl-scroll { overflow-x: auto; }
.card table { width: 100%; min-width: 1100px; border-collapse: collapse; table-layout: fixed; border: 1px solid #111; }
.card thead { display: table-header-group; }
.card tr { break-inside: avoid; page-break-inside: avoid; }
.card th, .card td { border: 1px solid #111; padding: 3px 5px; vertical-align: top; word-wrap: break-word; font-size: 10px; text-align: left; color: #111; }
.card th { font-weight: 700; background: #f1f5f9; }
.card .r { text-align: right; }
.card .nw { white-space: nowrap; }
.card tr.tot td { font-weight: 700; background: #f1f5f9; }
.card tr.fwd td { font-style: italic; color: #475569; }
</style>

<!-- Global print rules: show only the stock card sheet -->
<style>
@media print {
    @page { size: A4 landscape; margin: 10mm; }
    body > *:not(.pharm-print-root) { display: none !important; }
    .pharm-print-root { display: block !important; border: 0 !important; border-radius: 0 !important; padding: 0 !important; margin: 0 !important; }
    .pharm-print-root .tbl-scroll { overflow: visible !important; }
    .pharm-print-root table { min-width: 0 !important; }
    .pharm-print-root th, .pharm-print-root tr.tot td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>