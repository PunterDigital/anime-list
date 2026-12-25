<script setup lang="ts">
import type { ListEntryResource } from '@/types'
import { LIST_STATUS_DOTS, LIST_STATUS_LABELS } from '@/types'
import CoverImage from '@/Components/CoverImage.vue'
import { canAddEpisode, entryHref, entryTitle, progressPercent } from '@/lib/listEntryText'

defineProps<{
    entries: ListEntryResource[]
    readonly?: boolean
}>()

const emit = defineEmits<{
    edit: [entry: ListEntryResource]
    progress: [entry: ListEntryResource]
}>()

function details(entry: ListEntryResource): string {
    const { season, season_year: year, genres } = entry.anime ?? {}
    const name = season ? season.charAt(0) + season.slice(1).toLowerCase() : ''
    return [
        [year, name].filter(Boolean).join(' '),
        (genres ?? []).slice(0, 2).map(g => g.name).join(' / '),
    ].filter(Boolean).join(' · ')
}
</script>

<template>
    <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900/50">
        <div
            v-for="(e, i) in entries"
            :key="e.id"
            class="flex items-center gap-3 px-3 py-2.5 transition hover:bg-gray-900"
            :class="i > 0 ? 'border-t border-gray-800' : ''"
            data-test="list-entry"
        >
            <Link
                v-if="e.anime"
                :href="entryHref(e)"
                tabindex="-1"
                aria-hidden="true"
                class="aspect-[5/7] w-12 flex-none overflow-hidden rounded bg-gray-800 sm:w-10"
            >
                <CoverImage :src="e.anime.cover_image_medium || e.anime.cover_image_large" alt="" :color="e.anime.cover_image_color" />
            </Link>

            <!-- Phones: the title on its own line, the numbers and buttons under it (card 6674) -->
            <div class="flex min-w-0 flex-1 flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
                <div class="min-w-0 sm:flex-1">
                    <Link
                        v-if="e.anime"
                        :href="entryHref(e)"
                        class="line-clamp-2 text-sm font-medium text-gray-100 transition hover:text-primary-400 sm:line-clamp-1"
                        data-test="entry-title"
                    >
                        {{ entryTitle(e) }}
                    </Link>
                    <div class="mt-0.5 hidden flex-wrap items-center gap-2 text-xs text-gray-400 sm:flex">
                        <span class="inline-flex items-center gap-1.5">
                            <span class="h-1.5 w-1.5 rounded-full" :class="LIST_STATUS_DOTS[e.status]" />
                            {{ LIST_STATUS_LABELS[e.status] }}
                        </span>
                        <span v-if="details(e)">· {{ details(e) }}</span>
                    </div>
                </div>

                <div class="flex items-center gap-2 sm:gap-3">
                    <span
                        class="h-1.5 w-1.5 flex-none rounded-full sm:hidden"
                        :class="LIST_STATUS_DOTS[e.status]"
                        role="img"
                        :aria-label="LIST_STATUS_LABELS[e.status]"
                    />
                    <div class="order-2 ml-auto flex-none sm:order-none sm:ml-0 sm:w-44">
                        <div class="font-mono text-xs text-gray-300 sm:text-xs" data-test="entry-progress">
                            {{ e.progress }} / {{ e.anime?.episodes ?? '?' }}
                        </div>
                        <div class="mt-1 hidden h-[3px] overflow-hidden rounded-full bg-gray-800 sm:block">
                            <div class="h-full bg-primary-400" :style="{ width: `${progressPercent(e)}%` }" />
                        </div>
                    </div>

                    <div
                        class="order-1 flex-none font-mono text-xs sm:order-none sm:w-12 sm:text-right"
                        :class="e.display_score ? 'text-gray-200' : 'text-gray-500'"
                    >
                        {{ e.display_score ? `★ ${e.display_score}` : '—' }}
                    </div>

                    <template v-if="!readonly">
                        <button
                            type="button"
                            class="order-3 h-10 min-w-10 rounded-md border border-gray-700 bg-gray-800 px-2 font-mono text-xs text-gray-300 transition hover:border-primary-400 hover:text-primary-400 aria-disabled:cursor-default aria-disabled:text-gray-500 aria-disabled:hover:border-gray-700 aria-disabled:hover:text-gray-500 sm:h-8"
                            :aria-disabled="!canAddEpisode(e) || undefined"
                            :aria-label="canAddEpisode(e) ? `+1 episode of ${entryTitle(e)}` : `Done: ${entryTitle(e)}`"
                            :title="canAddEpisode(e) ? 'Add one episode' : 'You have seen every episode'"
                            @click="emit('progress', e)"
                        >
                            {{ canAddEpisode(e) ? '+1' : 'Done' }}
                        </button>
                        <button
                            type="button"
                            class="order-4 flex h-10 w-10 items-center justify-center rounded-md text-gray-400 transition hover:text-gray-200 sm:h-8 sm:w-8"
                            title="Edit entry"
                            :aria-label="`Edit ${entryTitle(e)}`"
                            @click="emit('edit', e)"
                        >
                            <svg viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true">
                                <circle cx="4" cy="10" r="1.5" />
                                <circle cx="10" cy="10" r="1.5" />
                                <circle cx="16" cy="10" r="1.5" />
                            </svg>
                        </button>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
