<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/PageHeader.vue'
import AnimeCard from '@/Components/AnimeCard.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import FilterSidebar from '@/Components/FilterSidebar.vue'
import EmptyState from '@/Components/EmptyState.vue'
import SortBar from '@/Components/SortBar.vue'
import PaginationBar, { numbered, paged } from '@/Components/PaginationBar.vue'
import { filterChips } from '@/lib/browseOptions'
import { useBrowseFilters } from '@/composables/useBrowseFilters'
import type { BrowseCard, BrowseFilters, FilterOption } from '@/types/anime'
import type { PaginatedResponse } from '@/types/api'

defineOptions({ layout: AppLayout })

const props = defineProps<{
    /** What the search was probably meant to be, when nothing has these words. */
    suggestion: string | null
    studio: FilterOption | null
    anime: Pick<PaginatedResponse<BrowseCard>, 'data' | 'meta'>
}>()

const { filters, multi, applyFilters, clearFilters } = useBrowseFilters()

// The server doesn't know the saved view, so the page starts as a grid on both sides.
const viewMode = ref<'grid' | 'list'>('grid')
onMounted(() => {
    if (localStorage.getItem('browse_view') === 'list') viewMode.value = 'list'
})

function setViewMode(mode: 'grid' | 'list') {
    viewMode.value = mode
    localStorage.setItem('browse_view', mode)
}

const chips = computed(() => filterChips(filters, props.studio))
const hasActiveFilters = computed(() => !!(filters.search || chips.value.length))

function changeFilters(changed: Partial<BrowseFilters>) {
    Object.assign(filters, changed)
    applyFilters()
}

function updateSort(sort: string | undefined) {
    filters.sort = sort
    applyFilters()
}

let searchDebounce: ReturnType<typeof setTimeout> | null = null
function onSearchInput() {
    if (searchDebounce) {
        clearTimeout(searchDebounce)
    }
    searchDebounce = setTimeout(() => {
        applyFilters()
    }, 400)
}

function onSearchSubmit() {
    if (searchDebounce) {
        clearTimeout(searchDebounce)
        searchDebounce = null
    }
    applyFilters()
}

const showMobileFilters = ref(false)
</script>

<template>
    <Head :title="numbered('Browse &amp; Search Anime', anime.meta.current_page)">
        <meta name="description" content="Browse, search and discover anime by title, genre, format, season, and more on AniTrack." />
        <link rel="canonical" :href="paged(route('anime.index'), anime.meta.current_page)" />
    </Head>

    <PageHeader title="Browse anime" class="mb-4" />

    <div class="mb-6">
        <form @submit.prevent="onSearchSubmit">
            <div class="relative">
                <input
                    v-model="filters.search"
                    type="search"
                    aria-label="Search by title"
                    placeholder="Search by title..."
                    class="w-full rounded-lg border border-control-border bg-gray-900 px-4 py-3 text-gray-200 placeholder-gray-400 outline-none transition focus:border-primary-400 focus:ring-1 focus:ring-primary-400"
                    @input="onSearchInput"
                />
            </div>
        </form>
    </div>

    <div class="flex gap-6">
        <!-- Filter Sidebar (desktop) -->
        <aside class="hidden w-56 shrink-0 lg:block">
            <div class="sticky top-20">
                <h2 class="mb-4 text-sm font-semibold uppercase tracking-wider text-gray-400">Filters</h2>
                <FilterSidebar
                    :filters="filters"
                    :can-clear="hasActiveFilters"
                    :studio="studio"
                    :multi="multi"
                    @change="changeFilters"
                    @clear="clearFilters"
                />
            </div>
        </aside>

        <!-- Main content -->
        <div class="min-w-0 flex-1">
            <!-- Mobile filter toggle -->
            <div class="mb-4 flex flex-wrap items-center gap-2 lg:hidden">
                <AppButton
                    size="small"
                    severity="secondary"
                    outlined
                    :aria-expanded="showMobileFilters"
                    :label="`Filters${chips.length ? ` (${chips.length})` : ''}`"
                    @click="showMobileFilters = !showMobileFilters"
                />
                <button
                    v-for="chip in chips"
                    :key="chip.label"
                    type="button"
                    class="rounded-full border border-primary-400 bg-primary-500/10 px-3 py-1.5 text-xs text-primary-300"
                    :aria-label="`Remove filter ${chip.label}`"
                    @click="changeFilters(chip.without)"
                >
                    {{ chip.label }} <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <!-- Mobile filters -->
            <div v-if="showMobileFilters" class="mb-4 rounded-lg border border-gray-800 p-4 lg:hidden">
                <FilterSidebar
                    :filters="filters"
                    :can-clear="hasActiveFilters"
                    :studio="studio"
                    :multi="multi"
                    @change="changeFilters"
                    @clear="clearFilters"
                />
            </div>

            <SortBar
                :sort="filters.sort"
                :total="anime.meta.total"
                :view-mode="viewMode"
                @update:sort="updateSort"
                @update:view-mode="setViewMode"
            />

            <div class="mt-4">
                <div
                    v-if="anime.data.length"
                    :class="viewMode === 'grid'
                        ? 'grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-4 xl:grid-cols-6 2xl:grid-cols-7'
                        : 'space-y-3'"
                >
                    <AnimeCard
                        v-for="(item, index) in anime.data"
                        :key="item.id ?? item.anilist_id"
                        :anime="item"
                        :view-mode="viewMode"
                        :eager="index < 2"
                    />
                </div>
                <EmptyState
                    v-else-if="suggestion"
                    title="No anime found"
                    :text="`Nothing matches &quot;${filters.search}&quot;.`"
                    :action="`Did you mean &quot;${suggestion}&quot;?`"
                    @action="changeFilters({ search: suggestion })"
                />
                <EmptyState
                    v-else-if="filters.search && !chips.length"
                    title="No anime found"
                    :text="`Nothing matches &quot;${filters.search}&quot;.`"
                    action="Clear search"
                    @action="changeFilters({ search: undefined })"
                />
                <EmptyState
                    v-else
                    title="No anime found"
                    :text="hasActiveFilters ? 'Nothing matches your search and filters.' : undefined"
                    :action="hasActiveFilters ? 'Clear all filters' : undefined"
                    @action="clearFilters"
                />
            </div>

            <div class="mt-8">
                <PaginationBar
                    :current-page="anime.meta.current_page"
                    :last-page="anime.meta.last_page"
                    :total="anime.meta.total"
                />
            </div>
        </div>
    </div>
</template>
