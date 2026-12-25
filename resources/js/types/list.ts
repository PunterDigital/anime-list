import type { AnimeCard } from './anime'

export type ListStatus = 'watching' | 'ready_to_watch' | 'completed' | 'on_hold' | 'dropped' | 'plan_to_watch'

export type ListViewMode = 'table' | 'card' | 'compact'

export interface ListEntryResource {
    id: number
    anime_id: number
    status: ListStatus
    score: number | null
    /** 1 to 10; 0 and null both mean "no score", so test for truth, not for null (card 6671). */
    display_score: number | null
    progress: number
    rewatch_count: number
    is_rewatching: boolean
    started_at: string | null
    completed_at: string | null
    notes: string | null
    tags: string[]
    is_private: boolean
    updated_at: string
    anime?: AnimeCard
}

export interface UserAnimeListEntry {
    id: number
    user_id: number
    anime_id: number
    status: ListStatus
    score: number
    progress: number
    rewatch_count: number
    started_at: string | null
    completed_at: string | null
    notes: string | null
    tags: string[] | null
    is_private: boolean
    is_rewatching: boolean
    anime?: AnimeCard
}

export interface ListEntryPayload {
    anime_id: number
    status: ListStatus
    score?: number | null
    progress?: number
    started_at?: string | null
    completed_at?: string | null
    notes?: string | null
    is_private?: boolean
}

/** What importing would do with a title (card 6678), as MalImportService names it. */
export type MalPreviewState = 'new' | 'on_list' | 'look_up' | 'not_found'

export interface MalPreviewEntry {
    title: string
    status: ListStatus
    score: number
    progress: number
    state: MalPreviewState
}

export interface ImportNotFoundEntry {
    mal_id: number | null
    title: string
}

export interface ImportResult {
    /** Everything written; `updated` is the part that was on the list before. */
    imported: number
    updated: number
    skipped: number
    errors: number
    total: number
    skipped_titles: string[]
    not_found: ImportNotFoundEntry[]
    failed: string[]
}

export interface ImportStatus {
    status: 'pending' | 'fetching' | 'processing' | 'done' | 'failed'
    processed: number
    total: number
    result?: ImportResult
}

export const LIST_STATUS_LABELS: Record<ListStatus, string> = {
    plan_to_watch: 'Plan to Watch',
    ready_to_watch: 'Ready to Watch',
    watching: 'Watching',
    completed: 'Completed',
    on_hold: 'On Hold',
    dropped: 'Dropped',
}

/** Every status in the order Shay chose (card 6640). Each tab row and menu reads this. */
export const LIST_STATUSES = Object.keys(LIST_STATUS_LABELS) as ListStatus[]

/** Beside the labels, not in a file of its own: every page that shows one shows the other (JS file limit, card 6408). */
export const LIST_STATUS_DOTS: Record<ListStatus, string> = {
    watching: 'bg-blue-400',
    ready_to_watch: 'bg-cyan-400',
    completed: 'bg-green-400',
    plan_to_watch: 'bg-gray-500',
    on_hold: 'bg-yellow-400',
    dropped: 'bg-red-400',
}
