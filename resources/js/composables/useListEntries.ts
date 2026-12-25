import { nextTick, onBeforeUnmount } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useToast } from '@/composables/useToast'
import { http } from '@/lib/http'
import { changeEntry, claimListEntries, currentEntry, rememberEntry } from '@/lib/listEntries'
import type { ListEntryResource, ListStatus, User } from '@/types'

function titleOf(anime: ListEntryResource['anime']): string {
    return anime?.title_english || anime?.title_romaji || 'this anime'
}

/**
 * +1, status changes and undo for every page that shows list entries (cards 6666, 6667, 6668,
 * 6673). `openEdit` opens the page's edit dialog, for "Add a score" after the last episode.
 */
export function useListEntries(openEdit: (entry: ListEntryResource) => void) {
    const page = usePage<{ auth: { user: User | null } }>()
    const toast = useToast()
    claimListEntries(page.props.auth.user?.id ?? null)

    let onPage = true
    onBeforeUnmount(() => { onPage = false })

    const failed = () => toast.add({
        key: 'list-save',
        severity: 'error',
        summary: "Couldn't save. Try again.",
        life: 6000,
    })

    /** The toast can outlive the page it came from. */
    function score(entry: ListEntryResource) {
        if (onPage) openEdit(entry)
        else if (entry.anime?.slug) router.visit(route('anime.show', { anime: entry.anime.slug }))
    }

    /** One episode more. Every press counts, also while an earlier one is being saved. */
    function addEpisode(entry: ListEntryResource, total: number | null | undefined) {
        const now = currentEntry(entry)
        if (!now || (total && now.progress >= total)) return
        const progress = now.progress + 1
        // The server does the same (UserListService).
        const status: ListStatus = total === progress
            ? 'completed'
            : now.status === 'plan_to_watch' || now.status === 'ready_to_watch' ? 'watching' : now.status

        changeEntry(entry.id, { progress }, status === now.status ? {} : { status }, failed, (saved, picked) => {
            if (picked || saved.status === now.status) return
            if (saved.status === 'completed') {
                toast.add({
                    key: 'list-moved',
                    severity: 'success',
                    summary: 'Completed',
                    detail: titleOf(saved.anime),
                    life: 8000,
                    action: saved.display_score ? undefined : { label: 'Add a score', run: () => score(saved) },
                })
            } else if (saved.status === 'watching') {
                toast.add({
                    key: 'list-moved',
                    severity: 'info',
                    summary: 'Moved to Watching',
                    detail: titleOf(saved.anime),
                    life: 4000,
                })
            }
        })
    }

    function setStatus(entry: ListEntryResource, status: ListStatus, total: number | null | undefined) {
        const now = currentEntry(entry)
        if (!now || now.status === status) return
        changeEntry(entry.id, { status }, status === 'completed' && total ? { progress: total } : {}, failed)
    }

    /** After a removal: ten seconds and more to change your mind (card 6673). */
    async function offerUndo(entry: ListEntryResource, title: string) {
        toast.add({
            severity: 'info',
            summary: `Removed ${title}`,
            life: 12_000,
            action: {
                label: 'Undo',
                run: async () => {
                    try {
                        rememberEntry((await http.post<ListEntryResource>(`/api/list/${entry.id}/restore`)).data)
                        toast.add({ severity: 'success', summary: `${title} is back on your list`, life: 3000 })
                    } catch {
                        failed()
                    }
                },
            },
        })
        // The button that opened the dialog went away with the entry: the keyboard goes on here.
        await nextTick()
        await nextTick()
        if (document.activeElement === document.body) {
            [...document.querySelectorAll<HTMLElement>('[data-ui="toast-action"]')].pop()?.focus()
        }
    }

    return { addEpisode, setStatus, offerUndo }
}
