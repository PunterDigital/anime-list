import { computed, onMounted, onUnmounted, ref, watch, type Ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useRenderLimit } from '@/composables/useRenderLimit'
import type { ListEntryResource, ListStatus, ListViewMode } from '@/types'
import { LIST_STATUSES } from '@/types'

export type ListTab = ListStatus | 'all'

export const LIST_SORTS = [
    { label: 'Recently updated', value: '-updated_at' },
    { label: 'Score', value: '-score' },
    { label: 'Title A–Z', value: 'title' },
    { label: 'Progress', value: '-progress' },
]

const VIEW_MODES: ListViewMode[] = ['card', 'compact', 'table']

const title = (entry: ListEntryResource) => entry.anime?.title_english || entry.anime?.title_romaji || ''

function sortValue(entry: ListEntryResource, field: string): string | number {
    if (field === 'score') return entry.score ?? -1
    if (field === 'title') return title(entry).toLowerCase()
    if (field === 'progress') return entry.progress / (entry.anime?.episodes || 1)
    return new Date(entry.updated_at).getTime()
}

/**
 * Tabs, search, genres, sort and view of a list: My List and the public list (cards 6676, 6712).
 *
 * All of it is in the address, so Back and a reload bring back the same titles in the same
 * place, and the server renders them that way at once.
 *
 * @param source changes when the page got new entries; +1 and other edits don't count
 * @param storageKey where this page remembers the view someone picked
 */
export function useListView(entries: Ref<ListEntryResource[]>, source: () => unknown, storageKey: string) {
    const page = usePage()
    // Inertia sets the address before it draws a page, so in the browser it's always this one.
    const query = new URLSearchParams(typeof window === 'undefined' ? page.url.split('?')[1] : window.location.search)
    const pick = <T extends string>(name: string, allowed: readonly T[], fallback: T): T =>
        allowed.find(value => value === query.get(name)) ?? fallback

    const status = ref<ListTab>(pick<ListTab>('status', LIST_STATUSES, 'all'))
    const sort = ref(pick('sort', LIST_SORTS.map(s => s.value), '-updated_at'))
    const text = ref(query.get('q') ?? '')
    const genres = ref(query.getAll('genre'))
    const viewMode = ref<ListViewMode>(pick('view', VIEW_MODES, 'card'))

    function matching(): ListEntryResource[] {
        const words = text.value.trim().toLowerCase()
        const [direction, field] = sort.value.startsWith('-') ? [-1, sort.value.slice(1)] as const : [1, sort.value] as const

        return entries.value
            .filter(entry => status.value === 'all' || entry.status === status.value)
            .filter(entry => !words
                || entry.anime?.title_english?.toLowerCase().includes(words)
                || entry.anime?.title_romaji?.toLowerCase().includes(words))
            .filter(entry => genres.value.every(genre => entry.anime?.genres?.some(g => g.name === genre)))
            .sort((a, b) => {
                const [x, y] = [sortValue(a, field), sortValue(b, field)]
                return x < y ? -direction : x > y ? direction : 0
            })
    }

    // Card 6666: which titles are shown, and their order, is settled when someone picks a tab, a
    // sort or a filter. +1 used to move the card to the top, and the next press hit another title.
    const shownIds = ref(matching().map(entry => entry.id))
    watch([status, sort, text, genres, source], () => {
        shownIds.value = matching().map(entry => entry.id)
    })
    const filtered = computed(() => {
        const byId = new Map(entries.value.map(entry => [entry.id, entry]))
        return shownIds.value.map(id => byId.get(id)).filter(entry => entry !== undefined)
    })

    const { visible, remaining, showMore, limit, step } =
        useRenderLimit(filtered, [status, sort, text, genres], Number(query.get('show')) || 0)

    const counts = computed(() => {
        const byStatus: Partial<Record<ListTab, number>> = { all: entries.value.length }
        for (const entry of entries.value) byStatus[entry.status] = (byStatus[entry.status] ?? 0) + 1
        return byStatus
    })

    const allGenres = computed(() =>
        [...new Set(entries.value.flatMap(entry => (entry.anime?.genres ?? []).map(genre => genre.name)))].sort())

    const isFiltered = computed(() => status.value !== 'all' || !!text.value.trim() || genres.value.length > 0)

    function clearFilters() {
        status.value = 'all'
        text.value = ''
        genres.value = []
    }

    function setViewMode(mode: ListViewMode) {
        viewMode.value = mode
        localStorage.setItem(storageKey, mode)
    }

    const search = computed(() => {
        const params = new URLSearchParams()
        if (status.value !== 'all') params.set('status', status.value)
        if (text.value.trim()) params.set('q', text.value.trim())
        for (const genre of genres.value) params.append('genre', genre)
        if (sort.value !== '-updated_at') params.set('sort', sort.value)
        if (viewMode.value !== 'card') params.set('view', viewMode.value)
        if (limit.value > step) params.set('show', String(limit.value))
        return params.toString()
    })

    let typing: ReturnType<typeof setTimeout> | undefined
    const path = page.url.split('?')[0]

    function saveAddress() {
        clearTimeout(typing)
        typing = undefined
        const url = search.value ? `${path}?${search.value}` : path!
        if (url !== page.url) router.replace({ url, preserveState: true, preserveScroll: true })
    }

    watch([status, sort, genres, viewMode, limit], saveAddress)
    // Safari allows 100 address changes in 30 seconds.
    watch(text, () => {
        clearTimeout(typing)
        typing = setTimeout(saveAddress, 300)
    })

    let stopListening: (() => void) | undefined
    onMounted(() => {
        if (!query.has('view')) {
            viewMode.value = VIEW_MODES.find(mode => mode === localStorage.getItem(storageKey)) ?? 'card'
        }
        // A title pressed right after typing: the address is saved before the page is left.
        stopListening = router.on('before', () => {
            if (typing) saveAddress()
        })
    })
    onUnmounted(() => {
        clearTimeout(typing)
        stopListening?.()
    })

    return {
        status, sort, text, genres, viewMode, setViewMode,
        filtered, visible, remaining, showMore,
        counts, allGenres, isFiltered, clearFilters,
    }
}
