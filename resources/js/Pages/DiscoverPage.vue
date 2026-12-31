<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AnimeCard from '@/Components/AnimeCard.vue'
import AnimeCardSkeleton from '@/Components/AnimeCardSkeleton.vue'
import EmptyState from '@/Components/EmptyState.vue'
import CardRow from '@/Components/CardRow.vue'
import CoverImage from '@/Components/CoverImage.vue'
import ScoreBadge from '@/Components/ScoreBadge.vue'
import SearchBar from '@/Components/SearchBar.vue'
import ShioriBanner from '@/Components/ShioriBanner.vue'
import TrackerIntro from '@/Components/TrackerIntro.vue'
import { useCountdown } from '@/composables/useCountdown'
import { useDiscoverMood, type DiscoverLength } from '@/composables/useDiscoverMood'
import { useLazyPart } from '@/lib/lazyPart'
import type { ListEntryResource, User } from '@/types'
import type { GridCard, RowCard } from '@/types/anime'

defineOptions({ layout: AppLayout })

interface Mood {
    slug: string
    label: string
    description: string | null
    emoji: string | null
    gradient: string | null
}

interface LengthOption {
    value: DiscoverLength
    label: string
}

interface MoreLikeIt {
    anchor: RowCard
    similar: GridCard[]
}

interface PickedForYou {
    source: 'precomputed' | 'live'
    items: GridCard[]
    tuned: boolean
}

interface RecentlyUpdatedItem {
    anime: RowCard
    latest_episode: number
    aired_at: string
}

const props = defineProps<{
    shiori: string
    continueWatching?: ListEntryResource[]
    moods: Mood[]
    trending: RowCard[]
    recentlyUpdated: RecentlyUpdatedItem[]
    hiddenGems: GridCard[]
    lengths: LengthOption[]
    moreLikeIt: MoreLikeIt | null
    pickedForYou: PickedForYou | null
}>()

// Card 8020: visitors, and so search engines, read what AniTrack is. Members know.
const page = usePage<{ auth: { user: User | null } }>()
const visitor = computed(() => !page.props.auth.user)

// Card 6679: only for people with something to continue, so guests don't download its code.
const { component: ContinueWatching, state: continueState, load: loadContinue } =
    useLazyPart(() => import('@/Components/ContinueWatchingRow.vue'))
onMounted(() => { if (props.continueWatching) loadContinue() })

const selectedMood = ref<string | null>(null)
const selectedLength = ref<DiscoverLength | null>(null)

const { results: moodResults, isLoading: moodLoading, isError: moodFailed, retry: retryMood } = useDiscoverMood(
    selectedMood,
    selectedLength,
)

const activeMood = computed(() => props.moods.find((mood) => mood.slug === selectedMood.value))
const moodCount = computed(() => {
    if (moodLoading.value) return 'searching…'
    if (moodFailed.value) return "didn't load"
    return `${moodResults.value.length} ${moodResults.value.length === 1 ? 'match' : 'matches'}`
})

// Card 6708: the matches open under the cards, below the screen. The loading row is as
// high as the matches, so one scroll right away is enough.
const moodSection = ref<HTMLElement | null>(null)
function showMatches() {
    nextTick(() => moodSection.value?.scrollIntoView({
        block: 'nearest',
        behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
    }))
}

function selectMood(slug: string) {
    selectedMood.value = selectedMood.value === slug ? null : slug
    showMatches()
}

function toggleLength(value: DiscoverLength) {
    selectedLength.value = selectedLength.value === value ? null : value
    showMatches()
}

function displayTitle(anime: RowCard): string {
    return anime.title_english || anime.title_romaji
}

function animeUrl(anime: RowCard): string {
    if (anime.slug) {
        return route('anime.show', { anime: anime.slug })
    }
    if (anime.anilist_id) {
        return route('anime.show.anilist', { anilistId: anime.anilist_id })
    }
    return '#'
}

const { now } = useCountdown()

function airedAgo(iso: string): string {
    const diffMs = now.value - new Date(iso).getTime()
    if (diffMs < 0) return 'just now'
    const minutes = Math.floor(diffMs / 60000)
    if (minutes < 60) return minutes <= 1 ? 'just now' : `${minutes}m ago`
    const hours = Math.floor(minutes / 60)
    if (hours < 24) return `${hours}h ago`
    const days = Math.floor(hours / 24)
    return days === 1 ? '1d ago' : `${days}d ago`
}
</script>

<template>
    <Head :title="visitor ? 'Free Anime Tracker' : 'Discover'">
        <meta name="description" content="AniTrack is a free anime tracker. Keep your watchlist, episodes and scores in one place, see when the next episode airs, and find what to watch next." />
        <link rel="canonical" :href="route('home')" />
    </Head>

    <div class="space-y-20">
        <!-- Hero / Search -->
        <ShioriBanner :name="shiori" class="text-center md:min-h-96 md:text-left">
            <h1 class="text-4xl font-bold tracking-tight text-gray-100 sm:text-5xl">
                AniTrack
            </h1>
            <p class="mt-3 text-base text-gray-300 sm:text-lg">
                {{ visitor ? 'Your free anime tracker: watchlist, episodes and scores in one place.' : 'Discover, track and manage your anime.' }}
            </p>
            <div class="mt-8">
                <SearchBar />
            </div>
        </ShioriBanner>

        <!-- Continue watching: the box has the row's height, so nothing moves when it arrives. -->
        <section v-if="continueWatching" data-test="continue-watching">
            <header class="mb-6 flex items-end justify-between gap-4 border-b border-gray-800 pb-4">
                <h2 class="text-2xl font-bold text-gray-100">Continue watching</h2>
                <Link :href="route('list', { status: 'watching' })" class="shrink-0 text-sm text-primary-400 transition hover:text-primary-300">
                    My List &rarr;
                </Link>
            </header>
            <div class="min-h-[18.6rem] sm:min-h-[20.7rem]">
                <component :is="ContinueWatching" v-if="ContinueWatching" :entries="continueWatching" />
                <button
                    v-else-if="continueState === 'failed'"
                    type="button"
                    class="text-sm text-gray-400 underline underline-offset-4"
                    @click="loadContinue"
                >
                    This didn't load. Try again
                </button>
            </div>
        </section>

        <!-- Mood Picker -->
        <section>
            <header class="mb-6 border-b border-gray-800 pb-4">
                <h2 class="text-2xl font-bold text-gray-100">I'm in the mood for…</h2>
                <p class="mt-1 text-sm text-gray-400">Pick a vibe and we'll find a match.</p>
            </header>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                <button
                    v-for="mood in moods"
                    :key="mood.slug"
                    type="button"
                    class="relative flex flex-col overflow-hidden rounded-xl border p-4 text-left transition"
                    :aria-pressed="selectedMood === mood.slug"
                    :class="[
                        selectedMood === mood.slug
                            ? 'border-primary-400 ring-2 ring-primary-400/40'
                            : 'border-gray-800 hover:border-gray-700',
                    ]"
                    @click="selectMood(mood.slug)"
                >
                    <div
                        class="absolute inset-0 bg-gradient-to-br opacity-60"
                        :class="mood.gradient ?? 'from-gray-700/30 to-gray-900/30'"
                    />
                    <div class="relative">
                        <div class="text-2xl">{{ mood.emoji }}</div>
                        <div class="mt-2 font-semibold text-gray-100">{{ mood.label }}</div>
                        <div v-if="mood.description" class="mt-1 text-xs text-gray-300/80">
                            {{ mood.description }}
                        </div>
                    </div>
                </button>
            </div>

            <!-- Filters -->
            <div class="mt-6 flex flex-wrap items-center gap-2">
                <span class="text-sm text-gray-500">Length:</span>
                <button
                    v-for="opt in lengths"
                    :key="opt.value"
                    type="button"
                    class="rounded-full border px-3 py-1 text-xs transition"
                    :aria-pressed="selectedLength === opt.value"
                    :class="[
                        selectedLength === opt.value
                            ? 'border-primary-400 bg-primary-500/10 text-primary-300'
                            : 'border-gray-700 text-gray-400 hover:border-gray-600 hover:text-gray-200',
                    ]"
                    @click="toggleLength(opt.value)"
                >
                    {{ opt.label }}
                </button>
            </div>

            <!-- Mood results (horizontal scroller) -->
            <div v-if="activeMood" ref="moodSection" class="mt-8 scroll-mb-4 scroll-mt-20">
                <h3 class="mb-4 text-lg font-semibold text-gray-100" aria-live="polite">{{ activeMood.label }}: {{ moodCount }}</h3>
                <div v-if="moodLoading" class="flex gap-4 overflow-hidden pb-4" aria-hidden="true">
                    <!-- pb-6: room for a title on two lines, which most rows have. -->
                    <AnimeCardSkeleton v-for="n in 8" :key="n" class="w-[40%] shrink-0 sm:w-44 pb-6" />
                </div>
                <EmptyState v-else-if="moodFailed" failed @action="retryMood" />
                <CardRow v-else-if="moodResults.length" :label="activeMood.label">
                    <div
                        v-for="anime in moodResults"
                        :key="anime.id ?? anime.anilist_id"
                        class="w-[40%] shrink-0 sm:w-44"
                    >
                        <AnimeCard :anime="anime" view-mode="grid" />
                    </div>
                </CardRow>
                <EmptyState v-else title="No matches" text="Try another mood or length." />
            </div>
        </section>

        <!-- Trending this week (horizontal scroller with rank) -->
        <section v-if="trending.length">
            <header class="mb-6 flex items-end justify-between gap-4 border-b border-gray-800 pb-4">
                <div>
                    <h2 class="text-2xl font-bold text-gray-100">Trending this week</h2>
                    <p class="mt-1 text-sm text-gray-400">The top 10 right now.</p>
                </div>
                <Link :href="route('anime.index', { sort: '-trending' })" class="shrink-0 text-sm text-primary-400 transition hover:text-primary-300" aria-label="See all trending anime">See all</Link>
            </header>

            <CardRow label="Trending this week">
                <Link
                    v-for="(anime, index) in trending"
                    :key="anime.id ?? anime.anilist_id"
                    :href="animeUrl(anime)"
                    class="group relative w-[40%] shrink-0 sm:w-44"
                >
                    <div class="relative aspect-[5/7] overflow-hidden rounded-lg bg-gray-800">
                        <CoverImage
                            v-if="anime.cover_image_large || anime.cover_image_medium"
                            :src="anime.cover_image_large || anime.cover_image_medium"
                            :alt="displayTitle(anime)"
                            :color="anime.cover_image_color"
                            img-class="transition-transform group-hover:scale-105"
                        />
                        <div
                            class="absolute -bottom-2 -left-2 text-6xl font-black leading-none text-white drop-shadow-[0_2px_8px_rgba(0,0,0,0.9)] sm:text-7xl"
                            style="-webkit-text-stroke: 2px rgb(17 24 39);"
                        >
                            {{ index + 1 }}
                        </div>
                        <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/80 to-transparent p-2 text-right">
                            <ScoreBadge :score="anime.average_score" size="sm" />
                        </div>
                    </div>
                    <h3 class="mt-1.5 line-clamp-2 text-sm font-medium text-gray-200 transition group-hover:text-primary-400">
                        {{ displayTitle(anime) }}
                    </h3>
                </Link>
            </CardRow>
        </section>

        <!-- Recently Updated -->
        <section v-if="recentlyUpdated.length">
            <header class="mb-6 flex items-end justify-between gap-4 border-b border-gray-800 pb-4">
                <div>
                    <h2 class="text-2xl font-bold text-gray-100">Recently updated</h2>
                    <p class="mt-1 text-sm text-gray-400">Fresh episodes just dropped.</p>
                </div>
                <Link :href="route('schedule')" class="shrink-0 text-sm text-primary-400 transition hover:text-primary-300" aria-label="See the whole airing schedule">See all</Link>
            </header>

            <CardRow label="Recently updated">
                <Link
                    v-for="item in recentlyUpdated"
                    :key="item.anime.id ?? item.anime.anilist_id"
                    :href="animeUrl(item.anime)"
                    class="group relative w-[40%] shrink-0 sm:w-44"
                >
                    <div class="relative aspect-[5/7] overflow-hidden rounded-lg bg-gray-800">
                        <CoverImage
                            v-if="item.anime.cover_image_large || item.anime.cover_image_medium"
                            :src="item.anime.cover_image_large || item.anime.cover_image_medium"
                            :alt="displayTitle(item.anime)"
                            :color="item.anime.cover_image_color"
                            img-class="transition-transform group-hover:scale-105"
                        />
                        <div class="absolute top-2 right-2">
                            <span class="rounded bg-primary-600 px-1.5 py-0.5 text-xs font-semibold text-white">Ep {{ item.latest_episode }} out</span>
                        </div>
                        <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/80 to-transparent p-2">
                            <span class="inline-block rounded bg-gray-950/90 px-1.5 py-0.5 text-xs font-medium text-gray-200">{{ airedAgo(item.aired_at) }}</span>
                        </div>
                    </div>
                    <h3 class="mt-1.5 line-clamp-2 text-sm font-medium text-gray-200 transition group-hover:text-primary-400">
                        {{ displayTitle(item.anime) }}
                    </h3>
                </Link>
            </CardRow>
        </section>

        <!-- More Like It -->
        <section v-if="moreLikeIt">
            <header class="mb-6 border-b border-gray-800 pb-4">
                <h2 class="text-2xl font-bold text-gray-100">More like it</h2>
                <p class="mt-1 text-sm text-gray-400">
                    Because you liked
                    <Link :href="animeUrl(moreLikeIt.anchor)" class="font-medium text-primary-400 hover:text-primary-300">
                        {{ displayTitle(moreLikeIt.anchor) }}
                    </Link>
                </p>
            </header>

            <CardRow label="More like it">
                <div
                    v-for="anime in moreLikeIt.similar"
                    :key="anime.id ?? anime.anilist_id"
                    class="w-[40%] shrink-0 sm:w-44"
                >
                    <AnimeCard :anime="anime" view-mode="grid" />
                </div>
            </CardRow>
        </section>

        <!-- Picked For You -->
        <section v-if="pickedForYou && pickedForYou.items.length">
            <header class="mb-6 border-b border-gray-800 pb-4">
                <h2 class="text-2xl font-bold text-gray-100">{{ pickedForYou.tuned ? 'Picked for you' : 'Popular picks' }}</h2>
                <p class="mt-1 text-sm text-gray-400">
                    {{ pickedForYou.tuned ? "Tuned to the titles you've rated." : 'Rate a few titles on your list and this row becomes your own.' }}
                </p>
            </header>
            <CardRow :label="pickedForYou.tuned ? 'Picked for you' : 'Popular picks'">
                <div
                    v-for="anime in pickedForYou.items"
                    :key="anime.id ?? anime.anilist_id"
                    class="w-[40%] shrink-0 sm:w-44"
                >
                    <AnimeCard :anime="anime" view-mode="grid" />
                </div>
            </CardRow>
        </section>
        <section v-else-if="pickedForYou">
            <header class="mb-6 border-b border-gray-800 pb-4">
                <h2 class="text-2xl font-bold text-gray-100">Picked for you</h2>
            </header>
            <div class="rounded-xl border border-dashed border-gray-700 bg-gray-900/40 p-8 text-center">
                <p class="text-gray-300">Rate a few titles you've enjoyed and we'll tune recommendations to your taste.</p>
            </div>
        </section>

        <!-- Hidden Gems -->
        <section v-if="hiddenGems.length">
            <header class="mb-6 border-b border-gray-800 pb-4">
                <h2 class="text-2xl font-bold text-gray-100">Hidden gems</h2>
                <p class="mt-1 text-sm text-gray-400">Highly rated, rarely watched.</p>
            </header>
            <CardRow label="Hidden gems">
                <div
                    v-for="anime in hiddenGems"
                    :key="anime.id ?? anime.anilist_id"
                    class="w-[40%] shrink-0 sm:w-44"
                >
                    <AnimeCard :anime="anime" view-mode="grid" />
                </div>
            </CardRow>
        </section>

        <TrackerIntro v-if="visitor" />
    </div>
</template>
