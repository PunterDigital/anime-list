<script setup lang="ts">
import type { ListEntryResource } from '@/types'
import { LIST_STATUS_LABELS } from '@/types'
import CoverImage from '@/Components/CoverImage.vue'
import { useCountdown } from '@/composables/useCountdown'
import { statusDotClass } from '@/composables/useLibraryTheme'
import { entryHref, entryTitle, progressPercent } from '@/lib/listEntryText'

defineProps<{
    entries: ListEntryResource[]
    readonly?: boolean
}>()

const emit = defineEmits<{
    edit: [entry: ListEntryResource]
}>()

const { now } = useCountdown()

function daysAgo(iso: string): string {
    const days = Math.round((now.value - new Date(iso).getTime()) / 86400000)
    if (days <= 0) return 'today'
    if (days === 1) return '1d ago'
    if (days < 30) return `${days}d ago`
    const months = Math.round(days / 30)
    if (months < 12) return `${months}mo ago`
    return `${Math.round(months / 12)}y ago`
}

// The headings stay under the site's header. `overflow-clip` (not hidden) on the box lets them.
const heading = 'sticky top-16 z-10 border-b border-gray-800 bg-gray-900 px-1.5 py-2 text-[11px] sm:px-2 font-medium uppercase tracking-wider text-gray-400'
const cell = 'border-b border-gray-800 px-1.5 py-0.5 sm:px-2 group-last/row:border-b-0'
</script>

<template>
    <div class="overflow-clip rounded-lg border border-gray-800 bg-gray-900/50">
        <!-- Phones keep the title, progress and score (card 6674) -->
        <table class="w-full table-fixed border-separate border-spacing-0 text-sm">
            <thead>
                <tr class="text-left">
                    <th :class="heading" class="hidden w-12 sm:table-cell">#</th>
                    <th :class="heading">Title</th>
                    <th :class="heading" class="hidden w-36 md:table-cell">Status</th>
                    <th :class="heading" class="w-14 text-right sm:w-16">Score</th>
                    <th :class="heading" class="w-[4.75rem] text-right sm:w-32">
                        <span class="sm:hidden">Ep.</span><span class="hidden sm:inline">Progress</span>
                    </th>
                    <th :class="heading" class="hidden w-20 pl-6 lg:table-cell">Type</th>
                    <th :class="heading" class="hidden w-24 md:table-cell">Updated</th>
                    <th v-if="!readonly" :class="heading" class="w-10"><span class="sr-only">Edit</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(e, i) in entries" :key="e.id" class="group/row h-10 transition hover:bg-gray-900" data-test="list-entry">
                    <td :class="cell" class="hidden font-mono text-[11px] text-gray-400 sm:table-cell">{{ i + 1 }}</td>
                    <td :class="cell">
                        <Link v-if="e.anime" :href="entryHref(e)" class="flex min-w-0 items-center gap-2.5 font-medium max-sm:py-1 text-gray-100 transition hover:text-primary-400">
                            <span class="hidden aspect-[5/7] w-[22px] flex-none overflow-hidden rounded-sm bg-gray-800 sm:block">
                                <CoverImage :src="e.anime.cover_image_medium || e.anime.cover_image_large" alt="" :color="e.anime.cover_image_color" />
                            </span>
                            <span class="line-clamp-2 min-w-0 flex-1 leading-snug sm:line-clamp-1" data-test="entry-title">{{ entryTitle(e) }}</span>
                        </Link>
                    </td>
                    <td :class="cell" class="hidden text-xs text-gray-300 md:table-cell">
                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
                            <span class="h-1.5 w-1.5 rounded-full" :class="statusDotClass(e.status)" />
                            {{ LIST_STATUS_LABELS[e.status] }}
                        </span>
                    </td>
                    <td :class="[cell, e.display_score ? 'text-gray-100' : 'text-gray-500']" class="text-right text-xs tabular-nums" data-test="entry-score">
                        {{ e.display_score || '—' }}
                    </td>
                    <td :class="cell" class="text-right text-xs tabular-nums text-gray-300">
                        <span class="whitespace-nowrap" data-test="entry-progress">{{ e.progress }} / {{ e.anime?.episodes ?? '?' }}</span>
                        <div class="mt-0.5 hidden h-[2px] overflow-hidden rounded-full bg-gray-800 sm:block">
                            <div class="h-full bg-primary-400" :style="{ width: `${progressPercent(e)}%` }" />
                        </div>
                    </td>
                    <td :class="cell" class="hidden pl-6 text-xs text-gray-400 lg:table-cell">{{ e.anime?.format?.replace(/_/g, ' ') ?? '—' }}</td>
                    <td :class="cell" class="hidden text-xs text-gray-400 md:table-cell">{{ daysAgo(e.updated_at) }}</td>
                    <td v-if="!readonly" :class="cell" class="px-0!">
                        <button
                            type="button"
                            class="flex h-10 w-10 items-center justify-center rounded-md text-gray-400 transition hover:text-gray-200 sm:h-8"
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
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
