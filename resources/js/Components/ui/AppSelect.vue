<script setup lang="ts" generic="T extends object">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useAttrs, useId, watch } from 'vue'
import { useLabelClick } from '@/composables/useLabelClick'
import { onViewChange, placeNear, useSplitAttrs } from './splitAttrs'

// Card 4272: replaces PrimeVue's Select with the props AniTrack used. The
// trigger is a combobox (WAI-ARIA "select-only combobox"): Enter, Space or
// ArrowDown opens it, the arrows/Home/End move, Enter picks, Escape and Tab
// close it, Delete/Backspace clear it when `showClear` is on. Typing jumps to
// the option that starts with it, or fills the `filter` box. The list goes
// to <body> so table and card containers with overflow don't clip it.
// `class`/`style` go on the outer box, other attributes on the combobox.
// Layers (card 4329): the list (z 1103) sits above AppDialog's mask (1101)
// and AppToast (1102), or a Select inside a dialog opens hidden under it.
defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
    options: T[]
    optionLabel: string
    optionValue: string
    placeholder?: string
    showClear?: boolean
    filter?: boolean
    invalid?: boolean
    disabled?: boolean
    /** Shown in the open list when there are no options (yet). */
    emptyText?: string
}>(), {
    placeholder: undefined,
    emptyText: 'No available options',
    showClear: false,
    filter: false,
    invalid: false,
    disabled: false,
})

// PrimeVue typed the value as any; the pages pass typed handlers.
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const model = defineModel<any>()
const emit = defineEmits<{ open: [] }>()
const { rootClass, rootStyle, controlAttrs } = useSplitAttrs()

const ownId = useId()
const id = (useAttrs().id as string | undefined) ?? ownId
const listId = `${id}-list`
const root = ref<HTMLElement | null>(null)
const combobox = ref<HTMLElement | null>(null)
useLabelClick(id, combobox)
const overlay = ref<HTMLElement | null>(null)
const listContainer = ref<HTMLElement | null>(null)
const filterInput = ref<HTMLInputElement | null>(null)
const open = ref(false)
const mounted = ref(false)
const query = ref('')
const focusedIndex = ref(-1)
const position = ref({ top: 0, left: 0, minWidth: 0, maxHeight: 0 })
let isUp: boolean | undefined

const labelOf = (option: T) => String((option as Record<string, unknown>)[props.optionLabel] ?? '')
const valueOf = (option: T) => (option as Record<string, unknown>)[props.optionValue]

const selected = computed(() => props.options.find((option) => valueOf(option) === model.value))
const hasValue = computed(() => model.value !== null && model.value !== undefined && model.value !== '')
const visibleOptions = computed(() => {
    const q = query.value.trim().toLocaleLowerCase()
    if (!props.filter || q === '') return props.options
    return props.options.filter((option) => labelOf(option).toLocaleLowerCase().includes(q))
})
const optionId = (index: number) => `${id}-option-${index}`

// Always inside the screen (card 6713): called again when the options arrive, and on every
// scroll or resize, so the list moves along with its box.
function place() {
    if (!root.value || !overlay.value) return
    const rect = root.value.getBoundingClientRect()
    // The height it would like: the filter box, and up to 14rem of options.
    const options = listContainer.value!
    const height = options.offsetTop + Math.min(224, options.scrollHeight) + 2
    const { up, maxHeight } = placeNear(rect, height, isUp)
    isUp = up
    const screen = document.documentElement.clientWidth
    const minWidth = Math.min(rect.width, screen - 16)
    const left = Math.max(8, Math.min(rect.left, screen - 8 - Math.max(minWidth, overlay.value.offsetWidth)))
    position.value = {
        top: window.scrollY + (up ? rect.top - Math.min(height, maxHeight) - 2 : rect.bottom + 2),
        left: left + window.scrollX,
        minWidth,
        maxHeight,
    }
}

async function show() {
    if (open.value || props.disabled) return
    query.value = ''
    const index = visibleOptions.value.findIndex((option) => valueOf(option) === model.value)
    focusedIndex.value = index
    open.value = true
    emit('open')
    isUp = undefined
    await nextTick()
    place()
    await nextTick()
    scrollToFocused()
    if (props.filter) filterInput.value?.focus({ preventScroll: true })
}

function hide(refocus = true) {
    if (!open.value) return
    open.value = false
    focusedIndex.value = -1
    if (refocus) combobox.value?.focus()
}

function choose(option: T) {
    model.value = valueOf(option)
    hide()
}

function clear() {
    model.value = null
    hide(false)
    combobox.value?.focus()
}

function scrollToFocused() {
    if (focusedIndex.value < 0) return
    const el = listContainer.value?.querySelector<HTMLElement>(`#${CSS.escape(optionId(focusedIndex.value))}`)
    el?.scrollIntoView({ block: 'nearest' })
}

function move(to: number) {
    const count = visibleOptions.value.length
    if (count === 0) return
    focusedIndex.value = Math.max(0, Math.min(count - 1, to))
    nextTick(scrollToFocused)
}

let typed = ''
let typedTimer: ReturnType<typeof setTimeout> | undefined
function typeAhead(key: string) {
    show()
    clearTimeout(typedTimer)
    typedTimer = setTimeout(() => { typed = '' }, 600)
    typed += key.toLocaleLowerCase()
    // The same letter again goes to the next option with it.
    const again = [...typed].every((letter) => letter === typed[0])
    const word = again ? typed[0]! : typed
    const count = props.options.length
    const from = again ? focusedIndex.value + 1 : Math.max(0, focusedIndex.value)
    for (let step = 0; step < count; step++) {
        const index = (from + step) % count
        if (labelOf(props.options[index]!).toLocaleLowerCase().startsWith(word)) return move(index)
    }
}

function onKeydown(event: KeyboardEvent) {
    if (props.disabled) return
    switch (event.key) {
        case 'ArrowDown':
            event.preventDefault()
            if (!open.value) show()
            else move(focusedIndex.value + 1)
            break
        case 'ArrowUp':
            event.preventDefault()
            if (!open.value) show()
            else move(focusedIndex.value - 1)
            break
        case 'Home':
            if (open.value && !props.filter) {
                event.preventDefault()
                move(0)
            }
            break
        case 'End':
            if (open.value && !props.filter) {
                event.preventDefault()
                move(visibleOptions.value.length - 1)
            }
            break
        case 'Enter': {
            event.preventDefault()
            const option = visibleOptions.value[focusedIndex.value]
            if (open.value && option) choose(option)
            else if (open.value) hide()
            else show()
            break
        }
        case ' ':
            // In the filter box a space is just text.
            if (event.target === filterInput.value) break
            event.preventDefault()
            if (!open.value) show()
            else if (visibleOptions.value[focusedIndex.value]) choose(visibleOptions.value[focusedIndex.value]!)
            break
        case 'Escape':
            if (open.value) {
                event.preventDefault()
                event.stopPropagation()
                hide()
            }
            break
        case 'Tab':
            hide(false)
            break
        case 'Delete':
        case 'Backspace':
            if (!open.value && props.showClear && hasValue.value) {
                event.preventDefault()
                clear()
            }
            break
        default:
            if (event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey || event.target === filterInput.value) break
            event.preventDefault()
            if (props.filter) show().then(() => { query.value = event.key })
            else if (props.options.length) typeAhead(event.key)
    }
}

function onDocumentPointerDown(event: PointerEvent) {
    const target = event.target as Node
    if (root.value?.contains(target) || overlay.value?.contains(target)) return
    hide(false)
}

function onWindowChange(event: Event) {
    // Not for the list's own scroll.
    if (event.target instanceof Node && overlay.value?.contains(event.target)) return
    place()
}

watch(open, (isOpen) => {
    onViewChange(onWindowChange, isOpen)
    if (isOpen) {
        document.addEventListener('pointerdown', onDocumentPointerDown, true)
    } else {
        document.removeEventListener('pointerdown', onDocumentPointerDown, true)
    }
})

watch(query, () => {
    focusedIndex.value = visibleOptions.value.length > 0 ? 0 : -1
})
watch(visibleOptions, place, { flush: 'post' })

// Teleport only after mount, so the server-rendered HTML and hydration agree.
onMounted(() => { mounted.value = true })
onBeforeUnmount(() => hide(false))
</script>

<template>
    <div
        ref="root"
        data-ui="select"
        class="relative inline-flex cursor-pointer select-none rounded-lg border bg-control-field shadow-[0_1px_2px_0_rgba(18,18,23,0.05)] transition-[background-color,color,border-color,outline-color,box-shadow] duration-200"
        :class="[
            invalid ? 'border-control-invalid' : open ? 'border-control-accent-text' : 'border-control-border focus-within:border-control-accent-text hover:border-control-border-hover',
            disabled ? 'cursor-default bg-control-track opacity-100' : '',
            rootClass,
        ]"
        :style="rootStyle"
        @click="open ? hide() : show()"
    >
        <span
            v-bind="controlAttrs"
            :id="id"
            ref="combobox"
            data-ui="select-label"
            role="combobox"
            :tabindex="disabled ? -1 : 0"
            aria-haspopup="listbox"
            :aria-expanded="open"
            :aria-controls="open ? listId : undefined"
            :aria-activedescendant="open && !filter && focusedIndex >= 0 ? optionId(focusedIndex) : undefined"
            :aria-invalid="invalid || undefined"
            :aria-disabled="disabled || undefined"
            class="block w-[1%] flex-auto overflow-hidden text-ellipsis whitespace-nowrap px-3 py-2 leading-normal outline-none"
            :class="selected ? 'text-white' : invalid ? 'text-control-danger' : 'text-control-muted'"
            @keydown="onKeydown"
        >{{ selected ? labelOf(selected) : (placeholder ?? '\u00a0') }}</span>
        <button
            v-if="showClear && hasValue && !disabled"
            type="button"
            tabindex="-1"
            aria-label="Clear selection"
            data-ui="select-clear"
            class="flex w-4 shrink-0 cursor-pointer items-center justify-center self-center text-control-muted"
            @click.stop="clear"
        >
            <svg viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true">
                <path d="M2.5 2.5l9 9m0-9l-9 9" />
            </svg>
        </button>
        <span data-ui="select-dropdown" aria-hidden="true" class="flex w-10 shrink-0 items-center justify-center rounded-r-lg text-control-muted">
            <svg viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" class="size-4">
                <path d="M1.8 4.5L7 9.7l5.2-5.2" />
            </svg>
        </span>

        <Teleport v-if="mounted" to="body">
            <div
                v-if="open"
                ref="overlay"
                data-ui="select-overlay"
                class="absolute z-[1103] flex w-max max-w-[calc(100vw-1rem)] cursor-default flex-col rounded-lg border border-control-track bg-control-overlay text-base leading-normal text-white shadow-[0_4px_6px_-1px_rgba(0,0,0,0.1),0_2px_4px_-2px_rgba(0,0,0,0.1)]"
                :style="{ top: `${position.top}px`, left: `${position.left}px`, minWidth: `${position.minWidth}px`, maxHeight: `${position.maxHeight}px` }"
                @click.stop
            >
                <div v-if="filter" data-ui="select-header" class="px-4 pb-1 pt-2">
                    <div class="relative">
                        <input
                            ref="filterInput"
                            v-model="query"
                            data-ui="select-filter"
                            type="text"
                            autocomplete="off"
                            role="searchbox"
                            aria-label="Filter options"
                            :aria-controls="listId"
                            :aria-activedescendant="focusedIndex >= 0 ? optionId(focusedIndex) : undefined"
                            class="w-full appearance-none rounded-lg border border-control-border bg-control-field py-2 pl-3 pr-10 text-base leading-normal text-white shadow-[0_1px_2px_0_rgba(18,18,23,0.05)] outline-none transition-[border-color] duration-200 placeholder:text-control-muted hover:border-control-border-hover focus:border-control-accent-text"
                            @keydown="onKeydown"
                        />
                        <svg data-ui="select-filter-icon" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="pointer-events-none absolute right-3 top-1/2 -mt-2 size-4 text-control-muted">
                            <path d="M9.6 9.6l3.8 3.8M11.4 6a5.4 5.4 0 11-10.8 0 5.4 5.4 0 0110.8 0z" />
                        </svg>
                    </div>
                </div>
                <div ref="listContainer" data-ui="select-list-container" class="max-h-56 min-h-0 overflow-y-auto">
                    <ul :id="listId" data-ui="select-list" role="listbox" class="m-0 flex list-none flex-col gap-0.5 p-1">
                        <li
                            v-for="(option, index) in visibleOptions"
                            :id="optionId(index)"
                            :key="String(valueOf(option))"
                            data-ui="select-option"
                            role="option"
                            :aria-selected="valueOf(option) === model"
                            :data-focused="index === focusedIndex || undefined"
                            class="relative flex cursor-pointer items-center rounded-sm [overflow-wrap:anywhere] px-3 py-2 transition-colors duration-200"
                            :class="valueOf(option) === model
                                ? (index === focusedIndex ? 'bg-control-accent text-white' : 'bg-control-accent/60 text-white')
                                : (index === focusedIndex ? 'bg-control-secondary-hover text-white' : 'text-white hover:bg-control-secondary-hover')"
                            @mousemove="focusedIndex = index"
                            @click="choose(option)"
                        >
                            {{ labelOf(option) }}
                        </li>
                        <li v-if="visibleOptions.length === 0" role="option" aria-disabled="true" class="px-3 py-2 text-white">
                            {{ options.length === 0 ? emptyText : 'No results found' }}
                        </li>
                    </ul>
                </div>
            </div>
        </Teleport>
    </div>
</template>
