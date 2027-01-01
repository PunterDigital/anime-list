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
 * Written exactly as Laravel writes it back in the page's url: sorted by name, everything but
 * letters, digits and -_.~ escaped. Otherwise a reload is a new page to Inertia, at the top.
 */
function queryString(values: Record<string, string>): string {
    const escape = (value: string) => encodeURIComponent(value).replace(/[!'()*]/g, c => `%${c.charCodeAt(0).toString(16).toUpperCase()}`)
    return Object.entries(values)
        .filter(([, value]) => value !== '')
        .sort(([a], [b]) => (a < b ? -1 : 1))
        .map(([name, value]) => `${name}=${escape(value)}`)
        .join('&')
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
    const genres = ref(query.get('genres')?.split(',') ?? [])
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

    const isFiltered = computed(() => !!text.value.trim() || genres.value.length > 0)

    function clearFilters() {
        status.value = 'all'
        text.value = ''
        genres.value = []
    }

    function setViewMode(mode: ListViewMode) {
        viewMode.value = mode
        localStorage.setItem(storageKey, mode)
    }

    const search = computed(() => queryString({
        genres: genres.value.join(','),
        q: text.value.trim(),
        show: limit.value > step ? String(limit.value) : '',
        sort: sort.value === '-updated_at' ? '' : sort.value,
        status: status.value === 'all' ? '' : status.value,
        view: viewMode.value === 'card' ? '' : viewMode.value,
    }))

    let typing: ReturnType<typeof setTimeout> | undefined
    const path = page.url.split('?')[0]

    const address = () => search.value ? `${path}?${search.value}` : path!

    function saveAddress() {
        clearTimeout(typing)
        typing = undefined
        const url = address()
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
        // A title pressed right after typing. router.replace() is too late here: Inertia drops it
        // for the visit that is starting, so this writes the history entry itself.
        stopListening = router.on('before', () => {
            if (!typing) return
            clearTimeout(typing)
            typing = undefined
            const url = address()
            const state = window.history.state
            // Encrypted for someone signed in (card 7140): then only the address changes, which is what this reads.
            const saved = state?.page instanceof ArrayBuffer ? state.page : { ...state?.page, url }
            window.history.replaceState({ ...state, page: saved }, '', url)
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
