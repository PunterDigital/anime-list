import { reactive } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useFeature } from '@/composables/useFeature'
import type { BrowseFilters } from '@/types'

const NAMES = ['search', 'format', 'status', 'season', 'season_year', 'year_from', 'year_to', 'genre', 'studio'] as const

export function useBrowseFilters() {
    // From the page's own address, which the server knows too (card 6707): with
    // window.location the browser's first render disagreed with the server's HTML.
    const params = new URLSearchParams(usePage().url.split('?')[1])
    // Card 6682: several genres, formats and statuses, and a range of years.
    const multi = useFeature('multi-filters')

    const text = (name: string) => params.get(`filter[${name}]`) || undefined
    const list = (name: string) => (text(name)?.split(',') ?? []) as never[]
    const number = (name: string) => Number(text(name)) || undefined

    const filters = reactive<BrowseFilters>({
        search: text('search'),
        format: list('format'),
        status: list('status'),
        season: text('season') as BrowseFilters['season'],
        season_year: number('season_year'),
        year_from: number('year_from'),
        year_to: number('year_to'),
        genre: list('genre'),
        studio: number('studio'),
        sort: params.get('sort') || undefined,
    })
    // An old link with one year is a range of that year.
    if (multi.value && filters.season_year) {
        filters.year_from = filters.year_to = filters.season_year
        filters.season_year = undefined
    }

    function applyFilters() {
        const { year_from: from, year_to: to } = filters
        if (from && to && from > to) Object.assign(filters, { year_from: to, year_to: from })

        const query: Record<string, string> = {}
        for (const name of NAMES) {
            const value = String(filters[name] ?? '').trim()
            if (value) query[`filter[${name}]`] = value
        }
        if (filters.sort) query.sort = filters.sort

        router.get(route('anime.index'), query, {
            preserveState: true,
            // Picking the second genre shouldn't scroll the filters away.
            preserveScroll: multi.value,
        })
    }

    function clearFilters() {
        for (const name of NAMES) Object.assign(filters, { [name]: Array.isArray(filters[name]) ? [] : undefined })
        filters.sort = undefined
        applyFilters()
    }

    return {
        filters,
        multi,
        applyFilters,
        clearFilters,
    }
}
