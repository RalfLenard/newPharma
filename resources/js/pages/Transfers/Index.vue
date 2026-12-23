<script setup>
import { Head, router } from '@inertiajs/vue3'
import TransfersTable from '@/components/Pharmacy/TransfersTable.vue'
import SuccessMessage from '@/components/SuccessMessage.vue'

defineProps({
    transfers: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
})

function refresh() {
    router.reload({ only: ['transfers', 'items'], preserveScroll: true })
}
</script>

<template>
    <Head title="Item transfers" />
    <SuccessMessage />
    <TransfersTable :transfers="transfers" :items="items" @refresh="refresh" />
</template>