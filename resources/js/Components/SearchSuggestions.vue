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
const { answer, isLoading, isError, retry } = useAnimeSearch(words)
watch(() => props.query, (query) => { words.value = query }, { immediate: true })

interface Option { href: string, name: string, anime?: AnimeCard, all?: boolean }
interface Group { label: string, options: Option[] }

const SHOWN = 8

const groups = computed<Group[]>(() => {
    const found = answer.value
    if (!found) return []
    const anime: Option[] = (found.data.length ? found.data : found.close ?? []).slice(0, SHOWN)
        .map((item) => ({ href: animeUrl(item), name: displayTitle(item), anime: item }))
    if (found.total > SHOWN) {
        const href = `${route('anime.index')}?filter%5Bsearch%5D=${encodeURIComponent(found.query)}`
        anime.push({ href, name: `View all ${found.total.toLocaleString('en-US')} results`, all: true })
    }
    const names = [['Studios', found.studios], ['People', found.people]]
        .map(([label, list]) => ({ label, options: ((list ?? []) as { name: string, url: string }[]).map(({ name, url }) => ({ href: url, name })) }) as Group)
    const all = [{ label: 'Anime', options: anime }, ...names]
    // "Kyoto Animation": the studio itself before the anime with those words in their titles.
    const typed = found.query.toLowerCase()
    const isName = names.some((group) => group.options.some(({ name }) => name.toLowerCase() === typed || (typed.length > 5 && name.toLowerCase().startsWith(typed))))
    if (isName) all.push(all.shift()!)
    return all.filter((group) => group.options.length)
})
const options = computed(() => groups.value.flatMap((group) => group.options))
const optionId = (option: Option) => `${props.id}-${options.value.indexOf(option)}`

// Other results: nothing is picked yet, so Enter means "search for these words" again.
watch([options, () => props.query], () => { activeId.value = undefined })

function move(step: 1 | -1) {
    const count = options.value.length
    if (!count) return
    const now = activeId.value ? Number(activeId.value.slice(props.id.length + 1)) : (step === 1 ? -1 : count)
    // One step past either end is the box itself.
    const next = options.value[now + step]
    activeId.value = next && optionId(next)
    nextTick(() => list.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }))
}
defineExpose({ move })

const list = ref<HTMLElement | null>(null)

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
        :role="options.length ? 'listbox' : undefined"
        :aria-label="options.length ? 'Search results' : undefined"
        class="absolute left-0 right-0 top-full z-50 mt-1 max-h-96 overflow-y-auto rounded-lg border border-gray-700 bg-gray-900 text-left shadow-xl"
        @mousedown.prevent
    >
        <div v-if="isLoading" role="status" class="p-4 text-center text-sm text-gray-500">
            Searching...
        </div>
        <EmptyState v-else-if="isError" failed @action="retry" />
        <EmptyState v-else-if="!options.length" title="No results found" :text="`Nothing matches &quot;${query}&quot;.`" />
        <template v-else>
            <p v-if="answer?.suggestion" role="status" class="border-b border-gray-800 px-4 py-2.5 text-sm text-gray-300">
                No results for "{{ query }}". Did you mean {{ answer.suggestion }}?
            </p>
            <div v-for="group in groups" :key="group.label" role="group" :aria-label="group.label">
                <p v-if="group.label !== 'Anime' || groups[0] !== group" aria-hidden="true" class="px-4 pb-1 pt-3 text-xs font-medium uppercase tracking-wider text-gray-400">{{ group.label }}</p>
                <Link
                    v-for="option in group.options"
                    :id="optionId(option)"
                    :key="option.href"
                    role="option"
                    tabindex="-1"
                    :aria-selected="activeId === optionId(option)"
                    :href="option.href"
                    class="flex items-center gap-3 px-4 py-2.5 text-sm transition hover:bg-gray-800 aria-selected:bg-gray-800"
                    :class="option.all ? 'justify-center border-t border-gray-800 text-primary-400' : 'text-gray-200'"
                >
                    <template v-if="option.anime">
                        <img
                            v-if="option.anime.cover_image_medium"
                            :src="option.anime.cover_image_medium"
                            alt=""
                            class="h-12 w-8 rounded object-cover"
                        />
                        <div v-else class="h-12 w-8 rounded bg-gray-800" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate">{{ option.name }}</p>
                            <p class="text-xs text-gray-500">
                                <span v-if="option.anime.format">{{ option.anime.format.replace(/_/g, ' ') }}</span>
                                <span v-if="option.anime.season_year"> &middot; {{ option.anime.season_year }}</span>
                            </p>
                        </div>
                        <span v-if="option.anime.average_score" class="text-xs text-gray-400">
                            {{ option.anime.average_score.toFixed(1) }}
                        </span>
                    </template>
                    <template v-else>{{ option.name }}</template>
                </Link>
            </div>
        </template>
    </div>
</template>
