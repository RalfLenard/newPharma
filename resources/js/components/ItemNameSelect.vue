<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import { ChevronsUpDown, Check } from '@lucide/vue'

const props = defineProps({
    modelValue: { type: [Number, String], default: null },
    options: { type: Array, required: true }, // [{ id, name }]
    placeholder: { type: String, default: 'Search and select an item name' },
    invalid: { type: Boolean, default: false },
    id: { type: String, default: undefined },
})

const emit = defineEmits(['update:modelValue'])

const open = ref(false)
const query = ref('')
const active = ref(0)
const listRef = ref(null)

const selected = computed(
    () => props.options.find((o) => o.id === Number(props.modelValue)) ?? null,
)

const filtered = computed(() => {
    const q = query.value.trim().toLowerCase()
    return q ? props.options.filter((o) => o.name.toLowerCase().includes(q)) : props.options
})

// While the list is open the box shows what you're typing; otherwise the chosen name.
const displayValue = computed(() => (open.value ? query.value : selected.value?.name ?? ''))

function openList() {
    if (open.value) return
    open.value = true
    query.value = ''
    const i = filtered.value.findIndex((o) => o.id === selected.value?.id)
    active.value = i >= 0 ? i : 0
    scrollActiveIntoView()
}

function closeList() {
    open.value = false
    query.value = ''
}

function onInput(e) {
    query.value = e.target.value
    open.value = true
    active.value = 0
}

function choose(option) {
    emit('update:modelValue', option.id)
    closeList()
}

function move(step) {
    if (!filtered.value.length) return
    active.value = (active.value + step + filtered.value.length) % filtered.value.length
    scrollActiveIntoView()
}

function scrollActiveIntoView() {
    nextTick(() => listRef.value?.children[active.value]?.scrollIntoView({ block: 'nearest' }))
}

function onKeydown(e) {
    if (e.key === 'ArrowDown') {
        e.preventDefault()
        open.value ? move(1) : openList()
    } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        open.value ? move(-1) : openList()
    } else if (e.key === 'Enter') {
        // Never submit the surrounding form from here.
        e.preventDefault()
        if (open.value && filtered.value[active.value]) choose(filtered.value[active.value])
    } else if (e.key === 'Escape' && open.value) {
        // Close the list only, not the dialog around it.
        e.stopPropagation()
        closeList()
    }
}

watch(filtered, () => {
    if (active.value >= filtered.value.length) active.value = 0
})
</script>

<template>
    <div class="relative">
        <input
            :id="id"
            type="text"
            role="combobox"
            autocomplete="off"
            :aria-expanded="open"
            :aria-invalid="invalid"
            :value="displayValue"
            :placeholder="selected ? selected.name : placeholder"
            class="w-full rounded-lg border bg-background py-2 pl-3 pr-9 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            :class="invalid ? 'border-destructive' : 'border-input'"
            @focus="openList"
            @click="openList"
            @input="onInput"
            @keydown="onKeydown"
            @blur="closeList"
        />
        <ChevronsUpDown
            class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
        />

        <ul
            v-if="open"
            ref="listRef"
            role="listbox"
            class="absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-lg border border-border bg-background p-1 shadow-lg"
        >
            <li
                v-for="(option, i) in filtered"
                :key="option.id"
                role="option"
                :aria-selected="option.id === selected?.id"
                class="flex cursor-pointer items-center justify-between gap-2 rounded-md px-3 py-2 text-sm"
                :class="i === active ? 'bg-muted' : ''"
                @mousedown.prevent="choose(option)"
                @mouseenter="active = i"
            >
                <span class="truncate">{{ option.name }}</span>
                <Check v-if="option.id === selected?.id" class="size-4 shrink-0 text-primary" />
            </li>
            <li v-if="!filtered.length" class="px-3 py-6 text-center text-sm text-muted-foreground">
                No item names match “{{ query }}”.
            </li>
        </ul>
    </div>
</template>