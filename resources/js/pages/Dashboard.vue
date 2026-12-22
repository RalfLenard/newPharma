<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';

const props = defineProps({
    filters: { type: Object, required: true },
    summary: { type: Object, required: true },
    period: { type: Object, required: true },
    trend: { type: Array, default: () => [] },
    topItems: { type: Array, default: () => [] },
    byBarangay: { type: Array, default: () => [] },
    bySex: { type: Array, default: () => [] },
    philhealth: { type: Object, default: () => ({ with: 0, without: 0, total: 0 }) },
    stockByFund: { type: Array, default: () => [] },
    lowStockItems: { type: Array, default: () => [] },
    expiringItems: { type: Array, default: () => [] },
    recentTransactions: { type: Array, default: () => [] },
    recentDispenses: { type: Array, default: () => [] },
    recentTransfers: { type: Array, default: () => [] },
});

/* ---------------- Dark mode ---------------- */
// Uses the `dark` class on <html> and the same "appearance" key/cookie as the
// Laravel starter kit, so it stays in sync with its appearance settings.

const isDark = ref(false);

const applyTheme = (dark) => {
    isDark.value = dark;
    document.documentElement.classList.toggle('dark', dark);
};

const toggleDark = () => {
    const value = isDark.value ? 'light' : 'dark';
    applyTheme(value === 'dark');
    try { localStorage.setItem('appearance', value); } catch (e) { /* storage unavailable */ }
    document.cookie = `appearance=${value};path=/;max-age=31536000;SameSite=Lax`;
};

onMounted(() => {
    let saved = null;
    try { saved = localStorage.getItem('appearance'); } catch (e) { /* storage unavailable */ }
    if (saved === 'dark' || saved === 'light') {
        applyTheme(saved === 'dark');
    } else {
        applyTheme(window.matchMedia('(prefers-color-scheme: dark)').matches);
    }
});

/* ---------------- Filters ---------------- */

const form = reactive({
    from: props.filters.from,
    to: props.filters.to,
    low_stock: props.filters.low_stock,
});

const applyFilters = () => {
    router.get('/dashboard', { ...form }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const iso = (d) => {
    const local = new Date(d.getTime() - d.getTimezoneOffset() * 60000);
    return local.toISOString().slice(0, 10);
};

const setPreset = (preset) => {
    const now = new Date();
    let from;
    if (preset === 'month') from = new Date(now.getFullYear(), now.getMonth(), 1);
    if (preset === '30d') from = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 29);
    if (preset === 'quarter') from = new Date(now.getFullYear(), Math.floor(now.getMonth() / 3) * 3, 1);
    if (preset === 'year') from = new Date(now.getFullYear(), 0, 1);
    form.from = iso(from);
    form.to = iso(now);
    applyFilters();
};

/* ---------------- Formatting ---------------- */

const num = new Intl.NumberFormat('en-PH');
const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
const fmt = (v) => num.format(v ?? 0);
const money = (v) => peso.format(v ?? 0);
const pct = (part, total) => (total ? Math.round((part / total) * 100) : 0);

const periodLabel = computed(() => {
    const opts = { month: 'short', day: 'numeric', year: 'numeric' };
    const f = new Date(props.filters.from + 'T00:00:00').toLocaleDateString('en-PH', opts);
    const t = new Date(props.filters.to + 'T00:00:00').toLocaleDateString('en-PH', opts);
    return `${f} – ${t}`;
});

/* ---------------- Cards ---------------- */

const stockCards = computed(() => [
    { label: 'Active items', value: fmt(props.summary.items), tone: 'slate' },
    { label: 'Units on hand', value: fmt(props.summary.units), tone: 'slate' },
    { label: 'Inventory value', value: money(props.summary.value), tone: 'slate' },
    { label: `Low stock (≤ ${props.filters.low_stock})`, value: fmt(props.summary.low_stock), tone: props.summary.low_stock ? 'amber' : 'slate' },
    { label: 'Out of stock', value: fmt(props.summary.out_of_stock), tone: props.summary.out_of_stock ? 'red' : 'slate' },
    { label: `Expiring ≤ ${props.filters.expiry_days} days`, value: fmt(props.summary.expiring_soon), tone: props.summary.expiring_soon ? 'amber' : 'slate' },
    {
        label: 'Expired (still in stock)',
        value: fmt(props.summary.expired),
        sub: props.summary.expired ? money(props.summary.expired_value) + ' value' : null,
        tone: props.summary.expired ? 'red' : 'slate',
    },
]);

const periodCards = computed(() => [
    { label: 'Dispense records', value: fmt(props.period.dispenses) },
    { label: 'Patients served', value: fmt(props.period.patients) },
    { label: 'Units dispensed', value: fmt(props.period.units_dispensed) },
    { label: 'Stock in', value: fmt(props.period.stock_in) },
    { label: 'Stock out', value: fmt(props.period.stock_out) },
    { label: 'Transfers', value: fmt(props.period.transfers), sub: fmt(props.period.units_transferred) + ' units' },
]);

const toneClasses = {
    slate: 'border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900',
    amber: 'border-amber-300 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/40',
    red: 'border-red-300 dark:border-red-800 bg-red-50 dark:bg-red-950/40',
};
const toneValue = {
    slate: 'text-gray-900 dark:text-gray-100',
    amber: 'text-amber-700 dark:text-amber-400',
    red: 'text-red-700 dark:text-red-400',
};

/* ---------------- Charts ---------------- */

const series = [
    { key: 'in', label: 'Stock in', color: 'bg-emerald-500' },
    { key: 'out', label: 'Stock out', color: 'bg-rose-500' },
    { key: 'dispensed', label: 'Dispensed', color: 'bg-sky-500' },
];

const trendMax = computed(() =>
    Math.max(1, ...props.trend.flatMap((m) => series.map((s) => m[s.key] || 0))),
);
const barHeight = (v) => `${Math.max(v ? 2 : 0, (v / trendMax.value) * 100)}%`;

const topMax = computed(() => Math.max(1, ...props.topItems.map((i) => i.total)));
const brgyMax = computed(() => Math.max(1, ...props.byBarangay.map((i) => i.total)));
const sexTotal = computed(() => props.bySex.reduce((a, b) => a + b.total, 0));
const fundValueMax = computed(() => Math.max(1, ...props.stockByFund.map((f) => f.value)));

const sexColors = ['bg-sky-500', 'bg-pink-500', 'bg-gray-400', 'bg-violet-500'];

/* ---------------- Tables ---------------- */

const typeBadge = {
    in: 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-400',
    out: 'bg-rose-100 dark:bg-rose-900/40 text-rose-700 dark:text-rose-400',
    adj: 'bg-indigo-100 dark:bg-indigo-900/40 text-indigo-700 dark:text-indigo-300',
};

const expiryBadge = (days) => {
    if (days < 0) return { text: `Expired ${Math.abs(days)}d ago`, cls: 'bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-400' };
    if (days <= 30) return { text: `${days}d left`, cls: 'bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-400' };
    return { text: `${days}d left`, cls: 'bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-400' };
};
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <div class="min-h-screen py-8 dark:bg-gray-950">
            <div class="w-full space-y-6 px-4 sm:px-6 lg:px-8">

                <!-- Title + dark mode toggle -->
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-xl font-semibold leading-tight text-gray-800 dark:text-gray-100">Dashboard</h2>
                        <span class="text-sm text-gray-500 dark:text-gray-400">{{ periodLabel }}</span>
                    </div>
                    <button
                        type="button"
                        class="flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800"
                        :aria-label="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
                        @click="toggleDark"
                    >
                        <svg v-if="isDark" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="4" />
                            <path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41m11.32-11.32 1.41-1.41" />
                        </svg>
                        <svg v-else xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
                        </svg>
                        {{ isDark ? 'Light mode' : 'Dark mode' }}
                    </button>
                </div>

                <!-- Filters -->
                <form
                    class="flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-4 shadow-sm"
                    @submit.prevent="applyFilters"
                >
                    <label class="flex flex-col text-xs font-medium text-gray-600 dark:text-gray-400">
                        From
                        <input v-model="form.from" type="date" class="mt-1 rounded-md border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 dark:text-gray-100 dark:[color-scheme:dark] text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </label>
                    <label class="flex flex-col text-xs font-medium text-gray-600 dark:text-gray-400">
                        To
                        <input v-model="form.to" type="date" class="mt-1 rounded-md border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 dark:text-gray-100 dark:[color-scheme:dark] text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </label>
                    <label class="flex flex-col text-xs font-medium text-gray-600 dark:text-gray-400">
                        Low-stock level
                        <input v-model.number="form.low_stock" type="number" min="0" class="mt-1 w-28 rounded-md border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 dark:text-gray-100 dark:[color-scheme:dark] text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </label>
                    <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                        Apply
                    </button>
                    <div class="ml-auto flex flex-wrap gap-1">
                        <button
                            v-for="p in [
                                { k: 'month', l: 'This month' },
                                { k: '30d', l: 'Last 30 days' },
                                { k: 'quarter', l: 'This quarter' },
                                { k: 'year', l: 'This year' },
                            ]"
                            :key="p.k"
                            type="button"
                            class="rounded-md border border-gray-300 dark:border-gray-700 px-3 py-1.5 text-xs font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800"
                            @click="setPreset(p.k)"
                        >
                            {{ p.l }}
                        </button>
                    </div>
                </form>

                <!-- Inventory snapshot -->
                <section>
                    <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Inventory now</h3>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
                        <div
                            v-for="card in stockCards"
                            :key="card.label"
                            class="rounded-lg border p-4 shadow-sm"
                            :class="toneClasses[card.tone]"
                        >
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ card.label }}</p>
                            <p class="mt-1 text-xl font-bold tabular-nums" :class="toneValue[card.tone]">{{ card.value }}</p>
                            <p v-if="card.sub" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ card.sub }}</p>
                        </div>
                    </div>
                </section>

                <!-- Period activity -->
                <section>
                    <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Activity in period</h3>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        <div v-for="card in periodCards" :key="card.label" class="rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-4 shadow-sm">
                            <p class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ card.label }}</p>
                            <p class="mt-1 text-xl font-bold tabular-nums text-gray-900 dark:text-gray-100">{{ card.value }}</p>
                            <p v-if="card.sub" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ card.sub }}</p>
                        </div>
                    </div>
                </section>

                <!-- Trend + Top items -->
                <div class="grid gap-6 lg:grid-cols-5">
                    <section class="rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm lg:col-span-3">
                        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-semibold text-gray-800 dark:text-gray-100">Monthly stock movement</h3>
                            <div class="flex gap-3 text-xs text-gray-600 dark:text-gray-400">
                                <span v-for="s in series" :key="s.key" class="flex items-center gap-1">
                                    <span class="h-2.5 w-2.5 rounded-sm" :class="s.color" /> {{ s.label }}
                                </span>
                            </div>
                        </div>
                        <div class="flex h-56 items-end gap-3 border-b border-gray-200 dark:border-gray-800">
                            <div v-for="m in trend" :key="m.key" class="flex h-full flex-1 flex-col justify-end">
                                <div class="flex h-full items-end justify-center gap-1">
                                    <div
                                        v-for="s in series"
                                        :key="s.key"
                                        class="group relative w-1/4 max-w-[18px] rounded-t transition-all"
                                        :class="s.color"
                                        :style="{ height: barHeight(m[s.key]) }"
                                    >
                                        <span class="pointer-events-none absolute -top-6 left-1/2 hidden -translate-x-1/2 whitespace-nowrap rounded bg-gray-900 dark:bg-gray-700 px-1.5 py-0.5 text-[10px] text-white group-hover:block">
                                            {{ s.label }}: {{ fmt(m[s.key]) }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="mt-2 flex gap-3">
                            <div v-for="m in trend" :key="m.key" class="flex-1 text-center text-xs text-gray-500 dark:text-gray-400" :title="m.label">
                                {{ m.short }}
                            </div>
                        </div>
                    </section>

                    <section class="rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm lg:col-span-2">
                        <h3 class="mb-4 font-semibold text-gray-800 dark:text-gray-100">Top dispensed items</h3>
                        <p v-if="!topItems.length" class="py-8 text-center text-sm text-gray-400 dark:text-gray-500">No dispenses in this period.</p>
                        <ul v-else class="space-y-3">
                            <li v-for="item in topItems" :key="item.id">
                                <div class="flex justify-between gap-2 text-sm">
                                    <span class="truncate text-gray-700 dark:text-gray-300" :title="item.label">{{ item.label }}</span>
                                    <span class="shrink-0 font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                        {{ fmt(item.total) }} <span class="font-normal text-gray-400 dark:text-gray-500">{{ item.unit }}</span>
                                    </span>
                                </div>
                                <div class="mt-1 h-2 rounded-full bg-gray-100 dark:bg-gray-800">
                                    <div class="h-2 rounded-full bg-sky-500" :style="{ width: (item.total / topMax) * 100 + '%' }" />
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>

                <!-- Patients breakdown -->
                <div class="grid gap-6 lg:grid-cols-3">
                    <section class="rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm">
                        <h3 class="mb-4 font-semibold text-gray-800 dark:text-gray-100">Dispenses by barangay</h3>
                        <p v-if="!byBarangay.length" class="py-8 text-center text-sm text-gray-400 dark:text-gray-500">No data.</p>
                        <ul v-else class="space-y-2.5">
                            <li v-for="b in byBarangay" :key="b.label">
                                <div class="flex justify-between text-sm">
                                    <span class="truncate text-gray-700 dark:text-gray-300">{{ b.label }}</span>
                                    <span class="font-semibold tabular-nums">{{ fmt(b.total) }}</span>
                                </div>
                                <div class="mt-1 h-1.5 rounded-full bg-gray-100 dark:bg-gray-800">
                                    <div class="h-1.5 rounded-full bg-indigo-500" :style="{ width: (b.total / brgyMax) * 100 + '%' }" />
                                </div>
                            </li>
                        </ul>
                    </section>

                    <section class="rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm">
                        <h3 class="mb-4 font-semibold text-gray-800 dark:text-gray-100">Patients by sex</h3>
                        <p v-if="!sexTotal" class="py-8 text-center text-sm text-gray-400 dark:text-gray-500">No data.</p>
                        <template v-else>
                            <div class="flex h-4 overflow-hidden rounded-full">
                                <div
                                    v-for="(s, i) in bySex"
                                    :key="s.label"
                                    :class="sexColors[i % sexColors.length]"
                                    :style="{ width: pct(s.total, sexTotal) + '%' }"
                                />
                            </div>
                            <ul class="mt-4 space-y-2 text-sm">
                                <li v-for="(s, i) in bySex" :key="s.label" class="flex items-center justify-between">
                                    <span class="flex items-center gap-2 text-gray-700 dark:text-gray-300">
                                        <span class="h-2.5 w-2.5 rounded-sm" :class="sexColors[i % sexColors.length]" />{{ s.label }}
                                    </span>
                                    <span class="tabular-nums"><b>{{ fmt(s.total) }}</b> <span class="text-gray-400 dark:text-gray-500">({{ pct(s.total, sexTotal) }}%)</span></span>
                                </li>
                            </ul>
                        </template>

                        <h3 class="mb-3 mt-6 font-semibold text-gray-800 dark:text-gray-100">PhilHealth coverage</h3>
                        <p v-if="!philhealth.total" class="text-sm text-gray-400 dark:text-gray-500">No data.</p>
                        <template v-else>
                            <div class="flex h-4 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                <div class="bg-emerald-500" :style="{ width: pct(philhealth.with, philhealth.total) + '%' }" />
                            </div>
                            <div class="mt-2 flex justify-between text-sm">
                                <span class="text-emerald-700 dark:text-emerald-400">With: <b>{{ fmt(philhealth.with) }}</b> ({{ pct(philhealth.with, philhealth.total) }}%)</span>
                                <span class="text-gray-500 dark:text-gray-400">Without: <b>{{ fmt(philhealth.without) }}</b></span>
                            </div>
                        </template>
                    </section>

                    <section class="rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-5 shadow-sm">
                        <h3 class="mb-4 font-semibold text-gray-800 dark:text-gray-100">Stock value by fund</h3>
                        <p v-if="!stockByFund.length" class="py-8 text-center text-sm text-gray-400 dark:text-gray-500">No items.</p>
                        <ul v-else class="space-y-3">
                            <li v-for="f in stockByFund" :key="f.fund">
                                <div class="flex justify-between text-sm">
                                    <span class="text-gray-700 dark:text-gray-300">{{ f.fund }} <span class="text-xs text-gray-400 dark:text-gray-500">· {{ fmt(f.items) }} items</span></span>
                                    <span class="font-semibold tabular-nums">{{ money(f.value) }}</span>
                                </div>
                                <div class="mt-1 h-1.5 rounded-full bg-gray-100 dark:bg-gray-800">
                                    <div class="h-1.5 rounded-full bg-violet-500" :style="{ width: (f.value / fundValueMax) * 100 + '%' }" />
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>

                <!-- Alerts -->
                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 shadow-sm">
                        <h3 class="border-b border-gray-200 dark:border-gray-800 px-5 py-3 font-semibold text-gray-800 dark:text-gray-100">
                            Low / out of stock
                        </h3>
                        <p v-if="!lowStockItems.length" class="px-5 py-8 text-center text-sm text-gray-400 dark:text-gray-500">All items are above the low-stock level.</p>
                        <table v-else class="min-w-full divide-y divide-gray-100 dark:divide-gray-800 text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800/60 text-left text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="px-5 py-2">Item</th>
                                    <th class="px-5 py-2">Fund</th>
                                    <th class="px-5 py-2 text-right">Stock</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <tr v-for="item in lowStockItems" :key="item.id">
                                    <td class="px-5 py-2 text-gray-700 dark:text-gray-300">{{ item.label }}</td>
                                    <td class="px-5 py-2 text-gray-500 dark:text-gray-400">{{ item.fund || '—' }}</td>
                                    <td class="px-5 py-2 text-right">
                                        <span
                                            class="rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums"
                                            :class="item.current_stock <= 0 ? 'bg-red-100 dark:bg-red-900/40 text-red-700 dark:text-red-400' : 'bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-400'"
                                        >
                                            {{ fmt(item.current_stock) }} {{ item.unit }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </section>

                    <section class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 shadow-sm">
                        <h3 class="border-b border-gray-200 dark:border-gray-800 px-5 py-3 font-semibold text-gray-800 dark:text-gray-100">
                            Expired / expiring within {{ filters.expiry_days }} days
                        </h3>
                        <p v-if="!expiringItems.length" class="px-5 py-8 text-center text-sm text-gray-400 dark:text-gray-500">Nothing expiring soon.</p>
                        <table v-else class="min-w-full divide-y divide-gray-100 dark:divide-gray-800 text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800/60 text-left text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="px-5 py-2">Item</th>
                                    <th class="px-5 py-2">Lot</th>
                                    <th class="px-5 py-2">Expiry</th>
                                    <th class="px-5 py-2 text-right">Stock</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <tr v-for="item in expiringItems" :key="item.id">
                                    <td class="px-5 py-2 text-gray-700 dark:text-gray-300">{{ item.label }}</td>
                                    <td class="px-5 py-2 text-gray-500 dark:text-gray-400">{{ item.lot || '—' }}</td>
                                    <td class="px-5 py-2">
                                        <div class="text-gray-700 dark:text-gray-300">{{ item.exp }}</div>
                                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="expiryBadge(item.days_left).cls">
                                            {{ expiryBadge(item.days_left).text }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-2 text-right tabular-nums">{{ fmt(item.current_stock) }} {{ item.unit }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </section>
                </div>

                <!-- Recent activity -->
                <div class="grid gap-6 lg:grid-cols-3">
                    <section class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 shadow-sm lg:col-span-2">
                        <h3 class="border-b border-gray-200 dark:border-gray-800 px-5 py-3 font-semibold text-gray-800 dark:text-gray-100">Recent dispenses</h3>
                        <p v-if="!recentDispenses.length" class="px-5 py-8 text-center text-sm text-gray-400 dark:text-gray-500">No dispenses yet.</p>
                        <table v-else class="min-w-full divide-y divide-gray-100 dark:divide-gray-800 text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800/60 text-left text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="px-5 py-2">Reference</th>
                                    <th class="px-5 py-2">Patient</th>
                                    <th class="px-5 py-2">Barangay</th>
                                    <th class="px-5 py-2 text-right">Items / Qty</th>
                                    <th class="px-5 py-2">Date</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <tr v-for="d in recentDispenses" :key="d.id">
                                    <td class="whitespace-nowrap px-5 py-2 font-mono text-xs text-gray-600 dark:text-gray-400">{{ d.reference_no }}</td>
                                    <td class="px-5 py-2 text-gray-800 dark:text-gray-100">{{ d.full_name }}</td>
                                    <td class="px-5 py-2 text-gray-500 dark:text-gray-400">{{ d.brgy || '—' }}</td>
                                    <td class="px-5 py-2 text-right tabular-nums">{{ d.items }} / {{ fmt(d.qty) }}</td>
                                    <td class="whitespace-nowrap px-5 py-2 text-gray-500 dark:text-gray-400">{{ d.created_at }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </section>

                    <section class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 shadow-sm">
                        <h3 class="border-b border-gray-200 dark:border-gray-800 px-5 py-3 font-semibold text-gray-800 dark:text-gray-100">Recent transfers</h3>
                        <p v-if="!recentTransfers.length" class="px-5 py-8 text-center text-sm text-gray-400 dark:text-gray-500">No transfers yet.</p>
                        <ul v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                            <li v-for="t in recentTransfers" :key="t.id" class="px-5 py-3 text-sm">
                                <div class="flex justify-between gap-2">
                                    <span class="truncate text-gray-800 dark:text-gray-100">{{ t.item }}</span>
                                    <span class="shrink-0 font-semibold tabular-nums">{{ fmt(t.qty) }}</span>
                                </div>
                                <div class="mt-0.5 flex justify-between text-xs text-gray-500 dark:text-gray-400">
                                    <span>→ {{ t.destination || '—' }}</span>
                                    <span>{{ t.date }}</span>
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>

                <section class="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 shadow-sm">
                    <h3 class="border-b border-gray-200 dark:border-gray-800 px-5 py-3 font-semibold text-gray-800 dark:text-gray-100">Recent stock transactions</h3>
                    <p v-if="!recentTransactions.length" class="px-5 py-8 text-center text-sm text-gray-400 dark:text-gray-500">No transactions yet.</p>
                    <div v-else class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-800 text-sm">
                            <thead class="bg-gray-50 dark:bg-gray-800/60 text-left text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="px-5 py-2">Date</th>
                                    <th class="px-5 py-2">Type</th>
                                    <th class="px-5 py-2">Item</th>
                                    <th class="px-5 py-2 text-right">Qty</th>
                                    <th class="px-5 py-2">By</th>
                                    <th class="px-5 py-2">Note</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                <tr v-for="t in recentTransactions" :key="t.id">
                                    <td class="whitespace-nowrap px-5 py-2 text-gray-500 dark:text-gray-400">{{ t.date }}</td>
                                    <td class="px-5 py-2">
                                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold uppercase" :class="typeBadge[t.type] || 'bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-400'">
                                            {{ t.type }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-2 text-gray-800 dark:text-gray-100">{{ t.item }}</td>
                                    <td class="px-5 py-2 text-right tabular-nums">{{ fmt(t.qty) }}</td>
                                    <td class="px-5 py-2 text-gray-500 dark:text-gray-400">{{ t.performed_by || '—' }}</td>
                                    <td class="max-w-xs truncate px-5 py-2 text-gray-500 dark:text-gray-400" :title="t.note">{{ t.note || '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>