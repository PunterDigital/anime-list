<script setup lang="ts">
import { computed, nextTick, ref, onBeforeUnmount, watch } from 'vue'
import { usePage, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import CoverImage from '@/Components/CoverImage.vue'
import { useFeature } from '@/composables/useFeature'
import AppButton from '@/Components/ui/AppButton.vue'
import ScoreBadge from '@/Components/ScoreBadge.vue'
import ListEntryDialog from '@/Components/ListEntryDialog.vue'
import TrailerFacade from '@/Components/TrailerFacade.vue'
import { EMPTY_IMAGE } from '@/lib/emptyImage'
import { episodesLabel, statusLabel } from '@/lib/labels'
import { parseTrailer } from '@/lib/trailer'
import type { AnimeDetail, RowCard, EpisodeEntry, SeasonEntry, StudioEntry, VoiceActorEntry } from '@/types/anime'
import type { ListEntryResource, ListStatus, User } from '@/types'
import { LIST_STATUS_LABELS, LIST_STATUSES } from '@/types'
import { useDisclosure } from '@/composables/useDisclosure'
import { useCountdown } from '@/composables/useCountdown'
import { useToast } from '@/composables/useToast'
import { useListEntries } from '@/composables/useListEntries'
import { currentEntryFor } from '@/lib/listEntries'
import { statusDotClass } from '@/composables/useLibraryTheme'

defineOptions({ layout: AppLayout })

interface OgMeta {
    description: string
    url: string
    noindex: boolean
}

const props = defineProps<{
    anime: AnimeDetail
    list_entry: ListEntryResource | null
    seasons: SeasonEntry[]
    recommendations: RowCard[]
    og: OgMeta
    // Card 4476: average of every user's score; null until 10 users scored it.
    anitrack_rating: { average: number, count: number } | null
}>()

const page = usePage<{ auth: { user: User | null } }>()
const isAuthenticated = computed(() => !!page.props.auth.user)
const studioPagesEnabled = useFeature('studio-pages')
const voiceActorPagesEnabled = useFeature('voice-actor-pages')
const anitrackRatingEnabled = useFeature('anitrack-rating')

const { formatCountdown, formatLocalDate, formatPastDate } = useCountdown()

function displayTitle(anime: AnimeDetail): string {
    return anime.title_english || anime.title_romaji
}

function formatLabel(format: string | null): string {
    if (!format) return 'Unknown'
    return format.replace(/_/g, ' ')
}

function sourceLabel(source: string | null): string {
    if (!source) return 'Unknown'
    return source.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase())
}

function seasonLabel(season: string | null, year: number | null): string {
    if (!season || !year) return 'Unknown'
    return `${season.charAt(0) + season.slice(1).toLowerCase()} ${year}`
}

function episodeDate(episode: EpisodeEntry): string {
    if (!episode.air_date) return ''
    return episode.status === 'aired' ? formatPastDate(episode.air_date) : formatLocalDate(episode.air_date)
}

function relationLabel(type: string): string {
    return type.replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase())
}

const mainStudios = computed(() => props.anime.studios?.filter(s => s.is_main) ?? [])
const otherStudios = computed(() => props.anime.studios?.filter(s => !s.is_main) ?? [])

function studioRoute(studio: StudioEntry): string | null {
    if (!studio.slug) return null
    const routeName = studio.is_animation_studio ? 'studios.show' : 'producers.show'
    return route(routeName, { studio: studio.slug })
}

function voiceActorRoute(va: VoiceActorEntry): string | null {
    if (!va.slug) return null
    return route('people.show', { person: va.slug })
}

function languageLabel(language: string): string {
    const map: Record<string, string> = {
        JAPANESE: 'JP',
        ENGLISH: 'EN',
    }
    return map[language] ?? language.slice(0, 2).toUpperCase()
}

function sortedVoiceActors(vas: VoiceActorEntry[]): VoiceActorEntry[] {
    const order: Record<string, number> = { JAPANESE: 0, ENGLISH: 1 }
    return [...vas].sort((a, b) => (order[a.language] ?? 99) - (order[b.language] ?? 99))
}

const characters = computed(() => props.anime.characters ?? [])
const mainCharacters = computed(() => characters.value.filter(c => c.role === 'MAIN'))
const supportingCharacters = computed(() => characters.value.filter(c => c.role !== 'MAIN'))
const displayCharacters = computed(() => [...mainCharacters.value, ...supportingCharacters.value])

const schedules = computed(() => props.anime.airing_schedules ?? [])
const relations = computed(() => (props.anime.relations ?? []).filter(r => r.related_anime))
const trailer = computed(() => parseTrailer(props.anime.trailer_url))
const hasTrailer = computed(() => trailer.value !== null)
const hasSeasons = computed(() => props.seasons.length > 1)

const episodesList = computed<EpisodeEntry[]>(() => props.anime.episodes_list ?? [])
const episodesTabEnabled = useFeature('episodes-tab')

// AniList's episode list has gaps for long shows (card 6691).
const missingEpisodes = computed(() => {
    const total = props.anime.episodes_total
    if (total === null) return null
    const listed = episodesList.value.filter((ep) => ep.number <= total).length
    if (listed >= total) return null
    return `${listed.toLocaleString('en-US')} of ${total.toLocaleString('en-US')} episodes listed`
})

type EpisodeFilter = 'all' | 'aired' | 'upcoming'
const episodeFilter = ref<EpisodeFilter>('all')
const EPISODE_FILTERS: EpisodeFilter[] = ['all', 'aired', 'upcoming']
const filteredEpisodes = computed<EpisodeEntry[]>(() => {
    if (episodeFilter.value === 'all') return episodesList.value
    return episodesList.value.filter(ep => ep.status === episodeFilter.value)
})
const episodeCounts = computed(() => ({
    all: episodesList.value.length,
    aired: episodesList.value.filter(ep => ep.status === 'aired').length,
    upcoming: episodesList.value.filter(ep => ep.status === 'upcoming').length,
}))

// Tabs — only show those with content
type TabKey = 'trailer' | 'franchise' | 'episodes' | 'schedule' | 'characters'
const availableTabs = computed<{ key: TabKey; label: string }[]>(() => {
    const tabs: { key: TabKey; label: string }[] = []
    if (hasTrailer.value) tabs.push({ key: 'trailer', label: 'Trailer' })
    if (hasSeasons.value) tabs.push({ key: 'franchise', label: 'Franchise' })
    if (episodesTabEnabled.value && episodesList.value.length) tabs.push({ key: 'episodes', label: 'Episodes' })
    if (schedules.value.length) tabs.push({ key: 'schedule', label: 'Schedule' })
    if (characters.value.length) tabs.push({ key: 'characters', label: 'Characters' })
    return tabs
})

const activeTab = ref<TabKey | null>(null)

const currentTab = computed<TabKey | null>(() => {
    if (activeTab.value && availableTabs.value.some(t => t.key === activeTab.value)) {
        return activeTab.value
    }
    return availableTabs.value[0]?.key ?? null
})

function setTab(key: TabKey) {
    activeTab.value = key
}

// Status dropdown + quick actions
const statusMenuOpen = useDisclosure('statusMenu')
const statusButton = ref<HTMLElement | null>(null)
const statusPlace = ref<{ up: boolean, maxHeight: number } | null>(null)
// The lists' placing code (card 6713) downloads with the first press. Without it the menu opens downwards.
let placing: typeof import('@/Components/ui/splitAttrs') | null = null
function placeStatusMenu() {
    // Six rows of 28 px and the frame.
    const place = statusButton.value && placing?.placeNear(statusButton.value.getBoundingClientRect(), LIST_STATUSES.length * 28 + 10)
    statusPlace.value = place || { up: false, maxHeight: 300 }
}
watch(statusMenuOpen, async (open) => {
    if (open) {
        placing ??= await import('@/Components/ui/splitAttrs').catch(() => null)
        placeStatusMenu()
    }
    placing?.onViewChange(placeStatusMenu, statusMenuOpen.value)
})
onBeforeUnmount(() => placing?.onViewChange(placeStatusMenu, false))
const editModalOpen = ref(false)
const { addEpisode, setStatus } = useListEntries()
const entry = computed(() => currentEntryFor(props.anime.id!, props.list_entry))

function reloadEntry() {
    // The AniTrack rating too: a new or changed score moves it.
    router.reload({ only: ['list_entry', 'anitrack_rating'] })
}

const toast = useToast()
const actionBar = ref<HTMLElement | null>(null)
let editingNew = false

function openEditModal() {
    editingNew = !entry.value
    editModalOpen.value = true
}

async function closeEditModal() {
    editModalOpen.value = false
    // Adding and removing swap the buttons, so the one that opened the dialog is gone.
    await nextTick()
    if (document.activeElement === document.body) actionBar.value?.querySelector('button')?.focus()
}

function onSaved(saved: ListEntryResource) {
    toast.add({
        severity: 'success',
        summary: editingNew ? 'Added to List' : 'List Updated',
        detail: `${displayTitle(props.anime)} — ${LIST_STATUS_LABELS[saved.status]}`,
        life: 3000,
    })
    closeEditModal()
    reloadEntry()
}

function onDeleted() {
    toast.add({ severity: 'info', summary: 'Removed from List', detail: displayTitle(props.anime), life: 3000 })
    closeEditModal()
    reloadEntry()
}

function changeStatus(status: ListStatus) {
    statusMenuOpen.value = false
    statusButton.value?.focus()
    if (entry.value) setStatus(entry.value, status, props.anime.episodes)
}

function incrementProgress() {
    if (entry.value) addEpisode(entry.value, props.anime.episodes)
}

const canIncrement = computed(() => {
    if (!entry.value) return false
    const total = props.anime.episodes
    return total == null || entry.value.progress < total
})

const coverSrc = computed(() => props.anime.cover_image_large || props.anime.cover_image_medium)

function goBack() {
    if (window.history.length > 1) {
        window.history.back()
    } else {
        router.visit(route('anime.index'))
    }
}

// Card 6690: the facts people look for first. Only what is known is in the lines.
const score = computed(() => props.anime.average_score?.toFixed(1) ?? null)
const kindLine = computed(() => {
    const { format, episodes, season, season_year } = props.anime
    return [
        format && formatLabel(format),
        // "Movie · 1 episode" says nothing.
        episodes && !(format === 'MOVIE' && episodes === 1) && episodesLabel(episodes),
        season && season_year && seasonLabel(season, season_year),
        mainStudios.value.map((studio) => studio.name).join(' × '),
    ].filter(Boolean).join(' · ')
})
const factsLine = computed(() => [
    score.value && `★ ${score.value}`,
    props.anime.episodes && episodesLabel(props.anime.episodes),
    props.anime.status && statusLabel(props.anime.status),
].filter(Boolean).join(' · '))

// What an entry in the franchise is, instead of a season number we would have to guess (card 6671).
function franchiseLabel(entry: SeasonEntry): string {
    return [entry.format && formatLabel(entry.format), entry.year].filter(Boolean).join(' · ')
}
</script>

<template>
    <Head :title="displayTitle(anime)">
        <meta name="description" :content="og.description" />
        <meta v-if="og.noindex" name="robots" content="noindex,follow" />
        <link rel="canonical" :href="og.url" />
    </Head>

    <div class="-mx-4 -mt-6">
        <!-- Banner hero -->
        <div class="relative h-64 overflow-hidden bg-gray-900 md:h-80 lg:h-[340px]">
            <div
                class="absolute inset-0"
                :style="anime.cover_image_color
                    ? `background: radial-gradient(circle at 30% 50%, ${anime.cover_image_color}33, transparent 60%), linear-gradient(135deg, ${anime.cover_image_color}55, #111827);`
                    : 'background: linear-gradient(135deg, #1f2937, #030712);'"
            />
            <!-- No banner on phones (Shay, card 6428): it's 180 KB on average, so they keep the
                 colour above. Hiding it isn't enough, a browser downloads hidden images too:
                 only the source for wider screens names the file. -->
            <picture v-if="anime.banner_image" class="absolute inset-0 max-md:hidden">
                <source media="(min-width: 768px)" :srcset="anime.banner_image" />
                <img
                    :src="EMPTY_IMAGE"
                    :alt="displayTitle(anime)"
                    class="h-full w-full object-cover"
                    data-test="anime-banner"
                />
            </picture>
            <div class="absolute inset-0 bg-gradient-to-b from-black/20 via-black/40 to-gray-950" />

            <button
                type="button"
                class="absolute left-4 top-4 flex items-center gap-1.5 rounded-lg bg-black/50 px-3 py-1.5 text-xs text-gray-100 backdrop-blur-md transition hover:bg-black/70 md:left-6 md:top-6"
                @click="goBack"
            >
                <svg viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5">
                    <path fill-rule="evenodd" d="M12.707 4.293a1 1 0 010 1.414L8.414 10l4.293 4.293a1 1 0 01-1.414 1.414l-5-5a1 1 0 010-1.414l5-5a1 1 0 011.414 0z" clip-rule="evenodd" />
                </svg>
                Back
            </button>
        </div>

        <!-- Hero content -->
        <div class="container relative mx-auto -mt-40 px-4 md:-mt-44">
            <div class="flex flex-col items-start gap-5 md:flex-row md:items-end md:gap-8">
                <!-- Cover -->
                <div class="w-36 shrink-0 overflow-hidden rounded-xl bg-gray-800 shadow-2xl ring-1 ring-gray-800 md:w-48 lg:w-56">
                    <!-- A fixed shape (AniList's covers are about 5:7), so nothing moves when it arrives. -->
                    <div v-if="coverSrc" class="aspect-[5/7]">
                        <CoverImage
                            :src="coverSrc"
                            :alt="displayTitle(anime)"
                            :color="anime.cover_image_color"
                            eager
                            priority
                        />
                    </div>
                </div>

                <!-- Title block -->
                <div class="min-w-0 flex-1 pb-2">
                    <div class="mb-2 font-mono text-[11px] uppercase tracking-[0.1em] text-gray-300 drop-shadow" data-test="anime-kind">
                        {{ kindLine }}
                    </div>
                    <h1 class="text-3xl font-bold tracking-tight text-gray-100 drop-shadow-lg sm:text-4xl md:text-5xl">
                        {{ displayTitle(anime) }}
                    </h1>
                    <p
                        v-if="anime.title_english && anime.title_romaji !== anime.title_english"
                        class="mt-2 text-sm text-gray-300 drop-shadow"
                    >
                        {{ anime.title_romaji }}
                    </p>
                    <p v-if="anime.title_native" class="text-xs text-gray-400 drop-shadow">{{ anime.title_native }}</p>

                    <!-- On phones the info box is two screens down, after the synopsis. -->
                    <p v-if="factsLine" class="mt-3 text-sm font-medium text-gray-100 drop-shadow md:hidden" data-test="anime-facts">
                        {{ factsLine }}
                    </p>

                    <div v-if="anime.genres?.length" class="mt-4 flex flex-wrap gap-1.5">
                        <Link
                            v-for="g in anime.genres"
                            :key="g.id"
                            :href="route('anime.index', { 'filter[genre]': g.name })"
                            class="rounded-full border border-gray-700/80 bg-gray-900/60 px-3 py-1 text-xs text-gray-200 backdrop-blur-md transition hover:border-primary-400 hover:text-primary-300"
                        >
                            {{ g.name }}
                        </Link>
                    </div>
                </div>
            </div>

            <!-- Action bar -->
            <div ref="actionBar" class="mt-8 flex flex-wrap items-center gap-3 rounded-xl border border-gray-800 bg-gray-900/70 px-4 py-3 backdrop-blur-sm md:px-5">
                <template v-if="isAuthenticated && entry">
                    <!-- Status dropdown -->
                    <div ref="statusMenu" class="relative">
                        <button
                            ref="statusButton"
                            type="button"
                            class="inline-flex items-center gap-2 rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-xs text-gray-200 transition hover:bg-gray-700"
                            :aria-expanded="statusMenuOpen"
                            @click="statusMenuOpen = !statusMenuOpen"
                        >
                            <span class="h-1.5 w-1.5 rounded-full" :class="statusDotClass(entry.status)" />
                            {{ LIST_STATUS_LABELS[entry.status] }}
                            <svg viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3 text-gray-400">
                                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                            </svg>
                        </button>
                        <div
                            v-if="statusMenuOpen && statusPlace"
                            :class="statusPlace.up ? 'bottom-full mb-1' : 'top-full mt-1'"
                            :style="{ maxHeight: `${statusPlace.maxHeight}px` }"
                            class="absolute left-0 z-50 min-w-[170px] overflow-y-auto rounded-lg border border-gray-700 bg-gray-900 p-1 shadow-lg"
                        >
                            <button
                                v-for="s in LIST_STATUSES"
                                :key="s"
                                type="button"
                                class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-xs text-gray-200 transition hover:bg-gray-800"
                                :class="entry.status === s ? 'bg-gray-800' : ''"
                                @click="changeStatus(s)"
                            >
                                <span class="h-1.5 w-1.5 rounded-full" :class="statusDotClass(s)" />
                                {{ LIST_STATUS_LABELS[s] }}
                                <svg
                                    v-if="entry.status === s"
                                    viewBox="0 0 20 20"
                                    fill="currentColor"
                                    class="ml-auto h-3 w-3 text-gray-400"
                                >
                                    <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="hidden h-6 w-px bg-gray-800 sm:block" />
                    <div class="text-sm">
                        <span class="font-mono font-medium text-gray-100">{{ entry.progress }} / {{ anime.episodes ?? '?' }}</span>
                        <span class="ml-2 text-gray-500">episodes</span>
                    </div>
                    <!-- 0 is "no score" (card 6671). -->
                    <template v-if="entry.display_score">
                        <div class="hidden h-6 w-px bg-gray-800 sm:block" />
                        <div class="text-sm">
                            <span class="font-mono text-gray-100">★ {{ entry.display_score }}</span>
                            <span class="ml-2 text-gray-500">your score</span>
                        </div>
                    </template>

                    <div class="flex-1" />

                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-primary-500 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-primary-600 aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
                        :aria-disabled="!canIncrement || undefined"
                        @click="incrementProgress"
                    >
                        <svg viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5">
                            <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd" />
                        </svg>
                        +1 episode
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 bg-gray-800 px-3 py-1.5 text-xs text-gray-200 transition hover:bg-gray-700"
                        @click="openEditModal"
                    >
                        <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" class="h-3.5 w-3.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 3l3 3-9 9H5v-3l9-9zM13 4l3 3" />
                        </svg>
                        Edit
                    </button>
                </template>
                <template v-else-if="isAuthenticated">
                    <div class="text-sm text-gray-400">Not in your list</div>
                    <div class="flex-1" />
                    <AppButton label="Add to List" size="small" @click="openEditModal" />
                </template>
                <template v-else>
                    <div class="min-w-0 flex-1 text-sm text-gray-400">
                        <Link :href="route('register', { redirect: page.url })" class="text-primary-400 transition hover:text-primary-300">Create a free account</Link>
                        or
                        <Link :href="route('login', { redirect: page.url })" class="text-primary-400 transition hover:text-primary-300">Sign in</Link>
                        to track this anime
                    </div>
                    <!-- The same button as for a member, in the same place (card 6688). -->
                    <AppButton label="Add to List" size="small" :href="route('register', { redirect: page.url })" />
                </template>
            </div>

            <ListEntryDialog
                v-if="editModalOpen"
                :anime="anime"
                :entry="entry"
                @close="closeEditModal"
                @saved="onSaved"
                @deleted="onDeleted"
            />
        </div>

        <!-- Main grid -->
        <div class="container mx-auto mt-10 px-4 pb-16">
            <div class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <!-- Left column -->
                <div class="min-w-0 space-y-8">
                    <!-- Synopsis -->
                    <section v-if="anime.synopsis">
                        <div class="mb-3 font-mono text-[11px] uppercase tracking-[0.1em] text-gray-500">Synopsis</div>
                        <div class="prose prose-invert prose-p:text-gray-200 prose-p:leading-relaxed max-w-none text-[15px]">
                            <!-- AnimeResource strips the synopsis down to a few formatting tags. -->
                            <!-- eslint-disable-next-line vue/no-v-html -->
                            <div v-html="anime.synopsis" />
                        </div>
                    </section>

                    <!-- Tabs -->
                    <section v-if="availableTabs.length">
                        <div class="flex items-center gap-1 overflow-x-auto border-b border-gray-800 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                            <button
                                v-for="t in availableTabs"
                                :key="t.key"
                                type="button"
                                class="-mb-px whitespace-nowrap border-b-2 px-3.5 py-2.5 text-sm transition"
                                :class="currentTab === t.key
                                    ? 'border-primary-400 font-medium text-primary-400'
                                    : 'border-transparent text-gray-400 hover:text-gray-200'"
                                @click="setTab(t.key)"
                            >
                                {{ t.label }}
                            </button>
                        </div>

                        <div class="pt-5">
                            <!-- Trailer -->
                            <div v-if="currentTab === 'trailer' && trailer">
                                <TrailerFacade :trailer="trailer" :title="displayTitle(anime)" />
                            </div>

                            <!-- Franchise -->
                            <div v-else-if="currentTab === 'franchise'">
                                <div class="mb-4 flex items-baseline justify-between">
                                    <div>
                                        <div class="font-mono text-[11px] uppercase tracking-[0.08em] text-gray-500">Franchise timeline</div>
                                        <div class="mt-1 text-sm text-gray-400">{{ seasons.length }} entries</div>
                                    </div>
                                </div>
                                <div class="relative pl-7">
                                    <div class="absolute bottom-2 left-[11px] top-2 w-px bg-gray-800" />
                                    <div
                                        v-for="s in seasons"
                                        :key="s.id"
                                        data-test="franchise-entry"
                                        class="relative pb-3 last:pb-0"
                                    >
                                        <div
                                            class="absolute -left-[22px] top-5 flex h-4 w-4 items-center justify-center rounded-full border-2"
                                            :class="s.is_current
                                                ? 'border-primary-400 bg-primary-400 shadow-[0_0_0_4px_rgba(129,140,248,0.15)]'
                                                : 'border-gray-700 bg-gray-900'"
                                        />
                                        <component
                                            :is="s.slug && !s.is_current ? 'Link' : 'div'"
                                            v-bind="s.slug && !s.is_current ? { href: route('anime.show', { anime: s.slug }) } : {}"
                                            class="flex items-center gap-4 rounded-xl border bg-gray-900/50 p-3 transition"
                                            :class="s.is_current
                                                ? 'border-primary-400/60'
                                                : 'border-gray-800 hover:border-gray-700'"
                                        >
                                            <div class="h-[78px] w-[56px] shrink-0 overflow-hidden rounded-md bg-gray-800">
                                                <CoverImage
                                                    v-if="s.cover_image_medium"
                                                    :src="s.cover_image_medium"
                                                    :alt="s.title_english || s.title_romaji"
                                                />
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div class="mb-1 flex flex-wrap items-center gap-2">
                                                    <span class="font-mono text-[10px] uppercase tracking-[0.08em] text-gray-500">
                                                        {{ franchiseLabel(s) }}
                                                    </span>
                                                    <span
                                                        v-if="s.is_current"
                                                        class="rounded-full bg-primary-400/10 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wider text-primary-300"
                                                    >
                                                        This page
                                                    </span>
                                                </div>
                                                <div class="truncate text-sm font-medium text-gray-100">
                                                    {{ s.title_english || s.title_romaji }}
                                                </div>
                                                <div v-if="s.episodes" class="mt-1 font-mono text-xs text-gray-400">
                                                    {{ episodesLabel(s.episodes) }}
                                                </div>
                                            </div>
                                            <ScoreBadge :score="s.average_score" size="sm" />
                                        </component>
                                    </div>
                                </div>
                            </div>

                            <!-- Episodes -->
                            <div v-else-if="currentTab === 'episodes'">
                                <p v-if="missingEpisodes" class="mb-3 text-sm text-gray-400">
                                    {{ missingEpisodes }}
                                </p>
                                <div class="mb-3 flex flex-wrap items-center gap-1.5">
                                    <button
                                        v-for="f in EPISODE_FILTERS"
                                        :key="f"
                                        type="button"
                                        class="rounded-full border px-3 py-1 text-xs transition"
                                        :class="episodeFilter === f
                                            ? 'border-primary-400 bg-primary-400/10 text-primary-300'
                                            : 'border-gray-700 bg-gray-800 text-gray-400 hover:border-gray-600 hover:text-gray-200'"
                                        @click="episodeFilter = f"
                                    >
                                        <span class="capitalize">{{ f }}</span>
                                        <span class="ml-1.5 font-mono text-[11px] text-gray-500">{{ episodeCounts[f] }}</span>
                                    </button>
                                </div>

                                <div v-if="!filteredEpisodes.length" class="rounded-xl border border-dashed border-gray-700 bg-gray-900/30 px-6 py-10 text-center text-sm text-gray-500">
                                    No episodes match this filter.
                                </div>

                                <div v-else class="overflow-hidden rounded-xl border border-gray-800 bg-gray-900/50">
                                    <div class="hidden grid-cols-[3rem_minmax(0,1fr)_10rem_5rem] gap-3 border-b border-gray-800 px-4 py-2 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500 md:grid">
                                        <div>EP</div>
                                        <div>Title</div>
                                        <div>Air date</div>
                                        <div>Runtime</div>
                                    </div>
                                    <div
                                        v-for="(ep, i) in filteredEpisodes"
                                        :key="ep.number"
                                        class="grid grid-cols-[3rem_minmax(0,1fr)] items-center gap-3 px-4 py-3 md:grid-cols-[3rem_minmax(0,1fr)_10rem_5rem]"
                                        :class="i > 0 ? 'border-t border-gray-800' : ''"
                                    >
                                        <div class="font-mono text-xs font-semibold text-primary-400">
                                            {{ String(ep.number).padStart(2, '0') }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="truncate text-sm font-medium text-gray-100">
                                                    {{ ep.title || `Episode ${ep.number}` }}
                                                </span>
                                                <span
                                                    v-if="ep.status === 'upcoming'"
                                                    class="rounded-full bg-primary-400/10 px-2 py-0.5 font-mono text-[10px] font-medium uppercase tracking-wider text-primary-300"
                                                >
                                                    Upcoming
                                                </span>
                                                <span
                                                    v-else-if="ep.status === 'unknown' && anime.status !== 'CANCELLED'"
                                                    class="rounded-full border border-dashed border-gray-700 px-2 py-0.5 font-mono text-[10px] font-medium uppercase tracking-wider text-gray-500"
                                                >
                                                    TBA
                                                </span>
                                            </div>
                                            <div class="mt-1 flex items-center gap-2 text-[11px] text-gray-500 md:hidden">
                                                <span v-if="ep.air_date" class="font-mono">{{ episodeDate(ep) }}</span>
                                                <span v-if="ep.air_date && ep.status === 'upcoming'" class="font-mono text-primary-400">
                                                    · {{ formatCountdown(ep.air_date) }}
                                                </span>
                                                <span v-if="ep.runtime_minutes" class="font-mono">· {{ ep.runtime_minutes }}m</span>
                                            </div>
                                        </div>
                                        <div class="hidden font-mono text-xs text-gray-400 md:block">
                                            <template v-if="ep.air_date">
                                                <div>{{ episodeDate(ep) }}</div>
                                                <div v-if="ep.status === 'upcoming'" class="text-primary-400">
                                                    {{ formatCountdown(ep.air_date) }}
                                                </div>
                                            </template>
                                            <template v-else>
                                                <span class="text-gray-600">—</span>
                                            </template>
                                        </div>
                                        <div class="hidden font-mono text-xs text-gray-400 md:block">
                                            <template v-if="ep.runtime_minutes">{{ ep.runtime_minutes }} min</template>
                                            <span v-else class="text-gray-600">—</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Schedule -->
                            <div v-else-if="currentTab === 'schedule'" class="overflow-hidden rounded-xl border border-gray-800 bg-gray-900/50">
                                <div
                                    v-for="(s, i) in schedules"
                                    :key="s.id"
                                    class="flex items-center gap-4 px-4 py-3"
                                    :class="i > 0 ? 'border-t border-gray-800' : ''"
                                >
                                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md bg-gray-800 font-mono text-xs font-semibold text-gray-300">
                                        {{ String(s.episode).padStart(2, '0') }}
                                    </div>
                                    <div class="flex-1">
                                        <div class="text-sm font-medium text-gray-100">Episode {{ s.episode }}</div>
                                        <div class="mt-0.5 font-mono text-[11px] text-gray-500">{{ formatLocalDate(s.airs_at) }}</div>
                                    </div>
                                    <div class="font-mono text-xs font-medium text-primary-400">
                                        {{ formatCountdown(s.airs_at) }}
                                    </div>
                                </div>
                            </div>

                            <!-- Characters -->
                            <div v-else-if="currentTab === 'characters'" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <div
                                    v-for="char in displayCharacters"
                                    :key="char.id"
                                    class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900/50"
                                >
                                    <div class="flex items-stretch justify-between gap-2">
                                        <div class="flex min-w-0 flex-1 items-center gap-2 p-2">
                                            <div class="h-14 w-14 shrink-0 overflow-hidden rounded-md bg-gray-800">
                                                <img
                                                    v-if="char.image_medium"
                                                    :src="char.image_medium"
                                                    :alt="char.name_full"
                                                    class="h-full w-full object-cover"
                                                    loading="lazy"
                                                />
                                            </div>
                                            <div class="min-w-0">
                                                <p class="truncate text-sm font-medium text-gray-100">{{ char.name_full }}</p>
                                                <p v-if="char.role" class="font-mono text-[10px] uppercase tracking-wider text-gray-500">
                                                    {{ char.role === 'MAIN' ? 'Main' : char.role === 'SUPPORTING' ? 'Supporting' : 'Background' }}
                                                </p>
                                            </div>
                                        </div>
                                        <div
                                            v-if="char.voice_actors?.length"
                                            class="flex min-w-0 flex-1 flex-col justify-center gap-1 p-2"
                                        >
                                            <div
                                                v-for="va in sortedVoiceActors(char.voice_actors)"
                                                :key="`${va.id}-${va.language}`"
                                                class="flex items-center justify-end gap-2"
                                            >
                                                <span class="shrink-0 rounded bg-gray-800 px-1.5 py-0.5 font-mono text-[10px] font-semibold uppercase text-gray-400">
                                                    {{ languageLabel(va.language) }}
                                                </span>
                                                <div class="min-w-0 text-right">
                                                    <component
                                                        :is="voiceActorPagesEnabled && voiceActorRoute(va) ? 'Link' : 'span'"
                                                        v-bind="voiceActorPagesEnabled && voiceActorRoute(va)
                                                            ? { href: voiceActorRoute(va) }
                                                            : {}"
                                                        class="block truncate text-sm"
                                                        :class="voiceActorPagesEnabled && voiceActorRoute(va)
                                                            ? 'text-primary-400 hover:text-primary-300 transition'
                                                            : 'text-gray-300'"
                                                    >
                                                        {{ va.name_full }}
                                                    </component>
                                                </div>
                                                <div class="h-10 w-10 shrink-0 overflow-hidden rounded-md bg-gray-800">
                                                    <img
                                                        v-if="va.image_medium"
                                                        :src="va.image_medium"
                                                        :alt="va.name_full"
                                                        class="h-full w-full object-cover"
                                                        loading="lazy"
                                                    />
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Right sidebar -->
                <aside class="space-y-4">
                    <!-- Info grid -->
                    <div class="rounded-xl border border-gray-800 bg-gray-900/50 p-5">
                        <div class="grid grid-cols-2 gap-x-4 gap-y-4">
                            <div>
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">AniList score</div>
                                <div class="text-sm font-medium text-gray-100">{{ score ? `★ ${score} / 10` : '—' }}</div>
                            </div>
                            <div v-if="anitrackRatingEnabled" data-test="anitrack-rating">
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">AniTrack rating</div>
                                <div v-if="anitrack_rating" class="text-sm font-medium text-gray-100">
                                    ★ {{ anitrack_rating.average.toFixed(1) }}
                                    <span class="font-normal text-gray-500">· {{ anitrack_rating.count.toLocaleString('en-US') }} ratings</span>
                                </div>
                                <div v-else class="text-sm font-medium text-gray-400">No Rating Yet</div>
                            </div>
                            <div v-if="anime.popularity">
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">Popularity</div>
                                <div class="text-sm font-medium text-gray-100">On {{ anime.popularity.toLocaleString('en-US') }} AniList list{{ anime.popularity === 1 ? '' : 's' }}</div>
                            </div>
                            <div>
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">Format</div>
                                <div class="text-sm font-medium text-gray-100">{{ formatLabel(anime.format) }}</div>
                            </div>
                            <div>
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">Episodes</div>
                                <div class="text-sm font-medium text-gray-100">{{ anime.episodes ?? '?' }}</div>
                            </div>
                            <div v-if="anime.duration">
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">Duration</div>
                                <div class="text-sm font-medium text-gray-100">{{ anime.duration }} min</div>
                            </div>
                            <div v-if="anime.season && anime.season_year">
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">Season</div>
                                <div class="text-sm font-medium text-gray-100">{{ seasonLabel(anime.season, anime.season_year) }}</div>
                            </div>
                            <div v-if="anime.aired" class="col-span-2" data-test="aired">
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">{{ anime.aired.label }}</div>
                                <div class="text-sm font-medium text-gray-100">{{ anime.aired.text }}</div>
                            </div>
                            <div v-if="anime.source">
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">Source</div>
                                <div class="text-sm font-medium text-gray-100">{{ sourceLabel(anime.source) }}</div>
                            </div>
                            <div>
                                <div class="mb-1 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">Status</div>
                                <div class="text-sm font-medium text-gray-100">{{ anime.status ? statusLabel(anime.status) : 'Unknown' }}</div>
                            </div>
                        </div>

                        <div v-if="mainStudios.length" class="mt-5 border-t border-gray-800 pt-4">
                            <div class="mb-2 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">
                                Studio{{ mainStudios.length > 1 ? 's' : '' }}
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <component
                                    :is="studioPagesEnabled && studioRoute(s) ? 'Link' : 'span'"
                                    v-for="s in mainStudios"
                                    :key="s.id"
                                    v-bind="studioPagesEnabled && studioRoute(s) ? { href: studioRoute(s) } : {}"
                                    class="rounded-full border border-gray-700 bg-gray-800 px-2.5 py-1 text-xs font-medium transition"
                                    :class="studioPagesEnabled && studioRoute(s)
                                        ? 'text-gray-100 hover:border-primary-400 hover:text-primary-300'
                                        : 'text-gray-200'"
                                >
                                    {{ s.name }}
                                </component>
                            </div>
                        </div>

                        <div v-if="otherStudios.length" class="mt-4">
                            <div class="mb-2 font-mono text-[10px] uppercase tracking-[0.1em] text-gray-500">Producers</div>
                            <div class="flex flex-wrap gap-1.5">
                                <component
                                    :is="studioPagesEnabled && studioRoute(s) ? 'Link' : 'span'"
                                    v-for="s in otherStudios"
                                    :key="s.id"
                                    v-bind="studioPagesEnabled && studioRoute(s) ? { href: studioRoute(s) } : {}"
                                    class="rounded-full border border-gray-700 px-2.5 py-1 text-xs transition"
                                    :class="studioPagesEnabled && studioRoute(s)
                                        ? 'text-gray-300 hover:border-primary-400 hover:text-primary-300'
                                        : 'text-gray-300'"
                                >
                                    {{ s.name }}
                                </component>
                            </div>
                        </div>
                    </div>

                    <!-- External links -->
                    <div v-if="anime.external_ids?.length" class="rounded-xl border border-gray-800 bg-gray-900/50 p-5">
                        <div class="mb-3 font-mono text-[11px] uppercase tracking-[0.1em] text-gray-500">External links</div>
                        <div class="flex flex-wrap gap-1.5">
                            <a
                                v-for="link in anime.external_ids"
                                :key="link.id"
                                :href="link.url ?? '#'"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="rounded-full border border-gray-700 px-2.5 py-1 text-xs text-gray-300 transition hover:border-primary-400 hover:text-primary-300"
                            >
                                {{ link.platform }}
                            </a>
                        </div>
                    </div>

                    <!-- Related preview -->
                    <div v-if="relations.length" class="rounded-xl border border-gray-800 bg-gray-900/50 p-5">
                        <div class="mb-2 font-mono text-[11px] uppercase tracking-[0.1em] text-gray-500">Related</div>
                        <Link
                            v-for="rel in relations"
                            :key="rel.id"
                            :href="rel.related_anime?.slug ? route('anime.show', { anime: rel.related_anime.slug }) : '#'"
                            class="group flex items-center gap-3 border-t border-gray-800 py-2.5 first:border-t-0"
                        >
                            <div class="h-14 w-10 shrink-0 overflow-hidden rounded-md bg-gray-800">
                                <CoverImage
                                    v-if="rel.related_anime?.cover_image_medium"
                                    :src="rel.related_anime.cover_image_medium"
                                    :alt="rel.related_anime.title_english || rel.related_anime.title_romaji"
                                />
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium text-gray-200 transition group-hover:text-primary-300">
                                    {{ rel.related_anime?.title_english || rel.related_anime?.title_romaji }}
                                </div>
                                <div class="mt-0.5 font-mono text-[10px] uppercase tracking-wider text-gray-500">
                                    {{ relationLabel(rel.relation_type) }}
                                </div>
                            </div>
                        </Link>
                    </div>
                </aside>
            </div>

            <!-- Recommendations row -->
            <div v-if="recommendations.length" class="mt-14 border-t border-gray-800 pt-10">
                <div class="mb-5">
                    <div class="font-mono text-[11px] uppercase tracking-[0.1em] text-gray-500">If you like this, try</div>
                    <h2 class="mt-1 text-xl font-semibold text-gray-100">You might also enjoy</h2>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8">
                    <Link
                        v-for="rec in recommendations"
                        :key="rec.id ?? rec.anilist_id"
                        :href="rec.slug ? route('anime.show', { anime: rec.slug }) : '#'"
                        class="group"
                    >
                        <div class="aspect-[3/4] overflow-hidden rounded-lg bg-gray-800 transition group-hover:ring-1 group-hover:ring-gray-600">
                            <CoverImage
                                v-if="rec.cover_image_large || rec.cover_image_medium"
                                :src="rec.cover_image_large || rec.cover_image_medium"
                                :alt="rec.title_english || rec.title_romaji"
                                :color="rec.cover_image_color"
                                img-class="transition-transform group-hover:scale-105"
                            />
                        </div>
                        <div class="mt-2 line-clamp-2 text-xs font-medium text-gray-200 transition group-hover:text-primary-300">
                            {{ rec.title_english || rec.title_romaji }}
                        </div>
                        <div class="mt-1 flex items-center gap-1.5 font-mono text-[10px] uppercase tracking-wider text-gray-500">
                            <span v-if="rec.average_score != null">★ {{ rec.average_score.toFixed(1) }}</span>
                            <span v-if="rec.average_score != null && rec.format">·</span>
                            <span v-if="rec.format">{{ rec.format.replace(/_/g, ' ') }}</span>
                        </div>
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>
