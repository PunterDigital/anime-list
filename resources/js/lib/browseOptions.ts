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

/**
 * The filters that are on (the search and the sort aren't filters), in the sidebar's order.
 * `without` is what the filters become when the chip is taken off.
 */
export function filterChips(filters: BrowseFilters, studio: FilterOption | null) {
    const chips: { label: string, without: Partial<BrowseFilters> }[] = []
    const { format, status, genre, season, season_year, year_from, year_to } = filters
    for (const value of format) chips.push({ label: nameOf(formatOptions, value), without: { format: format.filter((other) => other !== value) } })
    for (const value of status) chips.push({ label: nameOf(statusOptions, value), without: { status: status.filter((other) => other !== value) } })
    if (season) chips.push({ label: nameOf(seasonOptions, season), without: { season: undefined } })
    if (season_year) chips.push({ label: String(season_year), without: { season_year: undefined } })
    if (year_from || year_to) {
        const label = year_from === year_to ? String(year_from)
            : year_from && year_to ? `${year_from} to ${year_to}`
                : year_from ? `From ${year_from}` : `Until ${year_to}`
        chips.push({ label, without: { year_from: undefined, year_to: undefined } })
    }
    for (const value of genre) chips.push({ label: value, without: { genre: genre.filter((other) => other !== value) } })
    if (filters.studio) chips.push({ label: studio?.id === filters.studio ? studio.name : 'Studio', without: { studio: undefined } })
    return chips
}
