<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, onUpdated, ref } from 'vue'

/**
 * A sideways row of cards without a scroll bar (card 8017). Swiping, a trackpad and the keyboard
 * scroll it as usual; with a mouse there are two arrows. The fade at an edge says there is more.
 */
defineProps<{
    /** What the row holds, for the names of the arrows. */
    label: string
    as?: 'div' | 'ul'
}>()

const row = ref<HTMLElement | null>(null)
const more = ref({ before: false, after: false })

// Not Tailwind's mask classes: they add 1.4 KB of CSS to every page.
const fade = computed(() => {
    const { before, after } = more.value
    return before || after
        ? { maskImage: `linear-gradient(to right, transparent, #000 ${before ? '3rem' : '0'}, #000 calc(100% - ${after ? '3rem' : '0px'}), transparent)` }
        : undefined
})

function measure() {
    const el = row.value
    if (!el) return
    // Zoomed browsers scroll to fractions of a pixel.
    const before = el.scrollLeft > 1
    const after = el.scrollLeft + el.clientWidth < el.scrollWidth - 1
    if (before !== more.value.before || after !== more.value.after) more.value = { before, after }
}

/** Almost a screen, so the last card you saw is still there. */
function move(direction: 1 | -1) {
    row.value?.scrollBy({
        left: direction * row.value.clientWidth * 0.85,
        behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
    })
}

let resized: ResizeObserver | null = null
onMounted(() => {
    measure()
    resized = new ResizeObserver(measure)
    resized.observe(row.value!)
})
onUpdated(measure)
onBeforeUnmount(() => resized?.disconnect())
</script>

<template>
    <div class="relative">
        <!-- scroll-px: a card that gets the keyboard focus stops clear of the fade. -->
        <component
            :is="as ?? 'div'"
            ref="row"
            class="flex scroll-px-12 gap-4 overflow-x-auto pb-4 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
            :style="fade"
            @scroll.passive="measure"
        >
            <slot />
        </component>

        <!-- Not in the tab order: the keyboard goes through the cards themselves. At its end an arrow
             is off and out of sight, but stays, so a second press never lands on the card below it. -->
        <template v-if="more.before || more.after">
            <button
                v-for="side in (['before', 'after'] as const)"
                :key="side"
                type="button"
                tabindex="-1"
                class="absolute top-[7.7rem] hidden h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full border border-control-border bg-gray-900 text-gray-100 shadow-lg shadow-black/50 transition hover:border-primary-400 hover:text-primary-400 aria-disabled:opacity-0 pointer-fine:flex"
                :class="side === 'before' ? '-left-3' : '-right-3'"
                :aria-label="`${side === 'before' ? 'Previous' : 'Next'}: ${label}`"
                :aria-disabled="!more[side] || undefined"
                @click="move(side === 'before' ? -1 : 1)"
            >
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" :d="side === 'before' ? 'M15 19l-7-7 7-7' : 'M9 5l7 7-7 7'" />
                </svg>
            </button>
        </template>
    </div>
</template>
