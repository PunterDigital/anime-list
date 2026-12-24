import { usePage } from '@inertiajs/vue3'
import { useToast } from '@/composables/useToast'
import { changeEntry, claimListEntries, currentEntry } from '@/lib/listEntries'
import type { ListEntryResource, ListStatus, User } from '@/types'

/** +1 and status changes for every page that shows list entries (cards 6666, 6667, 6714). */
export function useListEntries() {
    const page = usePage<{ auth: { user: User | null } }>()
    const toast = useToast()
    claimListEntries(page.props.auth.user?.id ?? null)

    const failed = () => toast.add({
        key: 'list-save',
        severity: 'error',
        summary: "Couldn't save. Try again.",
        life: 6000,
    })

    /** One episode more. Every press counts, also while an earlier one is being saved. */
    function addEpisode(entry: ListEntryResource, total: number | null | undefined) {
        const now = currentEntry(entry)
        if (!now || (total != null && now.progress >= total)) return
        changeEntry(entry.id, { progress: now.progress + 1 }, total === now.progress + 1 ? { status: 'completed' } : {}, failed)
    }

    function setStatus(entry: ListEntryResource, status: ListStatus, total: number | null | undefined) {
        const now = currentEntry(entry)
        if (!now || now.status === status) return
        changeEntry(entry.id, { status }, status === 'completed' && total ? { progress: total } : {}, failed)
    }

    return { addEpisode, setStatus }
}
