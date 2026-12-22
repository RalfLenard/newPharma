<script setup>
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from '@lucide/vue'

const props = defineProps({
    page: { type: Number, default: 1 },
    perPage: { type: Number, default: 20 },
    total: { type: Number, default: 0 },
    label: { type: String, default: 'records' },
    showSize: { type: Boolean, default: true },
    sizes: { type: Array, default: () => [10, 20, 50, 100] },
})

const emit = defineEmits(['update:page', 'update:perPage'])

const lastPage = computed(() => Math.max(1, Math.ceil(props.total / props.perPage)))
const from = computed(() => (props.total ? (props.page - 1) * props.perPage + 1 : 0))
const to = computed(() => Math.min(props.page * props.perPage, props.total))

/* Page numbers with ellipses, e.g. 1 … 4 5 6 … 12 */
const pages = computed(() => {
    const last = lastPage.value
    const current = props.page
    if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1)
    const list = [1]
    const start = Math.max(2, current - 1)
    const end = Math.min(last - 1, current + 1)
    if (start > 2) list.push('…')
    for (let p = start; p <= end; p++) list.push(p)
    if (end < last - 1) list.push('…')
    list.push(last)
    return list
})

function go(p) {
    if (p < 1 || p > lastPage.value || p === props.page) return
    emit('update:page', p)
}

function changeSize(e) {
    emit('update:perPage', Number(e.target.value))
    emit('update:page', 1)
}

const btn =
    'inline-flex min-w-9 items-center justify-center rounded-md border px-3 py-1.5 text-sm transition disabled:cursor-not-allowed disabled:opacity-40'
</script>

<template>
    <nav
        v-if="total > 0"
        class="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm"
        :aria-label="`${label} pagination`"
    >
        <div class="flex flex-wrap items-center gap-3 text-muted-foreground">
            <span>Showing {{ from }}–{{ to }} of {{ total }} {{ label }}</span>
            <label v-if="showSize" class="flex items-center gap-2">
                <span>Rows</span>
                <select
                    :value="perPage"
                    class="rounded-md border border-input bg-background px-2 py-1 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    @change="changeSize"
                >
                    <option v-for="n in sizes" :key="n" :value="n">{{ n }}</option>
                </select>
            </label>
        </div>

        <div v-if="lastPage > 1" class="flex flex-wrap gap-1">
            <button
                type="button"
                :class="[btn, 'border-input hover:bg-muted']"
                :disabled="page === 1"
                aria-label="Previous page"
                @click="go(page - 1)"
            >
                <ChevronLeft class="size-4" />
            </button>
            <template v-for="(p, i) in pages" :key="`${i}-${p}`">
                <span v-if="p === '…'" class="px-2 py-1.5 text-muted-foreground">…</span>
                <button
                    v-else
                    type="button"
                    :class="[btn, p === page ? 'border-primary bg-primary text-primary-foreground' : 'border-input hover:bg-muted']"
                    :aria-current="p === page ? 'page' : undefined"
                    @click="go(p)"
                >
                    {{ p }}
                </button>
            </template>
            <button
                type="button"
                :class="[btn, 'border-input hover:bg-muted']"
                :disabled="page === lastPage"
                aria-label="Next page"
                @click="go(page + 1)"
            >
                <ChevronRight class="size-4" />
            </button>
        </div>
    </nav>
</template>