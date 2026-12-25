<script setup lang="ts">
import { computed } from 'vue'
import { useRenderLimit } from '@/composables/useRenderLimit'

// The titles behind one of the numbers of an import (card 6678).
const props = defineProps<{ summary: string; titles: { title: string; malId?: number | null }[] }>()

const { visible, remaining, showMore } = useRenderLimit(computed(() => props.titles), [])
</script>

<template>
    <details class="text-sm">
        <summary class="cursor-pointer text-gray-300 hover:text-gray-100">{{ summary }}</summary>
        <ul class="mt-2 max-h-48 divide-y divide-gray-800 overflow-y-auto rounded-lg border border-gray-800 bg-gray-800/50 px-3">
            <li v-for="(entry, i) in visible" :key="i" class="flex justify-between gap-4 py-1.5 text-gray-300">
                <span class="min-w-0">{{ entry.title || 'No title in the file' }}</span>
                <a
                    v-if="entry.malId"
                    :href="`https://myanimelist.net/anime/${entry.malId}`"
                    target="_blank"
                    rel="noopener"
                    class="shrink-0 text-primary-400 hover:text-primary-300"
                >
                    On MyAnimeList
                </a>
            </li>
            <li v-if="remaining > 0" class="py-1.5">
                <button type="button" class="cursor-pointer text-primary-400 hover:text-primary-300" @click="showMore">
                    Show more ({{ remaining }} left)
                </button>
            </li>
        </ul>
    </details>
</template>
