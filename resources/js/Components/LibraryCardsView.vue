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
</script>

<template>
    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 2xl:grid-cols-8">
        <div v-for="(e, i) in entries" :key="e.id" class="group" data-test="list-entry">
            <Link
                v-if="e.anime"
                :href="entryHref(e)"
                class="relative block aspect-[5/7] overflow-hidden rounded-lg bg-gray-800 shadow-sm"
            >
                <CoverImage
                    :src="e.anime.cover_image_large || e.anime.cover_image_medium"
                    :alt="entryTitle(e)"
                    :color="e.anime.cover_image_color"
                    :eager="i < 6"
                    img-class="transition-transform duration-300 ease-out group-hover:scale-105"
                />

                <!-- gradient scrim -->
                <div class="absolute inset-0 bg-gradient-to-t from-gray-950 via-gray-950/50 via-40% to-transparent" />

                <!-- top-left status pill -->
                <div class="absolute left-2 top-2 inline-flex items-center gap-1.5 rounded-full bg-gray-950/90 px-2 py-0.5 text-xs font-medium text-white">
                    <span class="h-1.5 w-1.5 rounded-full" :class="LIST_STATUS_DOTS[e.status]" />
                    {{ LIST_STATUS_LABELS[e.status] }}
                </div>

                <!-- top-right score -->
                <div
                    v-if="e.display_score"
                    class="absolute right-2 top-2 rounded-md bg-gray-950/90 px-1.5 py-0.5 text-xs font-semibold text-white"
                >
                    ★ {{ e.display_score }}
                </div>

                <!-- bottom title + progress -->
                <div class="absolute inset-x-2.5 bottom-2.5 text-white">
                    <p class="mb-1.5 line-clamp-2 text-sm font-medium leading-tight drop-shadow" data-test="entry-title">
                        {{ entryTitle(e) }}
                    </p>
                    <div class="flex items-center gap-1.5 text-xs opacity-90">
                        <span class="font-mono">{{ e.progress }}/{{ e.anime?.episodes ?? '?' }}</span>
                        <div class="h-0.5 flex-1 overflow-hidden rounded-full bg-white/20">
                            <div class="h-full bg-white" :style="{ width: `${progressPercent(e)}%` }" />
                        </div>
                    </div>
                </div>
            </Link>

            <!-- quick actions: 40 px high on phones (card 6686) -->
            <div v-if="!readonly" class="mt-2 flex items-center gap-1">
                <button
                    type="button"
                    class="flex h-10 flex-1 items-center justify-center gap-1 rounded-md border border-gray-700 bg-gray-800 px-2 text-xs font-medium transition hover:border-primary-400 hover:text-primary-400 aria-disabled:cursor-default aria-disabled:text-gray-500 aria-disabled:hover:border-gray-700 aria-disabled:hover:text-gray-500 sm:h-8"
                    :aria-disabled="!canAddEpisode(e) || undefined"
                    :title="canAddEpisode(e) ? 'Add one episode' : 'You have seen every episode'"
                    @click="emit('progress', e)"
                >
                    <svg viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3" aria-hidden="true">
                        <path v-if="canAddEpisode(e)" d="M10 3a1 1 0 011 1v5h5a1 1 0 010 2h-5v5a1 1 0 01-2 0v-5H4a1 1 0 010-2h5V4a1 1 0 011-1z" />
                        <path v-else d="M16.7 5.3a1 1 0 010 1.4l-8 8a1 1 0 01-1.4 0l-4-4a1 1 0 011.4-1.4L8 12.6l7.3-7.3a1 1 0 011.4 0z" />
                    </svg>
                    {{ canAddEpisode(e) ? `EP ${e.progress + 1}` : 'Done' }}
                </button>
                <button
                    type="button"
                    class="flex h-10 w-10 items-center justify-center rounded-md border border-gray-700 bg-gray-800 text-gray-400 transition hover:border-gray-600 hover:text-gray-200 sm:h-8 sm:w-8"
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
            </div>
        </div>
    </div>
</template>
