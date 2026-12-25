<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'

// Card 4272: replaces PrimeVue's modal Dialog. role="dialog" + aria-modal,
// titled by its header; Escape and the close button close it, Tab stays
// inside, the page behind doesn't scroll, and focus goes back to whatever
// opened it. `class` goes on the panel (as with PrimeVue).
defineOptions({ inheritAttrs: false })

defineProps<{ header?: string }>()
const visible = defineModel<boolean>('visible', { default: false })

const titleId = useId()
const panel = ref<HTMLElement | null>(null)
const closeButton = ref<HTMLButtonElement | null>(null)
const mounted = ref(false)
let opener: HTMLElement | null = null

function close() {
    visible.value = false
}

function focusables(): HTMLElement[] {
    return [...(panel.value?.querySelectorAll<HTMLElement>(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
    ) ?? [])].filter((el) => el.offsetParent !== null || el === document.activeElement)
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        event.preventDefault()
        close()
        return
    }
    if (event.key !== 'Tab') return
    const items = focusables()
    if (items.length === 0) return
    const first = items[0]!
    const last = items[items.length - 1]!
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault()
        last.focus()
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault()
        first.focus()
    }
}

// The focus can fall out of the panel (the focused button was switched off or taken away):
// Escape and Tab have to work from the page too (card 6667).
function onDocumentKeydown(event: KeyboardEvent) {
    if (panel.value?.contains(event.target as Node)) return
    if (event.key === 'Tab') {
        event.preventDefault()
        focusables()[0]?.focus()
    } else {
        onKeydown(event)
    }
}

let locked = false

async function opened() {
    if (locked) return
    locked = true
    opener = document.activeElement as HTMLElement | null
    document.body.style.overflow = 'hidden'
    document.addEventListener('keydown', onDocumentKeydown)
    await nextTick()
    closeButton.value?.focus()
}

// Also runs on unmount: pages often remove the dialog (v-if) in the same
// tick it closes, before a watcher would see `visible` turn false.
function closed() {
    if (!locked) return
    locked = false
    document.body.style.overflow = ''
    document.removeEventListener('keydown', onDocumentKeydown)
    opener?.focus?.()
    opener = null
}

watch(visible, (open) => (open ? opened() : closed()), { flush: 'post' })

onMounted(() => {
    mounted.value = true
    // Shown from the start (rendered with v-if): the teleport fills in on the next tick.
    if (visible.value) opened()
})
onBeforeUnmount(closed)

</script>

<template>
    <Teleport v-if="mounted" to="body">
        <Transition
            enter-active-class="transition-colors duration-150"
            leave-active-class="transition-colors duration-150"
            enter-from-class="bg-transparent"
            leave-to-class="bg-transparent"
        >
            <div
                v-if="visible"
                data-ui="dialog-mask"
                class="fixed inset-0 z-[1101] flex items-center justify-center bg-black/60"
            >
                <Transition
                    appear
                    enter-active-class="transition-[opacity,scale] duration-150 ease-[cubic-bezier(0,0,0.2,1)]"
                    leave-active-class="transition-[opacity,scale] duration-150 ease-[cubic-bezier(0.4,0,0.2,1)]"
                    enter-from-class="scale-95 opacity-0 motion-reduce:scale-100"
                    leave-to-class="scale-95 opacity-0 motion-reduce:scale-100"
                >
                    <div
                        v-bind="$attrs"
                        ref="panel"
                        data-ui="dialog"
                        role="dialog"
                        aria-modal="true"
                        :aria-labelledby="header ? titleId : undefined"
                        class="flex max-h-[90%] flex-col rounded-xl border border-control-track bg-control-overlay text-white shadow-[0_20px_25px_-5px_rgba(0,0,0,0.1),0_8px_10px_-6px_rgba(0,0,0,0.1)]"
                        @keydown="onKeydown"
                    >
                        <div data-ui="dialog-header" class="flex shrink-0 items-center justify-between p-5">
                            <span :id="titleId" data-ui="dialog-title" class="text-xl font-semibold leading-[30px]">{{ header }}</span>
                            <button
                                ref="closeButton"
                                type="button"
                                aria-label="Close"
                                data-ui="dialog-close"
                                class="relative flex size-10 cursor-pointer items-center justify-center rounded-full border border-transparent text-control-muted transition-[background-color,color,outline-color] duration-200 hover:bg-control-secondary-hover focus-visible:outline focus-visible:outline-1 focus-visible:outline-offset-2 focus-visible:outline-control-ring"
                                @click="close"
                            >
                                <svg viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" class="size-4" aria-hidden="true">
                                    <path d="M2 2l10 10M12 2L2 12" />
                                </svg>
                            </button>
                        </div>
                        <div data-ui="dialog-content" class="overflow-y-auto px-5 pb-5">
                            <slot />
                        </div>
                        <div v-if="$slots.footer" data-ui="dialog-footer" class="flex shrink-0 justify-end gap-2 px-5 pb-5">
                            <slot name="footer" />
                        </div>
                    </div>
                </Transition>
            </div>
        </Transition>
    </Teleport>
</template>
