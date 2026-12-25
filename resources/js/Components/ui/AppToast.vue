<script setup lang="ts">
import { useToast, type ShownToast, type ToastSeverity } from '@/composables/useToast'

// Card 4272: replaces PrimeVue's <Toast position="top-right">. Each message
// is role="alert" with aria-live="assertive", as PrimeVue's were, so screen
// readers read it when it appears. Below the header on wide screens; at the bottom on
// phones, where the top is the header or a dialog's close button.
const toast = useToast()

function runAction(message: ShownToast) {
    toast.remove(message.id)
    message.action?.run()
}

// Solid, so the text reads over any banner behind it (card 6715).
const tones: Record<ToastSeverity, string> = {
    success: 'border-toast-success/60 text-toast-success',
    info: 'border-toast-info/60 text-toast-info',
    warn: 'border-toast-warn/60 text-toast-warn',
    error: 'border-toast-error/60 text-toast-error',
}

const circle = 'M7 .7a6.3 6.3 0 100 12.6A6.3 6.3 0 007 .7z'
const icons: Record<ToastSeverity, string> = {
    success: 'M1.2 7.4l3.6 3.5 8-8',
    info: `${circle}M7 6.5v3.6M7 3.9v.1`,
    warn: 'M7 1.4L.9 12.5h12.2zM7 5.4v3M7 10.4v.1',
    error: `${circle}M4.8 4.8l4.4 4.4M9.2 4.8L4.8 9.2`,
}

const rings: Record<ToastSeverity, string> = {
    success: 'focus-visible:outline-toast-success',
    info: 'focus-visible:outline-toast-info',
    warn: 'focus-visible:outline-toast-warn',
    error: 'focus-visible:outline-toast-error',
}
</script>

<template>
    <div data-ui="toast" class="pointer-events-none fixed inset-x-4 bottom-4 z-[1102] flex flex-col gap-3 whitespace-pre-line [@media(min-width:640px)_and_(min-height:501px)]:bottom-auto [@media(min-width:640px)_and_(min-height:501px)]:left-auto [@media(min-width:640px)_and_(min-height:501px)]:right-5 [@media(min-width:640px)_and_(min-height:501px)]:top-20 [@media(min-width:640px)_and_(min-height:501px)]:w-[22rem]">
        <TransitionGroup
            enter-active-class="transition-[opacity,translate] duration-200 ease-out"
            leave-active-class="transition-opacity duration-150 ease-in"
            enter-from-class="translate-y-2 opacity-0 motion-reduce:translate-y-0"
            leave-to-class="opacity-0"
        >
            <div
                v-for="message in toast.messages"
                :key="message.id"
                data-ui="toast-message"
                role="alert"
                aria-live="assertive"
                aria-atomic="true"
                class="pointer-events-auto grid overflow-hidden rounded-lg border bg-gray-900 shadow-lg shadow-black/40"
                :class="tones[message.severity]"
                @mouseenter="toast.hold(message.id, true)"
                @mouseleave="toast.hold(message.id, false)"
                @focusin="toast.hold(message.id, true)"
                @focusout="toast.hold(message.id, false)"
            >
                <div data-ui="toast-content" class="flex items-start gap-2 p-3">
                    <svg data-ui="toast-icon" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="mt-0.5 size-[1.125rem] shrink-0">
                        <path :d="icons[message.severity]" />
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
                        <svg viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" class="size-4" aria-hidden="true">
                            <path d="M2 2l10 10M12 2L2 12" />
                        </svg>
                    </button>
                </div>
            </div>
        </TransitionGroup>
    </div>
</template>
