import { http } from '@/lib/http'
import { useMutation } from '@/lib/mutation'
import type { ListEntryResource, ListEntryPayload } from '@/types'

export function useListMutations() {
    return {
        storeMutation: useMutation(async (payload: ListEntryPayload) =>
            (await http.post<ListEntryResource>('/api/list', payload)).data),
        updateMutation: useMutation(async ({ id, ...patch }: { id: number } & Partial<ListEntryPayload>) =>
            (await http.patch<ListEntryResource>(`/api/list/${id}`, patch)).data),
        destroyMutation: useMutation(async (id: number) => {
            await http.delete(`/api/list/${id}`)
        }),
    }
}
