import { http } from '@/lib/http'
import { entrySettled, forgetEntry, rememberEntry } from '@/lib/listEntries'
import { useMutation } from '@/lib/mutation'
import type { ListEntryResource, ListEntryPayload } from '@/types'

/** The list dialog's saves. What the server answers goes to lib/listEntries, so every page shows it. */
export function useListMutations() {
    return {
        storeMutation: useMutation(async (payload: ListEntryPayload) => {
            const { data } = await http.post<ListEntryResource>('/api/list', payload)
            rememberEntry(data)
            return data
        }),
        updateMutation: useMutation(async ({ id, ...patch }: { id: number } & Partial<ListEntryPayload>) => {
            await entrySettled(id)
            const { data } = await http.patch<ListEntryResource>(`/api/list/${id}`, patch)
            rememberEntry(data)
            return data
        }),
        destroyMutation: useMutation(async (entry: ListEntryResource) => {
            await entrySettled(entry.id)
            await http.delete(`/api/list/${entry.id}`)
            forgetEntry(entry)
        }),
    }
}
