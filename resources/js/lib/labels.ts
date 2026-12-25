import type { AnimeStatus } from '@/types'

// Card 6717: one wording for AniList's statuses, also in the /anime filter (FilterSidebar.vue).
const ANIME_STATUS_LABELS: Record<AnimeStatus, string> = {
    FINISHED: 'Finished',
    RELEASING: 'Airing',
    NOT_YET_RELEASED: 'Not Yet Aired',
    CANCELLED: 'Cancelled',
    HIATUS: 'Hiatus',
}

export function statusLabel(status: AnimeStatus): string {
    return ANIME_STATUS_LABELS[status] ?? status
}

export function episodesLabel(episodes: number): string {
    return `${episodes.toLocaleString('en-US')} episode${episodes === 1 ? '' : 's'}`
}
