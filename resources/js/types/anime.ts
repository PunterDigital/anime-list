export interface AnimeCard {
    id: number | null
    slug: string | null
    anilist_id: number
    title_romaji: string
    title_english: string | null
    format: AnimeFormat | null
    status: AnimeStatus | null
    season: AnimeSeason | null
    season_year: number | null
    episodes: number | null
    cover_image_large: string | null
    cover_image_medium: string | null
    cover_image_color: string | null
    average_score: number | null
    bayesian_score: number | null
    popularity: number | null
    genres: Genre[]
    next_airing_episode: AiringScheduleEntry | null
}

type Shown<Field extends keyof AnimeCard> = Pick<AnimeCard, 'id' | 'slug' | 'title_romaji' | 'title_english' | 'format' | Field>
    // Only sent when the page needs them: the AniList link without a slug, the other cover size.
    & Partial<Pick<AnimeCard, 'anilist_id' | 'cover_image_large' | 'cover_image_medium'>>

// The parts of a card each page gets (card 6406), so that reading a field the server leaves
// out doesn't compile. Same lists as App\Support\CardFields.
export type RowCard = Shown<'cover_image_color' | 'average_score'>
export type GridCard = Shown<'cover_image_color' | 'average_score' | 'episodes'>
    & Partial<Pick<AnimeCard, 'genres'>>
    & { next_airing_episode: Pick<AiringScheduleEntry, 'episode'> | null }
export type BrowseCard = GridCard & Pick<AnimeCard, 'genres'>
export type RankedCard = Shown<'cover_image_color' | 'episodes' | 'status' | 'bayesian_score' | 'popularity'>
    & Partial<Pick<AnimeCard, 'average_score'>>

// Same fields as App\Support\AnimePageFields.
export interface AnimeDetail extends Omit<AnimeCard, 'anilist_id' | 'bayesian_score' | 'next_airing_episode'> {
    title_native: string | null
    source: string | null
    duration: number | null
    /** "Airs" or "Aired", and the date or dates as far as they are known. */
    aired: { label: string, text: string } | null
    /** How many episodes there are, or have aired so far; null when nobody knows. */
    episodes_total: number | null
    synopsis: string | null
    cover_image_large: string | null
    banner_image: string | null
    trailer_url: string | null
    studios: StudioEntry[]
    characters?: AnimeCharacterEntry[]
    external_ids: ExternalId[]
    airing_schedules: AiringScheduleEntry[]
    episodes_list?: EpisodeEntry[]
    relations: AnimeRelationEntry[]
}

export interface EpisodeEntry {
    number: number
    title: string | null
    air_date: string | null
    runtime_minutes: number | null
    status: 'aired' | 'upcoming' | 'unknown'
}

export interface AnimeCharacterEntry {
    id: number
    name_full: string
    image_medium: string | null
    role: 'MAIN' | 'SUPPORTING' | 'BACKGROUND' | null
    voice_actors: VoiceActorEntry[]
}

export interface VoiceActorEntry {
    id: number
    slug: string | null
    name_full: string
    image_medium: string | null
    language: string
}

export interface PersonCard {
    id: number
    slug: string | null
    name_full: string
    name_native: string | null
    image_medium: string | null
    role_count: number
}

export interface PersonDetail {
    id: number
    slug: string | null
    name_full: string
    name_native: string | null
    image_large: string | null
    image_medium: string | null
    gender: string | null
    birthdate: string | null
    site_url: string | null
    role_count: number
}

export interface VoiceActorRole {
    anime: {
        id: number
        slug: string | null
        title_romaji: string
        title_english: string | null
        cover_image_large: string | null
        cover_image_medium: string | null
        format: AnimeFormat | null
        season_year: number | null
        average_score: number | null
    } | null
    character: {
        id: number
        name_full: string
        name_native: string | null
        image_medium: string | null
    } | null
    language: string
}

// Keep legacy Anime type as alias for backward compatibility
export type Anime = AnimeDetail

export interface Genre {
    id: number
    name: string
}

export interface StudioEntry {
    id: number
    name: string
    slug: string | null
    is_animation_studio: boolean
    is_main: boolean
}

export interface Studio {
    id: number
    anilist_id: number
    name: string
    slug: string | null
    is_animation_studio: boolean
    pivot?: { is_main: boolean }
}

export interface StudioCard {
    id: number
    slug: string | null
    name: string
    anime_count: number
}

export interface StudioDetail {
    id: number
    slug: string | null
    name: string
    is_animation_studio: boolean
    website_url: string | null
    anime_count: number
}

export interface AiringScheduleEntry {
    id: number
    episode: number
    airs_at: string
}

export interface AiringSchedule {
    id: number
    anime_id: number
    episode: number
    airs_at: string
    time_until_airing: number | null
}

export interface AnimeRelationEntry {
    id: number
    relation_type: string
    related_anime: RelatedAnimeCard | null
}

export interface RelatedAnimeCard {
    slug: string | null
    title_romaji: string
    title_english: string | null
    cover_image_medium: string | null
}

export interface SeasonEntry {
    id: number
    slug: string | null
    title_romaji: string
    title_english: string | null
    cover_image_medium: string | null
    episodes: number | null
    format: AnimeFormat | null
    average_score: number | null
    /** When it came out, if known. */
    year: number | null
    is_current: boolean
}

export interface AnimeRelation {
    id: number
    anime_id: number
    related_anime_id: number
    relation_type: string
    related_anime?: Anime
}

export interface ExternalId {
    id: number
    platform: string
    url: string | null
}

export interface SeasonalGroup {
    format: string
    anime: GridCard[]
}

export interface AdjacentSeasons {
    previous: { year: number; season: AnimeSeason }
    next: { year: number; season: AnimeSeason }
}

export interface BrowseFilters {
    search?: string
    format: AnimeFormat[]
    status: AnimeStatus[]
    season?: AnimeSeason
    season_year?: number
    year_from?: number
    year_to?: number
    genre: string[]
    studio?: number
    sort?: string
}

export interface FilterOption {
    id: number | string
    name: string
}

export type AnimeFormat = 'TV' | 'TV_SHORT' | 'MOVIE' | 'SPECIAL' | 'OVA' | 'ONA' | 'MUSIC'
export type AnimeStatus = 'FINISHED' | 'RELEASING' | 'NOT_YET_RELEASED' | 'CANCELLED' | 'HIATUS'
export type AnimeSeason = 'WINTER' | 'SPRING' | 'SUMMER' | 'FALL'
