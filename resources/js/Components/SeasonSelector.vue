<script setup lang="ts">
import AppButton from '@/Components/ui/AppButton.vue'
import type { AnimeSeason, AdjacentSeasons } from '@/types/anime'

defineProps<{
    year: number
    season: AnimeSeason
    adjacentSeasons: AdjacentSeasons
}>()

function seasonLabel(season: string): string {
    return season.charAt(0) + season.slice(1).toLowerCase()
}
</script>

<template>
    <div class="flex items-center gap-2 whitespace-nowrap sm:gap-4">
        <AppButton
            size="small"
            severity="secondary"
            outlined
            :href="route('seasonal', { year: adjacentSeasons.previous.year, season: adjacentSeasons.previous.season.toLowerCase() })"
        >
            &larr; {{ seasonLabel(adjacentSeasons.previous.season) }} <span class="max-sm:sr-only">{{ adjacentSeasons.previous.year }}</span>
        </AppButton>

        <h2 class="text-lg font-bold sm:text-xl text-gray-100">
            {{ seasonLabel(season) }} {{ year }}
        </h2>

        <AppButton
            size="small"
            severity="secondary"
            outlined
            :href="route('seasonal', { year: adjacentSeasons.next.year, season: adjacentSeasons.next.season.toLowerCase() })"
        >
            {{ seasonLabel(adjacentSeasons.next.season) }} <span class="max-sm:sr-only">{{ adjacentSeasons.next.year }}</span> &rarr;
        </AppButton>
    </div>
</template>
