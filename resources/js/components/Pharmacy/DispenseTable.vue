<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import {
    Search, Plus, Printer, Pencil, Trash2, X, FileText, Download,
    CheckCircle2, AlertCircle,
} from '@lucide/vue'
import DispenseModal from '@/components/Pharmacy/modals/Dispensemodal.vue'
import Pagination from '@/components/Pharmacy/Pagination.vue'

const props = defineProps({
    dispenses: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
    labSettings: { type: Object, default: () => ({}) },
})

// Plain URLs, so this page doesn't depend on Ziggy or Wayfinder
const BASE_URL = '/dispenses'

const page = usePage()
const flash = computed(() => page.props.flash ?? {})

/* ---------- Add / Edit modal ---------- */
const showModal = ref(false)
const editing = ref(null)

function openNew() {
    editing.value = null
    showModal.value = true
}

function openEdit(d) {
    editing.value = d
    showModal.value = true
}

/* ---------- Filters ---------- */
const q = ref('')
const fPhil = ref('')
const fMonth = ref('')
const fItem = ref('')

function ageOf(dob) {
    if (!dob) return '—'
    const d = new Date(dob)
    const n = new Date()
    let a = n.getFullYear() - d.getFullYear()
    const m = n.getMonth() - d.getMonth()
    if (m < 0 || (m === 0 && n.getDate() < d.getDate())) a--
    return a
}

function fmtDate(v) {
    if (!v) return '—'
    return new Date(v).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' })
}

function monthKeyOf(v) {
    const dt = new Date(v)
    return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}`
}

const months = computed(() => {
    const map = new Map()
    props.dispenses.forEach((d) => {
        const key = monthKeyOf(d.created_at)
        if (!map.has(key)) {
            map.set(key, new Date(d.created_at).toLocaleDateString(undefined, { month: 'long', year: 'numeric' }))
        }
    })
    return [...map.entries()]
        .sort((a, b) => b[0].localeCompare(a[0]))
        .map(([value, label]) => ({ value, label }))
})

/* Items that appear in dispense records, for the filter dropdown */
const itemOptions = computed(() => {
    const map = new Map()
    props.dispenses.forEach((d) => {
        ;(d.dispense_items || []).forEach((l) => {
            const key = String(l.item_id)
            if (!map.has(key)) map.set(key, { value: key, label: l.item?.name || 'Deleted item', count: 0 })
            map.get(key).count++
        })
    })
    return [...map.values()].sort((a, b) => a.label.localeCompare(b.label))
})

const hasFilters = computed(() => !!(q.value || fPhil.value || fMonth.value || fItem.value))

function clearFilters() {
    q.value = ''
    fPhil.value = ''
    fMonth.value = ''
    fItem.value = ''
}

const rows = computed(() => {
    const s = q.value.trim().toLowerCase()
    return props.dispenses
        .filter((d) => {
            const mQ = !s
                || d.full_name?.toLowerCase().includes(s)
                || (d.brgy || '').toLowerCase().includes(s)
                || (d.dispense_by || '').toLowerCase().includes(s)
                || (d.received_by || '').toLowerCase().includes(s)
                || (d.philhealth_number || '').includes(s)
                || (d.reference_no || '').toLowerCase().includes(s)
                || (d.dispense_items || []).some((l) => (l.item?.name || '').toLowerCase().includes(s))
            const mP = fPhil.value === '' || (fPhil.value === '1') === !!d.has_philhealth
            const mM = !fMonth.value || monthKeyOf(d.created_at) === fMonth.value
            const mI = !fItem.value || (d.dispense_items || []).some((l) => String(l.item_id) === fItem.value)
            return mQ && mP && mM && mI
        })
        .sort((a, b) => new Date(b.created_at) - new Date(a.created_at))
})

/* ---------- Pagination (works together with search + filters) ---------- */
const pageNo = ref(1)
const perPage = ref(20)

const pagedRows = computed(() => {
    const start = (pageNo.value - 1) * perPage.value
    return rows.value.slice(start, start + perPage.value)
})

watch([q, fPhil, fMonth, fItem, perPage], () => {
    pageNo.value = 1
})

watch(() => rows.value.length, (len) => {
    const max = Math.max(1, Math.ceil(len / perPage.value))
    if (pageNo.value > max) pageNo.value = max
})

/* ---------- Stats (use ALL matching rows, not just this page) ---------- */
const totalQty = computed(() => rows.value.reduce((sum, d) => {
    if (!fItem.value) return sum + (Number(d.qty) || 0)
    return sum + (d.dispense_items || [])
        .filter((l) => String(l.item_id) === fItem.value)
        .reduce((x, l) => x + (Number(l.qty) || 0), 0)
}, 0))
const withPhil = computed(() => rows.value.filter((r) => r.has_philhealth).length)
const withoutPhil = computed(() => rows.value.length - withPhil.value)

/* ---------- Print slip (Blade view in a new tab) ---------- */
function printSlip(d) {
    window.open(`${BASE_URL}/${d.id}/print`, '_blank')
}

/* ---------- Item report ---------- */
const reportOpen = ref(false)
const rItem = ref('')
const rFrom = ref('')
const rTo = ref('')
const rPage = ref(1)
const rPerPage = ref(20)
const reportPrinting = ref(false)

const todayD = new Date()

function ymd(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function fmtMDY(v) {
    if (!v) return '—'
    const d = v instanceof Date ? v : new Date(v)
    if (isNaN(d.getTime())) return '—'
    return `${String(d.getMonth() + 1).padStart(2, '0')}/${String(d.getDate()).padStart(2, '0')}/${d.getFullYear()}`
}

function ymdToDate(str) {
    const [y, m, d] = str.split('-').map(Number)
    return new Date(y, m - 1, d)
}

const rangeChips = [
    { key: 'month', label: 'This month' },
    { key: 'lastMonth', label: 'Last month' },
    { key: 'quarter', label: 'This quarter' },
    { key: 'year', label: 'Year to date' },
    { key: 'all', label: 'All dates' },
]

function applyRange(key) {
    const y = todayD.getFullYear()
    const m = todayD.getMonth()
    if (key === 'month') {
        rFrom.value = ymd(new Date(y, m, 1)); rTo.value = ymd(new Date(y, m + 1, 0))
    } else if (key === 'lastMonth') {
        rFrom.value = ymd(new Date(y, m - 1, 1)); rTo.value = ymd(new Date(y, m, 0))
    } else if (key === 'quarter') {
        const qs = Math.floor(m / 3) * 3
        rFrom.value = ymd(new Date(y, qs, 1)); rTo.value = ymd(new Date(y, qs + 3, 0))
    } else if (key === 'year') {
        rFrom.value = ymd(new Date(y, 0, 1)); rTo.value = ymd(todayD)
    } else {
        rFrom.value = ''; rTo.value = ''
    }
}

function toggleReport() {
    reportOpen.value = !reportOpen.value
    if (!reportOpen.value) return
    if (fItem.value) rItem.value = fItem.value // start from the item picked in the toolbar
    if (fMonth.value) {
        const [y, m] = fMonth.value.split('-').map(Number)
        rFrom.value = ymd(new Date(y, m - 1, 1))
        rTo.value = ymd(new Date(y, m, 0))
    } else if (!rFrom.value && !rTo.value) {
        applyRange('month')
    }
}

const rangeError = computed(() => (
    rFrom.value && rTo.value && rFrom.value > rTo.value ? '"From" must be on or before "To".' : ''
))

const reportItem = computed(() => {
    if (!rItem.value) return null
    const found = props.items.find((i) => String(i.id) === rItem.value)
    const opt = itemOptions.value.find((o) => o.value === rItem.value)
    return {
        name: found?.name || opt?.label || 'Item',
        brand: found?.brand || '',
        lot: found?.lot || '',
        vol: found?.vol || '',
        unit: found?.unit || '',
    }
})

const reportRows = computed(() => {
    if (!rItem.value || rangeError.value) return []
    const out = []
    props.dispenses.forEach((d) => {
        const lines = (d.dispense_items || []).filter((l) => String(l.item_id) === rItem.value)
        if (!lines.length) return
        const dt = new Date(d.created_at)
        const key = ymd(dt)
        if (rFrom.value && key < rFrom.value) return
        if (rTo.value && key > rTo.value) return
        out.push({ d, date: dt, qty: lines.reduce((sum, l) => sum + (Number(l.qty) || 0), 0) })
    })
    return out.sort((a, b) => a.date - b.date || a.d.id - b.d.id)
})

const reportTotalQty = computed(() => reportRows.value.reduce((sum, r) => sum + r.qty, 0))

const reportPeriod = computed(() => {
    if (!rFrom.value && !rTo.value) return 'All dates'
    const f = rFrom.value ? fmtMDY(ymdToDate(rFrom.value)) : 'Beginning'
    const t = rTo.value ? fmtMDY(ymdToDate(rTo.value)) : 'Present'
    return `From: ${f}  To: ${t}`
})

const visibleReportRows = computed(() => {
    if (reportPrinting.value) return reportRows.value
    const start = (rPage.value - 1) * rPerPage.value
    return reportRows.value.slice(start, start + rPerPage.value)
})

watch([rItem, rFrom, rTo, rPerPage], () => {
    rPage.value = 1
})

watch(() => reportRows.value.length, (len) => {
    const max = Math.max(1, Math.ceil(len / rPerPage.value))
    if (rPage.value > max) rPage.value = max
})

/* While printing, the report sheet is teleported to <body>; the global print CSS
   at the bottom of this file hides everything else. */
async function printReport() {
    if (!reportRows.value.length) return
    reportPrinting.value = true
    await nextTick()
    window.print()
    reportPrinting.value = false
}

function onAfterPrint() {
    reportPrinting.value = false
}

function csvCell(v) {
    const s = v === null || v === undefined ? '' : String(v)
    return /[",\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s
}

function downloadReportCsv() {
    if (!reportRows.value.length) return
    const header = ['No.', 'Date', 'Ref No.', 'Patient', 'Brgy', 'Age', 'Sex', 'PhilHealth', 'PhilHealth No.', 'Qty', 'Received By', 'Relationship', 'Dispensed By']
    const lines = [header.map(csvCell).join(',')]
    reportRows.value.forEach((r, i) => {
        const d = r.d
        lines.push([
            i + 1, fmtMDY(r.date), d.reference_no || '', d.full_name, d.brgy || '', ageOf(d.date_of_birth), d.sex || '',
            d.has_philhealth ? 'Yes' : 'No', d.philhealth_number || '', r.qty, d.received_by || '', d.receiver_relationship || '', d.dispense_by || '',
        ].map(csvCell).join(','))
    })
    const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `item-report_${(reportItem.value?.name || 'item').replace(/[^\w-]+/g, '_')}_${rFrom.value || 'start'}_${rTo.value || 'now'}.csv`
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 5000)
}

/* ---------- Delete ---------- */
const deleting = ref(null)
const deleteBusy = ref(false)

function askDelete(d) {
    deleting.value = d
}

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

/* ---------- Esc closes the delete dialog / report ---------- */
function onKeydown(e) {
    if (e.key !== 'Escape' || showModal.value) return
    if (deleting.value) cancelDelete()
}

onMounted(() => {
    window.addEventListener('afterprint', onAfterPrint)
    window.addEventListener('keydown', onKeydown)
})

onUnmounted(() => {
    window.removeEventListener('afterprint', onAfterPrint)
    window.removeEventListener('keydown', onKeydown)
})

const selectClass =
    'rounded-lg border border-input bg-background px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
const inputClass =
    'w-full rounded-lg border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
</script>

<template>
    <div class="flex w-full flex-col gap-6 p-4 md:p-6">
        <!-- Header -->
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Dispensing</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Items given to patients, with printable slips and item reports.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    :class="reportOpen ? 'border-primary bg-primary/10 text-primary' : 'border-input hover:bg-muted'"
                    @click="toggleReport"
                >
                    <FileText class="size-4" />
                    Item report
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground shadow-sm transition hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-background"
                    @click="openNew"
                >
                    <Plus class="size-4" />
                    New dispense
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

        <!-- Stats -->
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl border border-border bg-card p-4 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Records</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-primary">{{ rows.length }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                    {{ fItem ? 'Qty of selected item' : 'Total qty dispensed' }}
                </p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-amber-600 dark:text-amber-400">{{ totalQty }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">With PhilHealth</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">{{ withPhil }}</p>
            </div>
            <div class="rounded-xl border border-border bg-card p-4 shadow-sm">
                <p class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Without PhilHealth</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-destructive">{{ withoutPhil }}</p>
            </div>
        </div>

        <!-- Item report -->
        <div v-if="reportOpen" class="flex flex-col gap-4">
            <div class="overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-border p-4">
                    <div>
                        <h2 class="font-semibold">Item report</h2>
                        <p class="mt-0.5 text-sm text-muted-foreground">Who received an item, within the dates you choose.</p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        aria-label="Close report"
                        @click="reportOpen = false"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <div class="grid gap-4 p-4 sm:grid-cols-[2fr_1fr_1fr]">
                    <div>
                        <label for="r-item" class="mb-1.5 block text-sm font-medium">Item</label>
                        <select id="r-item" v-model="rItem" :class="inputClass">
                            <option value="">Select an item…</option>
                            <option v-for="i in itemOptions" :key="i.value" :value="i.value">{{ i.label }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="r-from" class="mb-1.5 block text-sm font-medium">From</label>
                        <input id="r-from" v-model="rFrom" type="date" :class="inputClass" />
                    </div>
                    <div>
                        <label for="r-to" class="mb-1.5 block text-sm font-medium">To</label>
                        <input id="r-to" v-model="rTo" type="date" :class="inputClass" />
                    </div>
                    <div class="flex flex-wrap gap-2 sm:col-span-3">
                        <button
                            v-for="c in rangeChips"
                            :key="c.key"
                            type="button"
                            class="rounded-full border border-input px-3 py-1 text-xs font-medium text-muted-foreground transition hover:border-primary hover:bg-primary/10 hover:text-primary"
                            @click="applyRange(c.key)"
                        >
                            {{ c.label }}
                        </button>
                    </div>
                    <p v-if="rangeError" class="text-sm text-destructive sm:col-span-3">{{ rangeError }}</p>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border p-4">
                    <p class="text-sm text-muted-foreground">
                        <template v-if="rItem">
                            <span class="font-semibold text-foreground">{{ reportRows.length }}</span>
                            record{{ reportRows.length === 1 ? '' : 's' }} · total qty
                            <span class="font-semibold text-foreground">{{ reportTotalQty }}</span>
                            {{ reportItem?.unit }}
                        </template>
                        <template v-else>Select an item to build the report.</template>
                    </p>
                    <div class="flex gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!reportRows.length"
                            @click="downloadReportCsv"
                        >
                            <Download class="size-4" />
                            Download CSV
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!reportRows.length"
                            @click="printReport"
                        >
                            <Printer class="size-4" />
                            Print all ({{ reportRows.length }})
                        </button>
                    </div>
                </div>
            </div>

            <!-- Report sheet (also what gets printed) -->
            <Teleport to="body" :disabled="!reportPrinting">
                <div class="rp-sheet" :class="{ 'pharm-print-root': reportPrinting }">
                    <div class="rp-sheet-head">
                        <div class="rp-title">Item Dispensing Report</div>
                        <div v-if="reportItem" class="rp-item">{{ reportItem.name }}</div>
                        <div v-if="reportItem" class="rp-meta">
                            {{ [reportItem.brand, reportItem.vol, reportItem.lot ? `Lot ${reportItem.lot}` : ''].filter(Boolean).join(' · ') }}
                        </div>
                        <div class="rp-meta">{{ reportPeriod }}</div>
                        <div class="rp-entity">{{ labSettings?.name || 'Pharmacy Supplies Inventory' }}</div>
                    </div>

                    <div v-if="!reportRows.length" class="rp-empty">
                        {{ !rItem ? 'Select an item to see who received it.' : (rangeError || 'No one received this item in the selected dates.') }}
                    </div>

                    <div v-else class="rp-scroll">
                        <table>
                            <colgroup>
                                <col style="width:4%"><col style="width:8%"><col style="width:10%"><col style="width:16%">
                                <col style="width:8%"><col style="width:4%"><col style="width:4%"><col style="width:10%">
                                <col style="width:6%"><col style="width:12%"><col style="width:8%"><col style="width:10%">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>No.</th><th>Date</th><th>Ref No.</th><th>Patient</th><th>Brgy</th>
                                    <th>Age</th><th>Sex</th><th>PhilHealth</th><th class="r">Qty</th>
                                    <th>Received By</th><th>Relationship</th><th>Dispensed By</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(r, i) in visibleReportRows" :key="r.d.id">
                                    <td>{{ (reportPrinting ? 0 : (rPage - 1) * rPerPage) + i + 1 }}</td>
                                    <td class="nw">{{ fmtMDY(r.date) }}</td>
                                    <td class="nw">{{ r.d.reference_no || '—' }}</td>
                                    <td>{{ r.d.full_name }}</td>
                                    <td>{{ r.d.brgy || '—' }}</td>
                                    <td>{{ ageOf(r.d.date_of_birth) }}</td>
                                    <td>{{ r.d.sex || '—' }}</td>
                                    <td>{{ r.d.has_philhealth ? (r.d.philhealth_number || 'Yes') : 'No' }}</td>
                                    <td class="r">{{ r.qty }}</td>
                                    <td>{{ r.d.received_by || '—' }}</td>
                                    <td>{{ r.d.receiver_relationship || '—' }}</td>
                                    <td>{{ r.d.dispense_by || '—' }}</td>
                                </tr>
                                <tr v-if="reportPrinting || rPage * rPerPage >= reportRows.length" class="tot">
                                    <td colspan="8">Total ({{ reportRows.length }} record{{ reportRows.length === 1 ? '' : 's' }})</td>
                                    <td class="r">{{ reportTotalQty }}</td>
                                    <td colspan="3">{{ reportItem?.unit }}</td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="rp-sign">
                            <div><span class="line-sig"></span>Prepared by</div>
                            <div><span class="line-sig"></span>Noted by</div>
                        </div>
                    </div>
                </div>
            </Teleport>

            <Pagination
                v-model:page="rPage"
                v-model:perPage="rPerPage"
                :total="reportRows.length"
                label="records"
            />
        </div>

        <!-- Table card -->
        <div class="overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-sm">
            <!-- Toolbar -->
            <div class="flex flex-wrap items-center gap-3 border-b border-border p-4">
                <div class="relative w-full sm:max-w-xs">
                    <label for="dispense-search" class="sr-only">Search dispense records</label>
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <input
                        id="dispense-search"
                        v-model="q"
                        type="search"
                        placeholder="Search patient, brgy, item, staff"
                        class="w-full rounded-lg border border-input bg-background py-2 pl-9 pr-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    />
                </div>

                <label class="sr-only" for="filter-phil">PhilHealth</label>
                <select id="filter-phil" v-model="fPhil" :class="selectClass">
                    <option value="">All PhilHealth</option>
                    <option value="1">With PhilHealth</option>
                    <option value="0">Without PhilHealth</option>
                </select>

                <label class="sr-only" for="filter-month">Month</label>
                <select id="filter-month" v-model="fMonth" :class="selectClass">
                    <option value="">All months</option>
                    <option v-for="m in months" :key="m.value" :value="m.value">{{ m.label }}</option>
                </select>

                <label class="sr-only" for="filter-item">Item</label>
                <select id="filter-item" v-model="fItem" :class="[selectClass, 'max-w-60']">
                    <option value="">All items</option>
                    <option v-for="i in itemOptions" :key="i.value" :value="i.value">{{ i.label }} ({{ i.count }})</option>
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
                    {{ rows.length }} {{ rows.length === 1 ? 'record' : 'records' }}
                </p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[1200px] text-sm">
                    <thead>
                        <tr class="border-b border-border bg-muted/40 text-left text-muted-foreground">
                            <th scope="col" class="px-4 py-3 font-medium">Ref No.</th>
                            <th scope="col" class="px-4 py-3 font-medium">Date</th>
                            <th scope="col" class="px-4 py-3 font-medium">Patient</th>
                            <th scope="col" class="px-4 py-3 font-medium">PhilHealth</th>
                            <th scope="col" class="px-4 py-3 font-medium">Items</th>
                            <th scope="col" class="px-4 py-3 font-medium">Dispensed by</th>
                            <th scope="col" class="px-4 py-3 font-medium">Received by</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="d in pagedRows" :key="d.id" class="align-top transition-colors hover:bg-muted/40">
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="font-mono text-xs font-semibold text-primary">{{ d.reference_no || '—' }}</span>
                                <p v-if="d.print_count" class="mt-0.5 text-xs text-muted-foreground">Printed ×{{ d.print_count }}</p>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ fmtDate(d.created_at) }}</td>
                            <td class="max-w-xs px-4 py-3">
                                <p class="font-medium">{{ d.full_name }}</p>
                                <p class="text-xs text-muted-foreground">
                                    {{ [d.brgy, d.date_of_birth ? `${ageOf(d.date_of_birth)} yrs` : '', d.sex].filter(Boolean).join(' · ') || 'No details' }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    v-if="d.has_philhealth"
                                    class="inline-flex rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                                >
                                    Yes
                                </span>
                                <span v-else class="inline-flex rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
                                    No
                                </span>
                                <p v-if="d.has_philhealth && d.philhealth_number" class="mt-1 font-mono text-xs text-muted-foreground">{{ d.philhealth_number }}</p>
                                <p v-if="d.has_philhealth && d.philhealth_facility" class="text-xs text-muted-foreground">{{ d.philhealth_facility }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex min-w-48 flex-col gap-1">
                                    <div
                                        v-for="l in d.dispense_items || []"
                                        :key="l.id"
                                        class="flex justify-between gap-3 rounded-md px-1.5 py-0.5"
                                        :class="{ 'bg-primary/10': fItem && String(l.item_id) === fItem }"
                                    >
                                        <span>{{ l.item?.name || 'Deleted item' }}</span>
                                        <span class="font-semibold tabular-nums text-primary">×{{ l.qty }}</span>
                                    </div>
                                    <span v-if="!(d.dispense_items || []).length" class="text-muted-foreground">—</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">{{ d.dispense_by }}</td>
                            <td class="px-4 py-3">
                                <p>{{ d.received_by }}</p>
                                <p v-if="d.receiver_relationship" class="text-xs text-muted-foreground">{{ d.receiver_relationship }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-1">
                                    <button
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-primary/10 hover:text-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label="Print slip"
                                        title="Print slip"
                                        @click="printSlip(d)"
                                    >
                                        <Printer class="size-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label="Edit record"
                                        title="Edit"
                                        @click="openEdit(d)"
                                    >
                                        <Pencil class="size-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md p-2 text-muted-foreground transition hover:bg-destructive/10 hover:text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                        aria-label="Delete record"
                                        title="Delete"
                                        @click="askDelete(d)"
                                    >
                                        <Trash2 class="size-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="!pagedRows.length">
                            <td colspan="8" class="px-4 py-16 text-center">
                                <p class="font-medium">{{ hasFilters ? 'No matches' : 'No dispense records yet' }}</p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ hasFilters ? 'Try a different search or clear the filters.' : 'Record your first dispense to get started.' }}
                                </p>
                                <button
                                    v-if="!hasFilters"
                                    type="button"
                                    class="mt-4 inline-flex items-center gap-2 rounded-lg border border-input px-3 py-1.5 text-sm font-medium hover:bg-muted"
                                    @click="openNew"
                                >
                                    <Plus class="size-4" />
                                    New dispense
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="rows.length" class="border-t border-border px-4 pb-4">
                <Pagination
                    v-model:page="pageNo"
                    v-model:perPage="perPage"
                    :total="rows.length"
                    label="records"
                />
            </div>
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
            aria-labelledby="delete-dispense-title"
        >
            <div class="flex size-10 items-center justify-center rounded-full bg-destructive/10 text-destructive">
                <Trash2 class="size-5" />
            </div>
            <h2 id="delete-dispense-title" class="mt-4 text-lg font-semibold">
                Delete record for “{{ deleting.full_name }}”?
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                The dispensed quantities go back to stock. This cannot be undone.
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

    <DispenseModal v-model:show="showModal" :dispense="editing" :items="items" />
</template>

<style scoped>
/* Report sheet: fixed colours because it is teleported to <body> and printed */
.rp-sheet { background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:18px 18px 12px;color:#111;font-family:Arial,Helvetica,sans-serif;font-size:11px;line-height:1.35; }
.rp-sheet-head { text-align:center;padding-bottom:10px;border-bottom:1px solid #111;margin-bottom:12px; }
.rp-title { font-size:13px;font-weight:700; }
.rp-item { margin-top:6px;font-size:13px;font-weight:700; }
.rp-meta { margin-top:2px; }
.rp-entity { margin-top:8px;font-size:12px;font-weight:700;text-transform:uppercase; }
.rp-empty { text-align:center;padding:36px 0;color:#64748b;font-size:13px; }
.rp-scroll { overflow-x:auto; }
.rp-sheet table { width:100%;min-width:1000px;border-collapse:collapse;table-layout:fixed;border:1px solid #111; }
.rp-sheet thead { display:table-header-group; }
.rp-sheet tr { break-inside:avoid;page-break-inside:avoid; }
.rp-sheet th,.rp-sheet td { border:1px solid #111;padding:3px 5px;vertical-align:top;word-wrap:break-word;font-size:10px;text-align:left;background:transparent;color:#111; }
.rp-sheet th { font-weight:700;background:#f1f5f9; }
.rp-sheet .r { text-align:right; }
.rp-sheet .nw { white-space:nowrap; }
.rp-sheet tr.tot td { font-weight:700;background:#f1f5f9; }
.rp-sign { display:flex;justify-content:space-around;gap:40px;margin-top:34px;font-size:10px;text-align:center; }
.rp-sign > div { flex:1;max-width:260px; }
.line-sig { display:block;border-top:1px solid #111;margin-bottom:3px; }
</style>

<!-- Global print rules: when a report is printing, show only its sheet -->
<style>
@media print {
    @page { size: A4 landscape; margin: 10mm; }
    body > *:not(.pharm-print-root) { display: none !important; }
    .pharm-print-root { display: block !important; border: 0 !important; border-radius: 0 !important; padding: 0 !important; margin: 0 !important; }
    .pharm-print-root .rp-scroll { overflow: visible !important; }
    .pharm-print-root table { min-width: 0 !important; }
    .pharm-print-root th, .pharm-print-root tr.tot td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>