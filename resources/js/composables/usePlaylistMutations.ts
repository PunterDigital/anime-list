import { http } from '@/lib/http'
import { useMutation } from '@/lib/mutation'
import type { PlaylistResource, PlaylistPayload, PlaylistItemPayload, PlaylistItem } from '@/types'

type ItemPatch = { playlistId: number; itemId: number; note?: string | null; is_optional?: boolean }

export function usePlaylistMutations() {
    return {
        storeMutation: useMutation(async (payload: PlaylistPayload) =>
            (await http.post<{ playlist: PlaylistResource }>('/api/playlists', payload)).data.playlist),
        updateMutation: useMutation(async ({ id, ...patch }: { id: number } & Partial<PlaylistPayload>) =>
            (await http.patch<{ playlist: PlaylistResource }>(`/api/playlists/${id}`, patch)).data.playlist),
        destroyMutation: useMutation(async (id: number) => {
            await http.delete(`/api/playlists/${id}`)
        }),
        addItemMutation: useMutation(async ({ playlistId, ...payload }: { playlistId: number } & PlaylistItemPayload) =>
            (await http.post<PlaylistItem>(`/api/playlists/${playlistId}/items`, payload)).data),
        updateItemMutation: useMutation(async ({ playlistId, itemId, ...patch }: ItemPatch) =>
            (await http.patch<PlaylistItem>(`/api/playlists/${playlistId}/items/${itemId}`, patch)).data),
        removeItemMutation: useMutation(async ({ playlistId, itemId }: { playlistId: number; itemId: number }) => {
            await http.delete(`/api/playlists/${playlistId}/items/${itemId}`)
        }),
        reorderMutation: useMutation(async ({ playlistId, itemIds }: { playlistId: number; itemIds: number[] }) => {
            await http.patch(`/api/playlists/${playlistId}/reorder`, { item_ids: itemIds })
        }),
    }
}
