<script setup>
import { ref, watch, computed, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import { usePage } from '@inertiajs/vue3'
import { X, Printer, AlertCircle } from '@lucide/vue'

const props = defineProps({
    show: { type: Boolean, default: false },
})

const emit = defineEmits(['update:show', 'printed'])

const REMARK_OPTIONS = ['All', 'MHO', 'Dental', 'RHU II', 'RHU III', 'RHU IV', 'RHU V', 'Others']

const dateFrom = ref('')
const dateTo = ref('')
const preparedByPosition = ref('')
const remarks = ref('')
const customRemarks = ref('')
const submitting = ref(false)
const errorMessage = ref('')

// "Prepared by" is the logged-in user
const page = usePage()
const preparedBy = computed(() => page.props.auth?.user?.name ?? '')
const accountPosition = computed(() => (page.props.auth?.user?.position ?? '').trim())

function todayLocal() {
    const d = new Date()
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function resetForm() {
    dateFrom.value = todayLocal()
    dateTo.value = todayLocal()
    preparedByPosition.value = accountPosition.value
    remarks.value = ''
    customRemarks.value = ''
    errorMessage.value = ''
}

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) resetForm()
    },
)

const dateRangeInvalid = computed(
    () => !!dateFrom.value && !!dateTo.value && dateFrom.value > dateTo.value,
)

const canSubmit = computed(() => {
    if (submitting.value) return false
    if (!dateFrom.value || !dateTo.value || dateRangeInvalid.value) return false
    if (!preparedByPosition.value.trim()) return false
    if (!remarks.value) return false
    if (remarks.value === 'Others' && !customRemarks.value.trim()) return false
    return true
})

function close() {
    if (submitting.value) return
    emit('update:show', false)
}

async function submitPrint() {
    if (!canSubmit.value) return
    errorMessage.value = ''

    const finalRemarks = remarks.value === 'Others' ? customRemarks.value.trim() : remarks.value

    const payload = {
        date_from: dateFrom.value,
        date_to: dateTo.value,
        prepared_by_position: accountPosition.value || preparedByPosition.value.trim(),
    }
    if (finalRemarks !== 'All') payload.remarks = finalRemarks

    submitting.value = true

    // Open the tab inside the click so the browser doesn't block it as a popup
    const printWindow = window.open('', '_blank')

    try {
        const { data } = await axios.post('/transfers/print', payload)

        if (!data?.reference_id) throw new Error('No reference ID returned.')

        const pdfUrl = `/transfers/print/${data.reference_id}`
        if (printWindow) printWindow.location.href = pdfUrl
        else window.open(pdfUrl, '_blank')

        emit('printed', {
            reference_id: data.reference_id,
            ...payload,
            prepared_by: preparedBy.value,
            remarks: finalRemarks,
        })

        submitting.value = false
        close()
    } catch (err) {
        printWindow?.close()
        const errors = err.response?.data?.errors
        errorMessage.value =
            (errors && Object.values(errors)[0]?.[0]) ||
            err.response?.data?.message ||
            err.message ||
            'Failed to generate the report. Please try again.'
    } finally {
        submitting.value = false
    }
}

function onKeydown(e) {
    if (e.key === 'Escape' && props.show) close()
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => window.removeEventListener('keydown', onKeydown))

const inputClass =
    'w-full rounded-lg border border-input bg-background px-3 py-2 text-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring'
</script>

<template>
    <teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
            @click.self="close"
        >
            <div
                class="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-xl border border-border bg-background p-6 text-foreground shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="print-transfer-title"
            >
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="print-transfer-title" class="text-lg font-semibold">Print transfers</h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Pick the date range and destination, then enter who prepared the report.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-md p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                        aria-label="Close"
                        :disabled="submitting"
                        @click="close"
                    >
                        <X class="size-4" />
                    </button>
                </div>

                <div
                    v-if="errorMessage"
                    class="mt-4 flex items-center gap-2 rounded-lg border border-destructive/30 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    role="alert"
                >
                    <AlertCircle class="size-4 shrink-0" />
                    {{ errorMessage }}
                </div>

                <form class="mt-5 grid gap-4" @submit.prevent="submitPrint">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="print_from" class="mb-1.5 block text-sm font-medium">From *</label>
                            <input
                                id="print_from"
                                v-model="dateFrom"
                                type="date"
                                :max="dateTo || undefined"
                                :class="[inputClass, dateRangeInvalid ? 'border-destructive' : '']"
                            />
                        </div>
                        <div>
                            <label for="print_to" class="mb-1.5 block text-sm font-medium">To *</label>
                            <input
                                id="print_to"
                                v-model="dateTo"
                                type="date"
                                :min="dateFrom || undefined"
                                :class="[inputClass, dateRangeInvalid ? 'border-destructive' : '']"
                            />
                        </div>
                        <p v-if="dateRangeInvalid" class="text-sm text-destructive sm:col-span-2">
                            The start date can't be after the end date.
                        </p>
                    </div>

                    <div>
                        <label for="print_remarks" class="mb-1.5 block text-sm font-medium">Remarks / Destination *</label>
                        <select id="print_remarks" v-model="remarks" :class="inputClass">
                            <option value="" disabled>Select destination…</option>
                            <option v-for="option in REMARK_OPTIONS" :key="option" :value="option">{{ option }}</option>
                        </select>
                        <input
                            v-if="remarks === 'Others'"
                            v-model="customRemarks"
                            type="text"
                            maxlength="255"
                            placeholder="Please specify…"
                            aria-label="Other destination"
                            :class="[inputClass, 'mt-2']"
                        />
                    </div>

                    <div>
                        <label for="print_prepared_by" class="mb-1.5 block text-sm font-medium">Prepared by</label>
                        <input
                            id="print_prepared_by"
                            :value="preparedBy"
                            type="text"
                            readonly
                            :class="[inputClass, 'cursor-not-allowed bg-muted/50 text-muted-foreground']"
                        />
                        
                    </div>

                    <div>
                        <label for="print_position" class="mb-1.5 block text-sm font-medium">
                            Position<span v-if="!accountPosition"> *</span>
                        </label>
                        <input
                            v-if="accountPosition"
                            id="print_position"
                            :value="accountPosition"
                            type="text"
                            readonly
                            :class="[inputClass, 'cursor-not-allowed bg-muted/50 text-muted-foreground']"
                        />
                        <template v-else>
                            <input
                                id="print_position"
                                v-model="preparedByPosition"
                                type="text"
                                maxlength="255"
                                placeholder="Your position, e.g. Pharmacist I"
                                :class="inputClass"
                            />
                            <p class="mt-1.5 text-xs text-muted-foreground">
                                Your account has no position yet. This will be saved to your account.
                            </p>
                        </template>
                    </div>

                    <div class="mt-2 flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-input px-4 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50"
                            :disabled="submitting"
                            @click="close"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition hover:opacity-90 disabled:opacity-50"
                            :disabled="!canSubmit"
                        >
                            <Printer class="size-4" />
                            {{ submitting ? 'Generating…' : 'Generate & print' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </teleport>
</template>