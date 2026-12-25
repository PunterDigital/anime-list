<script setup lang="ts">
import { computed } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/PageHeader.vue'
import CoverImage from '@/Components/CoverImage.vue'
import StatBars from '@/Components/StatBars.vue'
import { LIST_STATUS_LABELS, LIST_STATUSES } from '@/types'
import type { ListStatus } from '@/types'

// Card 7037. Built by App\Services\SiteStatsService.
defineOptions({ layout: AppLayout })

interface TopAnime {
    id: number
    slug: string
    title_romaji: string
    title_english: string | null
    cover_image_medium: string | null
    cover_image_color: string | null
    people: number
}

const props = defineProps<{
    totals: {
        minutes: number
        episodes: number
        entries: number
        anime: number
        people: number
        completed: number
        average_score: number | null
        scores: number
    }
    statuses: Record<ListStatus, number>
    scores: Record<string, number>
    top_anime: TopAnime[]
    top_genres: { name: string, entries: number }[]
}>()

const number = (value: number) => value.toLocaleString('en-US')
const plural = (value: number, word: string) => `${number(value)} ${word}${value === 1 ? '' : 's'}`

/** The two largest units: "3 years and 42 days", "5 days and 2 hours", "40 minutes". */
const timeWatched = computed(() => {
    const { minutes } = props.totals
    const units: [string, number][] = [['year', 525_600], ['day', 1_440], ['hour', 60], ['minute', 1]]
    const first = units.findIndex(([, size]) => minutes >= size)
    if (first === -1) return '0 minutes'
    const [word, size] = units[first]
    const next = units[first + 1]
    const rest = next ? Math.floor((minutes % size) / next[1]) : 0
    return plural(Math.floor(minutes / size), word) + (rest ? ` and ${plural(rest, next[0])}` : '')
})

const tiles = computed(() => [
    { label: 'Episodes watched', value: number(props.totals.episodes) },
    { label: 'Different anime tracked', value: number(props.totals.anime) },
    { label: 'Titles on lists', value: number(props.totals.entries) },
    { label: 'Titles completed', value: number(props.totals.completed) },
    { label: 'People with a list', value: number(props.totals.people) },
    { label: 'Average score', value: props.totals.average_score?.toFixed(1) ?? '-' },
])

const statusRows = computed(() => LIST_STATUSES.map((status) => ({ label: LIST_STATUS_LABELS[status], value: props.statuses[status] ?? 0 })))
const scoreRows = computed(() => Array.from({ length: 10 }, (_, i) => ({ label: String(10 - i), value: props.scores[10 - i] ?? 0 })))
const genreRows = computed(() => props.top_genres.map((genre) => ({
    label: genre.name,
    value: genre.entries,
    href: route('anime.index', { 'filter[genre]': genre.name }),
})))

const title = (anime: TopAnime) => anime.title_english || anime.title_romaji
</script>

<template>
    <Head title="AniTrack Statistics">
        <meta name="description" content="What everyone on AniTrack has watched together: time spent, episodes, anime tracked, scores, and the most tracked anime and genres." />
        <link rel="canonical" :href="route('stats')" />
    </Head>

    <div class="mx-auto max-w-5xl space-y-6">
        <PageHeader title="Statistics">What everyone on AniTrack has watched, added together. Updated every hour.</PageHeader>

        <p v-if="totals.entries === 0" class="rounded-xl border border-gray-800 bg-gray-900 p-6 text-gray-400">
            Nobody has added an anime to their list yet.
        </p>

        <template v-else>
            <section class="rounded-xl border border-gray-800 bg-gray-900 p-6" data-test="time-watched">
                <h2 class="text-sm text-gray-400">Time spent watching anime</h2>
                <p class="mt-1 text-3xl font-bold text-gray-100 md:text-5xl">{{ timeWatched }}</p>
                <p class="mt-2 text-sm text-gray-400">
                    Every episode ticked off, times its usual length. Rewatches and titles without a known length aren't counted.
                </p>
            </section>

            <dl class="grid grid-cols-2 gap-4 md:grid-cols-3" data-test="totals">
                <div v-for="tile in tiles" :key="tile.label" class="flex flex-col-reverse justify-end rounded-xl border border-gray-800 bg-gray-900 p-4">
                    <dt class="mt-1 text-xs text-gray-400">{{ tile.label }}</dt>
                    <dd class="text-2xl font-bold text-gray-100">{{ tile.value }}</dd>
                </div>
            </dl>

            <div class="grid gap-6 md:grid-cols-2">
                <StatBars title="Where titles are on lists" :rows="statusRows" data-test="statuses" />
                <StatBars v-if="totals.scores > 0" title="Scores people give" :rows="scoreRows" narrow data-test="scores" />
            </div>

            <section v-if="top_anime.length" data-test="top-anime">
                <h2 class="mb-3 text-lg font-semibold text-gray-100">Most tracked anime</h2>
                <ol class="grid gap-2 md:grid-cols-2">
                    <li v-for="(anime, index) in top_anime" :key="anime.id">
                        <Link
                            :href="route('anime.show', { anime: anime.slug })"
                            class="flex h-full items-center gap-3 rounded-lg border border-gray-800 bg-gray-900 p-3 transition hover:border-gray-700 hover:bg-gray-800/80"
                        >
                            <span class="w-7 shrink-0 text-center text-lg font-bold text-gray-400">{{ index + 1 }}</span>
                            <span class="block aspect-[5/7] w-11 shrink-0 overflow-hidden rounded bg-gray-800">
                                <CoverImage v-if="anime.cover_image_medium" :src="anime.cover_image_medium" alt="" :color="anime.cover_image_color" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="line-clamp-2 text-sm font-medium text-gray-200">{{ title(anime) }}</span>
                                <span class="mt-0.5 block text-xs text-gray-400">on {{ plural(anime.people, 'list') }}</span>
                            </span>
                        </Link>
                    </li>
                </ol>
            </section>

            <StatBars v-if="genreRows.length" title="Most tracked genres" :rows="genreRows" data-test="genres" />

            <p class="text-sm text-gray-400">
                These are totals only. Private lists count in them, but this page never shows who watched or scored what.
            </p>
        </template>
    </div>
</template>
