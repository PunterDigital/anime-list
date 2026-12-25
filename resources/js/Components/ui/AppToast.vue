<script setup lang="ts">
import { useToast, type ShownToast, type ToastSeverity } from '@/composables/useToast'

// Card 4272: replaces PrimeVue's <Toast position="top-right">. Each message
// is role="alert" with aria-live="assertive", as PrimeVue's were, so screen
// readers read it when it appears.
const toast = useToast()

function runAction(message: ShownToast) {
    toast.remove(message.id)
    message.action?.run()
}

const tones: Record<ToastSeverity, string> = {
    success: 'border-toast-success-border/36 bg-toast-success/16 text-toast-success shadow-[0_4px_8px_0_color-mix(in_srgb,var(--color-toast-success)_4%,transparent)]',
    info: 'border-toast-info-border/36 bg-toast-info/16 text-toast-info shadow-[0_4px_8px_0_color-mix(in_srgb,var(--color-toast-info)_4%,transparent)]',
    warn: 'border-toast-warn-border/36 bg-toast-warn/16 text-toast-warn shadow-[0_4px_8px_0_color-mix(in_srgb,var(--color-toast-warn)_4%,transparent)]',
    error: 'border-toast-error-border/36 bg-toast-error/16 text-toast-error shadow-[0_4px_8px_0_color-mix(in_srgb,var(--color-toast-error)_4%,transparent)]',
}

const rings: Record<ToastSeverity, string> = {
    success: 'focus-visible:outline-toast-success',
    info: 'focus-visible:outline-toast-info',
    warn: 'focus-visible:outline-toast-warn',
    error: 'focus-visible:outline-toast-error',
}
</script>

<template>
    <div data-ui="toast" class="pointer-events-none fixed right-5 top-5 z-[1102] w-[25rem] max-w-[calc(100vw-2.5rem)] whitespace-pre-line">
        <TransitionGroup
            enter-active-class="transition-[opacity,transform] duration-300"
            leave-active-class="transition-[opacity,transform,max-height,margin] duration-250 ease-in"
            enter-from-class="-translate-y-1/2 opacity-0"
            leave-to-class="max-h-0 mb-0 opacity-0"
            leave-from-class="max-h-[1000px]"
        >
            <div
                v-for="message in toast.messages"
                :key="message.id"
                data-ui="toast-message"
                role="alert"
                aria-live="assertive"
                aria-atomic="true"
                class="pointer-events-auto mb-4 grid overflow-hidden rounded-md border backdrop-blur-[10px]"
                :class="tones[message.severity]"
                @mouseenter="toast.hold(message.id, true)"
                @mouseleave="toast.hold(message.id, false)"
                @focusin="toast.hold(message.id, true)"
                @focusout="toast.hold(message.id, false)"
            >
                <div data-ui="toast-content" class="flex items-start gap-2 p-3">
                    <svg data-ui="toast-icon" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="size-[1.125rem] shrink-0">
                        <path v-if="message.severity === 'success'" d="M1 7.2l3.9 3.9L13 3" />
                        <path v-else-if="message.severity === 'info'" d="M7 .7a6.3 6.3 0 100 12.6A6.3 6.3 0 007 .7zM7 6.3v3.9M7 3.8v.1" />
                        <path v-else-if="message.severity === 'warn'" d="M7 1.4L.9 12.6h12.2zM7 5.4v2.8M7 10.4v.1" />
                        <path v-else d="M7 .7a6.3 6.3 0 100 12.6A6.3 6.3 0 007 .7zM4.8 4.8l4.4 4.4M9.2 4.8L4.8 9.2" />
                    </svg>
                    <div data-ui="toast-text" class="flex flex-auto flex-col gap-2">
                        <div data-ui="toast-summary" class="text-base font-medium">{{ message.summary }}</div>
                        <div v-if="message.detail" data-ui="toast-detail" class="text-sm font-medium leading-[21px] text-white">{{ message.detail }}</div>
                    </div>
                    <button
                        v-if="message.action"
                        type="button"
                        data-ui="toast-action"
                        class="shrink-0 rounded-md px-2 text-sm font-semibold leading-6 text-white underline underline-offset-4 focus-visible:outline focus-visible:outline-1 focus-visible:outline-offset-2"
                        :class="rings[message.severity]"
                        @click="runAction(message)"
                    >
                        {{ message.action.label }}
                    </button>
                    <button
                        type="button"
                        aria-label="Close"
                        data-ui="toast-close"
                        class="relative -mt-[7px] flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-full transition-colors duration-200 hover:bg-white/5 focus-visible:outline focus-visible:outline-1 focus-visible:outline-offset-2"
                        :class="rings[message.severity]"
                        @click="toast.remove(message.id)"
                    >
                        <svg viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true">
                            <path d="M2.5 2.5l9 9m0-9l-9 9" />
                        </svg>
                    </button>
                </div>
            </div>
        </TransitionGroup>
    </div>
</template>
