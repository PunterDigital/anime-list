import type { ListEntryResource } from '@/types'

/** What the list views say about an entry. */
export function entryTitle(entry: ListEntryResource): string {
    return entry.anime?.title_english || entry.anime?.title_romaji || 'Unknown'
}

export function entryHref(entry: ListEntryResource): string {
    return entry.anime?.slug ? route('anime.show', { anime: entry.anime.slug }) : '#'
}

export function canAddEpisode(entry: ListEntryResource): boolean {
    const total = entry.anime?.episodes
    return total == null || entry.progress < total
}

export function progressPercent(entry: ListEntryResource): number {
    const total = entry.anime?.episodes
    if (!total) return 0
    return Math.min(100, Math.max(0, (entry.progress / total) * 100))
}
