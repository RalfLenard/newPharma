<script setup>
import { Head } from '@inertiajs/vue3'
// Change this path/name if your dispense table component is saved elsewhere
import DispenseTable from '@/components/Pharmacy/DispenseTable.vue'
import SuccessMessage from '@/components/SuccessMessage.vue'

defineProps({
    dispenses: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
    labSettings: { type: Object, default: () => ({}) },
})
</script>

<template>
    <Head title="Dispensing" />
    <SuccessMessage />
    <DispenseTable :dispenses="dispenses" :items="items" :lab-settings="labSettings" />
</template>