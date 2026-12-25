<script setup lang="ts">
import { computed } from 'vue'
import type { ScheduleSlot, ScheduleAnime } from '@/types/schedule'
import { useCountdown } from '@/composables/useCountdown'
import CoverImage from '@/Components/CoverImage.vue'
import ScoreBadge from '@/Components/ScoreBadge.vue'

const props = defineProps<{
    /** The local day, "YYYY-MM-DD". */
    date: string
    slots: ScheduleSlot[]
    isToday: boolean
}>()

const { formatCountdown, formatLocalTime } = useCountdown()

const dayLabel = computed(() =>
    new Date(props.date + 'T12:00:00Z').toLocaleDateString('en-US', {
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        // `date` is a local day already, so it mustn't be converted again.
        timeZone: 'UTC',
    }),
)

type ValidSlot = ScheduleSlot & { anime: ScheduleAnime }
const validSlots = computed(() => props.slots.filter((s): s is ValidSlot => s.anime !== null))

function displayTitle(slot: ValidSlot): string {
    return slot.anime.title_english || slot.anime.title_romaji || 'Unknown'
}
</script>

<template>
    <div class="flex flex-col gap-2" :data-day="date">
        <h2
            class="rounded-lg px-3 py-2 text-center text-sm font-semibold"
            :class="isToday
                ? 'bg-primary-600/20 text-primary-400 border border-primary-600/40'
                : 'bg-gray-900 text-gray-400'"
        >
            {{ dayLabel }}
            <span v-if="isToday" class="ml-1 text-xs">(Today)</span>
        </h2>

        <div v-if="validSlots.length" class="space-y-2">
            <Link
                v-for="slot in validSlots"
                :key="slot.id"
                :href="slot.anime.slug ? route('anime.show', { anime: slot.anime.slug }) : '#'"
                class="group flex items-start gap-2 rounded-lg border border-gray-800 bg-gray-900/50 p-2 transition hover:border-gray-700 hover:bg-gray-900"
            >
                <div class="h-14 w-10 shrink-0 overflow-hidden rounded-md bg-gray-800">
                    <CoverImage
                        v-if="slot.anime.cover_image_medium"
                        :src="slot.anime.cover_image_medium"
                        :alt="displayTitle(slot)"
                    />
                </div>
                <div class="min-w-0 flex-1">
                    <!-- The whole title: cut short, half of them can't be told apart (card 6710). -->
                    <p class="break-words text-xs font-medium text-gray-200 group-hover:text-primary-400 transition" data-test="schedule-title">
                        {{ displayTitle(slot) }}
                    </p>
                    <p class="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[11px] text-gray-400">
                        <span class="whitespace-nowrap">EP {{ slot.episode }}</span>
                        <ScoreBadge :score="slot.anime.average_score" size="sm" />
                    </p>
                    <p class="mt-0.5 flex flex-wrap gap-x-1.5 text-[11px] text-gray-400">
                        <span class="whitespace-nowrap">{{ formatLocalTime(slot.airs_at) }}</span>
                        <span class="whitespace-nowrap font-medium text-primary-400">{{ formatCountdown(slot.airs_at) }}</span>
                    </p>
                </div>
            </Link>
        </div>

        <div v-else class="rounded-lg border border-gray-800/50 py-6 text-center text-xs text-gray-600">
            No episodes
        </div>
    </div>
</template>
