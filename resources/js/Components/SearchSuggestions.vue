<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import type { AnimeCard } from '@/types/anime'
import EmptyState from '@/Components/EmptyState.vue'
import { useAnimeSearch } from '@/composables/useAnimeSearch'

// The list under SearchBar (card 6670). Focus stays in the box: it asks `move()` for the
// arrow keys and reads `activeId` for aria-activedescendant.
const props = defineProps<{
    id: string
    query: string
}>()

const activeId = defineModel<string>('activeId')

// Starts empty, so the first letters wait for the typing to pause like the rest do.
const words = ref('')
const { results, total, isLoading, isError, retry } = useAnimeSearch(words)
watch(() => props.query, (query) => { words.value = query }, { immediate: true })

const list = ref<HTMLElement | null>(null)
const optionId = (index: number) => `${props.id}-${index}`
const count = computed(() => results.value.length + (total.value > 5 && results.value.length ? 1 : 0))

// Other results: nothing is picked yet, so Enter means "search for these words" again.
watch([results, () => props.query], () => { activeId.value = undefined })

function move(step: 1 | -1) {
    if (!count.value) return
    const now = activeId.value ? Number(activeId.value.slice(props.id.length + 1)) : (step === 1 ? -1 : count.value)
    // One step past either end is the box itself.
    const next = now + step
    activeId.value = next < 0 || next >= count.value ? undefined : optionId(next)
    nextTick(() => list.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }))
}
defineExpose({ move })

function displayTitle(anime: AnimeCard): string {
    return anime.title_english || anime.title_romaji
}

function animeUrl(anime: AnimeCard): string {
    if (anime.slug) {
        return route('anime.show', { anime: anime.slug })
    }
    if (anime.anilist_id) {
        return route('anime.show.anilist', { anilistId: anime.anilist_id })
    }
    return '#'
}
</script>

<template>
    <!-- mousedown.prevent keeps the focus in the box while a result is pressed. -->
    <div
        :id="id"
        ref="list"
        :role="results.length ? 'listbox' : undefined"
        :aria-label="results.length ? 'Search results' : undefined"
        class="absolute left-0 right-0 top-full z-50 mt-1 max-h-96 overflow-y-auto rounded-lg border border-gray-700 bg-gray-900 text-left shadow-xl"
        @mousedown.prevent
    >
        <div v-if="isLoading" role="status" class="p-4 text-center text-sm text-gray-500">
            Searching...
        </div>
        <EmptyState v-else-if="isError" failed @action="retry" />
        <EmptyState v-else-if="results.length === 0" title="No results found" :text="`Nothing matches &quot;${query}&quot;.`" />
        <template v-else>
            <Link
                v-for="(anime, index) in results"
                :id="optionId(index)"
                :key="anime.id ?? anime.anilist_id"
                role="option"
                tabindex="-1"
                :aria-selected="activeId === optionId(index)"
                :href="animeUrl(anime)"
                class="flex items-center gap-3 px-4 py-2.5 transition hover:bg-gray-800 aria-selected:bg-gray-800"
            >
                <img
                    v-if="anime.cover_image_medium"
                    :src="anime.cover_image_medium"
                    alt=""
                    class="h-12 w-8 rounded object-cover"
                />
                <div v-else class="h-12 w-8 rounded bg-gray-800" />
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm text-gray-200">{{ displayTitle(anime) }}</p>
                    <p class="text-xs text-gray-500">
                        <span v-if="anime.format">{{ anime.format.replace(/_/g, ' ') }}</span>
                        <span v-if="anime.season_year"> &middot; {{ anime.season_year }}</span>
                    </p>
                </div>
                <span v-if="anime.average_score" class="text-xs text-gray-400">
                    {{ anime.average_score.toFixed(1) }}
                </span>
            </Link>
            <Link
                v-if="total > 5"
                :id="optionId(results.length)"
                role="option"
                tabindex="-1"
                :aria-selected="activeId === optionId(results.length)"
                :href="route('anime.index') + '?filter%5Bsearch%5D=' + encodeURIComponent(query)"
                class="block border-t border-gray-800 px-4 py-2.5 text-center text-sm text-primary-400 transition hover:bg-gray-800 aria-selected:bg-gray-800"
            >
                View all {{ total }} results
            </Link>
        </template>
    </div>
</template>
