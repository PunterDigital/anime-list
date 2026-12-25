<script setup lang="ts">
import AppSelect from '@/Components/ui/AppSelect.vue'
import { computed, onMounted, ref, shallowRef } from 'vue'
import { formatOptions, seasonOptions, statusOptions } from '@/lib/browseOptions'
import { useFilterOptions } from '@/composables/useFilterOptions'
import type MultiFilters from '@/Components/MultiFilters.vue'
import type { BrowseFilters, FilterOption } from '@/types/anime'

const props = defineProps<{
    filters: BrowseFilters
    canClear: boolean
    /** Several values per filter (the multi-filters flag). */
    multi: boolean
    /** The studio that is on: its name is known before the whole list is here. */
    studio: FilterOption | null
}>()

const root = ref<HTMLElement | null>(null)
const { genres, studios, failed, retry } = useFilterOptions(root)
const listStatus = computed(() => (failed.value ? "This didn't load. Close and open it to try again." : 'Loading…'))

// Until the lists are here, a filter that is already on still shows that it is.
const genreOptions = computed<FilterOption[]>(() => genres.value
    ?? props.filters.genre.map((name) => ({ id: name, name })))
const studioOptions = computed<FilterOption[]>(() => studios.value
    ?? (props.studio ? [props.studio] : []))

// If the download fails, the filters with one value stay.
const several = shallowRef<typeof MultiFilters>()
const waiting = ref(props.multi)
onMounted(async () => {
    if (props.multi) several.value = (await import('@/Components/MultiFilters.vue').catch(() => null))?.default
    waiting.value = false
})

function retryIfFailed() {
    if (failed.value) retry()
}

const emit = defineEmits<{
    change: [changed: Partial<BrowseFilters>]
    clear: []
}>()

const currentYear = new Date().getFullYear()
const yearOptions = Array.from({ length: currentYear - 1939 }, (_, i) => ({
    id: currentYear + 1 - i,
    name: String(currentYear + 1 - i),
}))

const single = computed(() => !several.value && !waiting.value)

function set(name: keyof BrowseFilters, value: unknown) {
    emit('change', { [name]: value || undefined })
}

/** The single lists: the address still holds a list, of one. */
function setOne(name: 'format' | 'status' | 'genre', value: unknown) {
    emit('change', { [name]: value ? [value] : [] })
}
</script>

<template>
    <div ref="root" class="space-y-4">
        <component
            :is="several"
            v-if="several"
            :filters="filters"
            :genres="genreOptions"
            :years="yearOptions"
            :failed="failed"
            @change="$emit('change', $event)"
            @retry="retry"
        />
        <div v-else-if="waiting" role="status" class="h-96 text-sm text-gray-400">Loading…</div>
        <div v-if="single">
            <label class="mb-1.5 block text-xs font-medium uppercase tracking-wider text-gray-400">Format</label>
            <AppSelect
                aria-label="Format"
                :model-value="filters.format[0]"
                :options="formatOptions"
                option-label="name"
                option-value="id"
                placeholder="Any"
                show-clear
                class="w-full"
                @update:model-value="setOne('format', $event)"
            />
        </div>

        <div v-if="single">
            <label class="mb-1.5 block text-xs font-medium uppercase tracking-wider text-gray-400">Status</label>
            <AppSelect
                aria-label="Status"
                :model-value="filters.status[0]"
                :options="statusOptions"
                option-label="name"
                option-value="id"
                placeholder="Any"
                show-clear
                class="w-full"
                @update:model-value="setOne('status', $event)"
            />
        </div>

        <div>
            <label class="mb-1.5 block text-xs font-medium uppercase tracking-wider text-gray-400">Season</label>
            <AppSelect
                aria-label="Season"
                :model-value="filters.season"
                :options="seasonOptions"
                option-label="name"
                option-value="id"
                placeholder="Any"
                show-clear
                class="w-full"
                @update:model-value="set('season', $event)"
            />
        </div>

        <div v-if="single">
            <label class="mb-1.5 block text-xs font-medium uppercase tracking-wider text-gray-400">Year</label>
            <AppSelect
                aria-label="Year"
                :model-value="filters.season_year"
                :options="yearOptions"
                option-label="name"
                option-value="id"
                placeholder="Any"
                show-clear
                filter
                class="w-full"
                @update:model-value="set('season_year', $event)"
            />
        </div>

        <div v-if="single">
            <label class="mb-1.5 block text-xs font-medium uppercase tracking-wider text-gray-400">Genre</label>
            <AppSelect
                aria-label="Genre"
                :model-value="filters.genre[0]"
                :options="genreOptions"
                :empty-text="genres ? undefined : listStatus"
                option-label="name"
                option-value="name"
                placeholder="Any"
                show-clear
                filter
                class="w-full"
                @open="retryIfFailed"
                @update:model-value="setOne('genre', $event)"
            />
        </div>

        <div>
            <label class="mb-1.5 block text-xs font-medium uppercase tracking-wider text-gray-400">Studio</label>
            <AppSelect
                aria-label="Studio"
                :model-value="filters.studio"
                :options="studioOptions"
                :empty-text="studios ? undefined : listStatus"
                option-label="name"
                option-value="id"
                placeholder="Any"
                show-clear
                filter
                class="w-full"
                @open="retryIfFailed"
                @update:model-value="set('studio', $event)"
            />
        </div>

        <button
            v-if="canClear"
            type="button"
            class="w-full rounded-lg border border-gray-700 px-4 py-2 text-sm text-gray-400 transition hover:bg-gray-800 hover:text-gray-200"
            @click="$emit('clear')"
        >
            Clear Filters
        </button>
    </div>
</template>
