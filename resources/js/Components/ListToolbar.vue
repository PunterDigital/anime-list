<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { LIST_SORTS, type ListTab } from '@/composables/useListView'
import type { ListStatus, ListViewMode } from '@/types'
import { LIST_STATUS_DOTS, LIST_STATUS_LABELS, LIST_STATUSES } from '@/types'

/** The tabs, search, sort, view switch and genres above a list, on My List and the public list (card 6712). */
const props = defineProps<{
    counts: Partial<Record<ListTab, number>>
    /** How many titles the tab and the filters leave. */
    matching: number
    allGenres: string[]
}>()

const status = defineModel<ListTab>('status', { required: true })
const sort = defineModel<string>('sort', { required: true })
const text = defineModel<string>('text', { required: true })
const genres = defineModel<string[]>('genres', { required: true })
const viewMode = defineModel<ListViewMode>('viewMode', { required: true })

const tabs = computed(() => (['all', ...LIST_STATUSES] as ListTab[]).map(key => ({
    key,
    label: key === 'all' ? 'All' : LIST_STATUS_LABELS[key],
    count: props.counts[key] ?? 0,
})))

const total = computed(() => props.counts.all ?? 0)
const amount = computed(() => {
    const titles = total.value === 1 ? 'title' : 'titles'
    return props.matching === total.value ? `${total.value} ${titles}` : `${props.matching} of ${total.value} ${titles}`
})

const views: { mode: ListViewMode; label: string; icon: string }[] = [
    { mode: 'card', label: 'Grid', icon: 'M3 3h6v6H3V3zm8 0h6v6h-6V3zm-8 8h6v6H3v-6zm8 0h6v6h-6v-6z' },
    { mode: 'compact', label: 'Rows', icon: 'M3 3h4v6H3V3zm6 1h8v1.5H9V4zm0 3h5v1.5H9V7zM3 11h4v6H3v-6zm6 1h8v1.5H9V12zm0 3h5v1.5H9V15z' },
    { mode: 'table', label: 'Table', icon: 'M2 3h16v14H2V3zm1.5 4.5v2.3h4V7.5zm5.5 0v2.3h3V7.5zm4.5 0v2.3h3V7.5zm-10 3.8v2.2h4v-2.2zm5.5 0v2.2h3v-2.2zm4.5 0v2.2h3v-2.2z' },
]

function toggleGenre(genre: string) {
    genres.value = genres.value.includes(genre)
        ? genres.value.filter(g => g !== genre)
        : [...genres.value, genre]
}

// The chosen tab is in view, also when the page opens on one further along (card 6711).
const tabRow = ref<HTMLElement | null>(null)
const genreRow = ref<HTMLElement | null>(null)

function showChosen(row: HTMLElement | null) {
    const chosen = row?.querySelector<HTMLElement>('[aria-pressed="true"]')
    if (row && chosen) row.scrollLeft = chosen.offsetLeft - (row.clientWidth - chosen.offsetWidth) / 2
}

onMounted(() => {
    showChosen(tabRow.value)
    showChosen(genreRow.value)
})
watch(status, () => nextTick(() => showChosen(tabRow.value)))
</script>

<template>
    <div class="space-y-2.5 sm:space-y-3">
        <div ref="tabRow" class="relative flex items-center gap-1 overflow-x-auto border-b border-gray-800">
            <button
                v-for="t in tabs"
                :key="t.key"
                type="button"
                class="flex min-h-10 items-center gap-1.5 whitespace-nowrap border-b-2 px-3.5 text-sm transition"
                :class="status === t.key
                    ? 'border-primary-400 font-medium text-primary-400'
                    : 'border-transparent text-gray-400 hover:text-gray-200'"
                :aria-pressed="status === t.key"
                @click="status = t.key"
            >
                <span v-if="t.key !== 'all'" class="h-1.5 w-1.5 rounded-full" :class="LIST_STATUS_DOTS[t.key as ListStatus]" />
                {{ t.label }}
                <span class="font-mono text-[11px] text-gray-400">{{ t.count }}</span>
            </button>
        </div>

        <!-- Phones: search and sort, then the count and the view. Wider: one line. -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex h-10 min-w-0 flex-1 basis-36 items-center gap-2 rounded-lg border border-control-border bg-control-field px-3 text-gray-400 focus-within:border-control-accent-text sm:h-9 sm:max-w-[340px]">
                <svg viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5 shrink-0" aria-hidden="true">
                    <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd" />
                </svg>
                <input
                    v-model="text"
                    type="text"
                    aria-label="Search this list"
                    placeholder="Search this list…"
                    class="w-full min-w-0 border-0 bg-transparent p-0 text-base text-gray-100 outline-none placeholder:text-gray-400 focus:ring-0 sm:text-sm"
                />
            </div>

            <select
                v-model="sort"
                aria-label="Sort"
                class="h-10 min-w-0 max-w-[50%] rounded-lg border border-control-border bg-control-field px-2 py-0 text-base text-gray-300 sm:h-9 sm:text-sm"
            >
                <option v-for="option in LIST_SORTS" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>

            <div class="flex w-full items-center justify-between gap-3 sm:ml-auto sm:w-auto">
                <p role="status" class="text-sm text-gray-400" data-test="list-amount">{{ amount }}</p>
                <div class="flex overflow-hidden rounded-lg border border-control-border bg-control-field" role="group" aria-label="View">
                    <button
                        v-for="v in views"
                        :key="v.mode"
                        type="button"
                        class="flex h-9 min-w-11 items-center justify-center gap-1.5 border-l border-control-border px-2.5 text-sm transition first:border-l-0"
                        :class="viewMode === v.mode ? 'bg-gray-700 text-gray-100' : 'text-gray-400 hover:text-gray-200'"
                        :aria-pressed="viewMode === v.mode"
                        @click="viewMode = v.mode"
                    >
                        <svg viewBox="0 0 20 20" fill="currentColor" fill-rule="evenodd" class="h-4 w-4" aria-hidden="true"><path :d="v.icon" /></svg>
                        <span class="max-sm:sr-only">{{ v.label }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- One line that scrolls sideways on phones -->
        <div
            v-if="allGenres.length > 0"
            ref="genreRow"
            role="group"
            aria-label="Genres"
            class="relative flex gap-1.5 max-sm:-mx-4 max-sm:overflow-x-auto max-sm:px-4 max-sm:[scrollbar-width:none] sm:flex-wrap"
        >
            <button
                v-for="g in allGenres"
                :key="g"
                type="button"
                class="h-8 shrink-0 rounded-full border px-3 text-xs transition sm:h-7"
                :class="genres.includes(g)
                    ? 'border-primary-400 bg-primary-400/10 text-primary-300'
                    : 'border-gray-700 bg-gray-800 text-gray-300 hover:border-gray-600 hover:text-gray-100'"
                :aria-pressed="genres.includes(g)"
                @click="toggleGenre(g)"
            >
                {{ g }}
            </button>
            <button
                v-if="genres.length"
                type="button"
                class="h-8 shrink-0 rounded-full border border-dashed border-gray-600 px-3 text-xs text-gray-400 hover:text-gray-200 sm:h-7"
                @click="genres = []"
            >
                Clear
            </button>
        </div>
    </div>
</template>
