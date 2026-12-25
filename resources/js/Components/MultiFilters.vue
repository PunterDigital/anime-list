<script setup lang="ts">
import AppSelect from '@/Components/ui/AppSelect.vue'
import FilterToggles from '@/Components/FilterToggles.vue'
import { formatOptions, statusOptions } from '@/lib/browseOptions'
import type { BrowseFilters, FilterOption } from '@/types/anime'

// Card 6682: the filters that take several values. A file of its own, so /anime stays within
// its size limit: FilterSidebar downloads it when the multi-filters flag is on.
defineProps<{
    filters: BrowseFilters
    genres: FilterOption[]
    years: FilterOption[]
    failed: boolean
}>()

const emit = defineEmits<{
    change: [changed: Partial<BrowseFilters>]
    retry: []
}>()

const yearLists = [['year_from', 'From year'], ['year_to', 'To year']] as const

function set(name: keyof BrowseFilters, value: unknown) {
    emit('change', { [name]: value || undefined })
}
</script>

<template>
    <div class="space-y-4">
        <FilterToggles label="Format" hint="any of these" value="id" :options="formatOptions" :model-value="filters.format" @update:model-value="set('format', $event)" />
        <FilterToggles label="Status" hint="any of these" value="id" :options="statusOptions" :model-value="filters.status" @update:model-value="set('status', $event)" />
        <FilterToggles label="Genre" hint="all of these" value="name" :options="genres" :model-value="filters.genre" @update:model-value="set('genre', $event)">
            {{ failed ? "This didn't load." : 'Loading…' }}
            <button v-if="failed" type="button" class="text-primary-400" @click="$emit('retry')">Try again</button>
        </FilterToggles>
        <div role="group" aria-label="Years" class="flex gap-2 lg:flex-col lg:gap-4">
            <div v-for="[name, label] in yearLists" :key="name" class="min-w-0 flex-1">
                <span aria-hidden="true" class="mb-1.5 block text-xs font-medium uppercase tracking-wider text-gray-400">{{ label }}</span>
                <AppSelect
                    :aria-label="label"
                    :model-value="filters[name]"
                    :options="years"
                    option-label="name"
                    option-value="id"
                    placeholder="Any"
                    show-clear
                    filter
                    class="w-full"
                    @update:model-value="set(name, $event)"
                />
            </div>
        </div>
    </div>
</template>
