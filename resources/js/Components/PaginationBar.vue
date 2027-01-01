<script lang="ts">
/** "Voice Actors - Page 3": the browser's title from page 2 on (card 6693). */
export const numbered = (title: string, page: number) => (page > 1 ? `${title} - Page ${page}` : title)
/** Every page is its own address for search engines; page 1 has no number. */
export const paged = (url: string, page: number) => (page > 1 ? `${url}?page=${page}` : url)
</script>

<script setup lang="ts">
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

const props = defineProps<{
    currentPage: number
    lastPage: number
    total: number
    headers?: Record<string, string>
}>()

const page = usePage()

/** Real links (card 6693), with the filters of this address. */
function href(number: number) {
    const [path, query] = page.url.split('?')
    const params = new URLSearchParams(query)
    if (number > 1) params.set('page', String(number))
    else params.delete('page')
    return params.size ? `${path}?${params}` : path!
}

// The first, the last and two around this one; null is a gap.
const numbers = computed(() => {
    const pages: (number | null)[] = []
    for (let n = 1; n <= props.lastPage; n++) {
        if (n === 1 || n === props.lastPage || Math.abs(n - props.currentPage) <= 2) pages.push(n)
        else if (pages[pages.length - 1] !== null) pages.push(null)
    }
    return pages
})

const item = 'rounded-lg px-2.5 py-2 text-sm transition sm:px-3'
const link = `${item} text-gray-400 hover:bg-gray-800`
</script>

<template>
    <nav v-if="lastPage > 1" aria-label="Pages" class="flex flex-wrap items-center justify-center gap-1">
        <Link v-if="currentPage > 1" :href="href(currentPage - 1)" :headers="headers" preserve-state rel="prev" :class="link">Prev</Link>
        <span v-else aria-disabled="true" :class="item" class="text-gray-400 opacity-30">Prev</span>
        <template v-for="(number, index) in numbers" :key="number ?? `gap-${index}`">
            <span v-if="number === null" class="px-1 text-gray-400">&hellip;</span>
            <Link
                v-else
                :href="href(number)"
                :headers="headers"
                preserve-state
                :aria-label="`Page ${number}`"
                :aria-current="number === currentPage ? 'page' : undefined"
                :class="number === currentPage ? `${item} bg-primary-600 text-white` : link"
            >
                {{ number }}
            </Link>
        </template>
        <Link v-if="currentPage < lastPage" :href="href(currentPage + 1)" :headers="headers" preserve-state rel="next" :class="link">Next</Link>
        <span v-else aria-disabled="true" :class="item" class="text-gray-400 opacity-30">Next</span>
    </nav>
</template>
