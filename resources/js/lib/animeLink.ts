import type { RowCard } from '@/types/anime'

export function displayTitle(anime: Pick<RowCard, 'title_english' | 'title_romaji'>): string {
    return anime.title_english || anime.title_romaji
}

export function animeUrl(anime: Pick<RowCard, 'slug' | 'anilist_id'>): string {
    if (anime.slug) {
        return route('anime.show', { anime: anime.slug })
    }
    if (anime.anilist_id) {
        return route('anime.show.anilist', { anilistId: anime.anilist_id })
    }
    return '#'
}
