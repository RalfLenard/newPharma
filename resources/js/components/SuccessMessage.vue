<script setup>
import { ref, computed, watch, onUnmounted } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { CheckCircle2, AlertCircle, X } from '@lucide/vue'

const page = usePage()
const visible = ref(false)
const message = ref('')
const type = ref('success')
const count = ref(0) // restarts the time bar for each new message
let timer = null
let lastKey = null

const isError = computed(() => type.value === 'error')
const duration = computed(() => (isError.value ? 8000 : 4000)) // 8 or 4 seconds

function close() {
    visible.value = false
    clearTimeout(timer)
}

function showMessage() {
    const flash = page.props.flash
    const text = flash?.error || flash?.success
    if (!text) return

    // Don't show the same message event twice
    if (flash.key && flash.key === lastKey) return
    lastKey = flash.key ?? null

    type.value = flash.error ? 'error' : 'success'
    message.value = text
    visible.value = true
    count.value++

    clearTimeout(timer)
    timer = setTimeout(close, duration.value)
}

watch(
    () => [page.props.flash?.key, page.props.flash?.success, page.props.flash?.error],
    showMessage,
    { immediate: true }
)

onUnmounted(() => clearTimeout(timer))
</script>

<template>
    <Transition name="toast">
        <div
            v-if="visible"
            class="fixed right-4 top-4 z-[9999] w-[calc(100%-2rem)] max-w-sm overflow-hidden rounded-xl border border-border bg-card text-card-foreground shadow-lg print:hidden"
            :role="isError ? 'alert' : 'status'"
        >
            <div class="flex items-start gap-3 p-4">
                <span
                    class="flex size-9 shrink-0 items-center justify-center rounded-full"
                    :class="isError
                        ? 'bg-red-500/10 text-red-600 dark:text-red-400'
                        : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'"
                >
                    <AlertCircle v-if="isError" class="size-5" />
                    <CheckCircle2 v-else class="size-5" />
                </span>

                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold">{{ isError ? 'Error' : 'Success' }}</p>
                    <p class="mt-0.5 break-words text-sm text-muted-foreground">{{ message }}</p>
                </div>

                <button
                    type="button"
                    class="rounded-md p-1 text-muted-foreground transition hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    aria-label="Close"
                    @click="close"
                >
                    <X class="size-4" />
                </button>
            </div>

            <div
                :key="count"
                class="time-bar h-1"
                :class="isError ? 'bg-red-500' : 'bg-emerald-500'"
                :style="{ animationDuration: `${duration}ms` }"
            ></div>
        </div>
    </Transition>
</template>

<style scoped>
.time-bar {
    transform-origin: left;
    animation: shrink linear forwards;
}

@keyframes shrink {
    from { transform: scaleX(1); }
    to { transform: scaleX(0); }
}

.toast-enter-active,
.toast-leave-active {
    transition: opacity 0.25s ease, transform 0.25s ease;
}

.toast-enter-from,
.toast-leave-to {
    opacity: 0;
    transform: translateX(24px);
}
</style>