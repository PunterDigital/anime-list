import type { BrowseFilters, FilterOption } from '@/types/anime'

export const formatOptions = [
    { id: 'TV', name: 'TV' },
    { id: 'TV_SHORT', name: 'TV Short' },
    { id: 'MOVIE', name: 'Movie' },
    { id: 'OVA', name: 'OVA' },
    { id: 'ONA', name: 'ONA' },
    { id: 'SPECIAL', name: 'Special' },
    { id: 'MUSIC', name: 'Music' },
]

export const statusOptions = [
    { id: 'RELEASING', name: 'Airing' },
    { id: 'FINISHED', name: 'Finished' },
    { id: 'NOT_YET_RELEASED', name: 'Not Yet Aired' },
    { id: 'CANCELLED', name: 'Cancelled' },
    { id: 'HIATUS', name: 'Hiatus' },
]

export const seasonOptions = [
    { id: 'WINTER', name: 'Winter' },
    { id: 'SPRING', name: 'Spring' },
    { id: 'SUMMER', name: 'Summer' },
    { id: 'FALL', name: 'Fall' },
]

const nameOf = (options: FilterOption[], id: unknown) => options.find((option) => option.id === id)?.name ?? String(id)

/** The filters that are on (the search and the sort aren't filters), in the sidebar's order. */
export function filterChips(filters: BrowseFilters, studio: FilterOption | null) {
    const chips: { key: keyof BrowseFilters, label: string }[] = []
    if (filters.format) chips.push({ key: 'format', label: nameOf(formatOptions, filters.format) })
    if (filters.status) chips.push({ key: 'status', label: nameOf(statusOptions, filters.status) })
    if (filters.season) chips.push({ key: 'season', label: nameOf(seasonOptions, filters.season) })
    if (filters.season_year) chips.push({ key: 'season_year', label: String(filters.season_year) })
    if (filters.genre) chips.push({ key: 'genre', label: filters.genre })
    if (filters.studio) chips.push({ key: 'studio', label: studio?.id === filters.studio ? studio.name : 'Studio' })
    return chips
}
