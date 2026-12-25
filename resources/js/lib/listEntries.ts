import { shallowReactive } from 'vue'
import { http } from '@/lib/http'
import type { ListEntryResource, ListStatus } from '@/types'

/**
 * What this tab knows about the viewer's list entries (card 6666).
 *
 * A page gets its entries once, as props. Everything changed since then is kept here, so +1
 * and a new status show at once, nothing has to be loaded again (which moved the cards under
 * people's fingers), and a page that comes back with the Back button isn't behind.
 *
 * Changes to one entry are sent one after the other. Presses that come in while a request is
 * on its way are sent together in the next one, so five quick presses are five episodes.
 *
 * Leaving the page sends what is still waiting (card 7024). A change holds the number or status to
 * end up with, never "one more", so nothing counts twice.
 *
 * Only the browser writes here: the server renders many people's pages in one process.
 */
type Change = { progress?: number, status?: ListStatus }

interface Queue {
    waiting: Change | null
    /** Sent when the page was left; matters only if the browser brings the page back. */
    leaving?: Promise<ListEntryResource>
    /** Someone chose a status, so the result needs no explaining. */
    picked: boolean
    done: Promise<void>
}

/** The server's last answer for each entry changed in this tab. */
const saved = shallowReactive(new Map<number, ListEntryResource>())
/** Removed entries, with the `updated_at` they had: older props may still list them. */
const removed = shallowReactive(new Map<number, string>())
/** What a press asked for and the server hasn't confirmed yet. */
const shown = shallowReactive(new Map<number, Change>())
const queues = new Map<number, Queue>()
let owner: number | null = null

/** Another account in the same tab starts with nothing. */
export function claimListEntries(userId: number | null) {
    if (typeof window === 'undefined' || owner === userId) return
    owner = userId
    saved.clear()
    removed.clear()
    shown.clear()
    queues.clear()
}

export function rememberEntry(entry: ListEntryResource) {
    removed.delete(entry.id)
    saved.set(entry.id, entry)
}

export function forgetEntry(entry: ListEntryResource) {
    const last = saved.get(entry.id)?.updated_at ?? entry.updated_at
    removed.set(entry.id, last > entry.updated_at ? last : entry.updated_at)
    saved.delete(entry.id)
    shown.delete(entry.id)
}

/** The entry as it is now, or null when it was removed. */
export function currentEntry(entry: ListEntryResource): ListEntryResource | null {
    const gone = removed.get(entry.id)
    if (gone !== undefined && entry.updated_at <= gone) return null

    const newer = saved.get(entry.id)
    const base = newer && newer.updated_at >= entry.updated_at
        ? { ...newer, anime: entry.anime ?? newer.anime }
        : entry
    const change = shown.get(entry.id)
    return change ? { ...base, ...change } : base
}

/** A page's entries as they are now, with the ones added since it was loaded. */
export function currentEntries(entries: ListEntryResource[]): ListEntryResource[] {
    const known = new Set(entries.map(entry => entry.id))
    const added = [...saved.values()].filter(entry => entry.anime && !known.has(entry.id))
    return [...entries, ...added].map(currentEntry).filter(entry => entry !== null)
}

export function currentEntryFor(animeId: number, entry: ListEntryResource | null): ListEntryResource | null {
    const found = entry ?? [...saved.values()].find(e => e.anime_id === animeId)
    return found ? currentEntry(found) : null
}

/** Resolves when nothing about this entry is on its way to the server. */
export async function entrySettled(id: number): Promise<void> {
    await queues.get(id)?.done
}

async function save(id: number, change: Change): Promise<ListEntryResource> {
    return (await http.patch<ListEntryResource>(`/api/list/${id}`, change, { keepalive: true })).data
}

function sendWaiting() {
    for (const [id, queue] of queues) {
        if (!queue.waiting) continue
        queue.leaving = save(id, queue.waiting)
        // changeEntry() below handles a failure, if the page is still there to do it.
        queue.leaving.catch(() => {})
        queue.waiting = null
    }
}
if (typeof window !== 'undefined') window.addEventListener('pagehide', sendWaiting)

/**
 * Shows the change at once and saves it. A failure puts the entry back to what the server
 * last said and calls `onError`. `onSaved` gets the result once every waiting change is in.
 */
export function changeEntry(
    id: number,
    change: Change,
    alsoShow: Change,
    onError: () => void,
    onSaved?: (entry: ListEntryResource, picked: boolean) => void,
) {
    shown.set(id, { ...shown.get(id), ...change, ...alsoShow })

    const running = queues.get(id)
    if (running) {
        // A status that hasn't been sent yet is moved on by the +1 after it.
        const moved = running.waiting?.status && alsoShow.status ? { status: alsoShow.status } : {}
        running.waiting = { ...running.waiting, ...change, ...moved }
        running.picked ||= change.status !== undefined
        return
    }

    const queue: Queue = { waiting: change, picked: change.status !== undefined, done: Promise.resolve() }
    queues.set(id, queue)
    queue.done = (async () => {
        let result: ListEntryResource | null = null
        try {
            while (queue.leaving || queue.waiting) {
                const next = queue.leaving ?? save(id, queue.waiting!)
                if (queue.leaving) queue.leaving = undefined
                else queue.waiting = null
                const data = await next
                if (queues.get(id) !== queue) return
                rememberEntry(data)
                result = data
            }
        } catch {
            result = null
            if (queues.get(id) === queue) onError()
        } finally {
            if (queues.get(id) === queue) {
                queues.delete(id)
                shown.delete(id)
                if (result) onSaved?.(result, queue.picked)
            }
        }
    })()
}
