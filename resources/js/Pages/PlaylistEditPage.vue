<script setup lang="ts">
import { ref, computed, nextTick } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/PageHeader.vue'
import type { PlaylistResource, PlaylistItem, AnimeCard } from '@/types'
import { usePlaylistMutations } from '@/composables/usePlaylistMutations'
import AppButton from '@/Components/ui/AppButton.vue'
import AppInputText from '@/Components/ui/AppInputText.vue'
import AppTextarea from '@/Components/ui/AppTextarea.vue'
import AppToggleSwitch from '@/Components/ui/AppToggleSwitch.vue'
import EmptyState from '@/Components/EmptyState.vue'
import { useAnimeSearch } from '@/composables/useAnimeSearch'
import { useToast } from '@/composables/useToast'
import { isHttpError } from '@/lib/http'

defineOptions({ layout: AppLayout })

const props = defineProps<{
    playlist: PlaylistResource | null
}>()

const isNew = computed(() => !props.playlist)

const title = ref(props.playlist?.title ?? '')
const description = ref(props.playlist?.description ?? '')
const isPublic = ref(props.playlist?.is_public ?? true)
const items = ref<PlaylistItem[]>(props.playlist?.items ?? [])

const saving = ref(false)
const { storeMutation, updateMutation, destroyMutation, addItemMutation, updateItemMutation, removeItemMutation, reorderMutation } = usePlaylistMutations()

// Search
const { query: searchQuery, results, isLoading: searching, isError: searchFailed, retry: retrySearch, suggestion } = useAnimeSearch()
const showSearch = computed(() => searchQuery.value.trim().length >= 2)
const searchResults = computed(() => results.value.filter((anime) => !items.value.some((i) => i.anime.id === anime.id)))

function displayTitle(anime: { title_english: string | null; title_romaji: string }): string {
    return anime.title_english || anime.title_romaji
}

const toast = useToast()

/** `detail`, or what the server says is wrong with it, such as a full playlist (card 7112). */
function failed(detail: string, error?: unknown) {
    const refused = isHttpError(error) && error.response.status === 422 ? error.response.data?.message : null
    toast.add({ severity: 'error', summary: "Couldn't save", detail: refused || detail, life: 6000, key: 'playlist-error' })
}

// Title, description and Public need the Save button; everything below it saves by itself
// (card 6675). `savedDetails` is what the server has.
const savedDetails = ref({ title: title.value, description: description.value, isPublic: isPublic.value })
const detailsSaved = ref(false)
const detailsChanged = computed(() =>
    title.value !== savedDetails.value.title
    || description.value !== savedDetails.value.description
    || isPublic.value !== savedDetails.value.isPublic)

// Save playlist metadata
async function savePlaylist() {
    if (saving.value) return
    saving.value = true
    detailsSaved.value = false
    try {
        if (isNew.value) {
            const playlist = await storeMutation.mutateAsync({
                title: title.value,
                description: description.value || null,
                is_public: isPublic.value,
            })
            router.visit(route('playlists.edit', { playlist: playlist.slug }))
        } else {
            const sent = { title: title.value, description: description.value, isPublic: isPublic.value }
            await updateMutation.mutateAsync({
                id: props.playlist!.id,
                title: sent.title,
                description: sent.description || null,
                is_public: sent.isPublic,
            })
            savedDetails.value = sent
            detailsSaved.value = true
        }
    } catch (error) {
        failed(isNew.value ? "The playlist wasn't created. Try again." : 'Your changes are still here. Try again.', error)
    } finally {
        saving.value = false
    }
}

// The anime being added and the items being removed: a second press does nothing (card 6714).
const adding = ref<number | null>(null)
const removing = ref<number[]>([])

// Changes to the items go out one after the other: the server refuses an order that doesn't
// match its items, so a new order can't overtake an add or a remove. Each change updates
// `items` before it's done, so the next one sees it.
const itemsStatus = ref<'' | 'Saving…' | 'Saved'>('')
let turn: Promise<unknown> = Promise.resolve()
let waiting = 0

async function saveItems<T>(change: () => Promise<T>): Promise<T> {
    waiting++
    itemsStatus.value = 'Saving…'
    const run = turn.then(change)
    turn = run.catch(() => {})
    try {
        const result = await run
        if (--waiting === 0) itemsStatus.value = 'Saved'
        return result
    } catch (error) {
        waiting--
        itemsStatus.value = ''
        throw error
    }
}

/** The order the server has. */
let savedOrder = items.value.map(item => item.id)
/** The item removed last, still in its place on the page as a line with Undo. */
const undo = ref<{ item: PlaylistItem; index: number } | null>(null)
const undoing = ref(false)

const rows = computed(() => {
    const list: { item: PlaylistItem; index: number; removed: boolean }[] =
        items.value.map((item, index) => ({ item, index, removed: false }))
    if (undo.value) list.splice(undo.value.index, 0, { ...undo.value, removed: true })
    return list
})

function focusOn(selector: string) {
    nextTick(() => document.querySelector<HTMLElement>(selector)?.focus())
}

// Add anime
async function addAnime(anime: AnimeCard) {
    if (!props.playlist || adding.value !== null) return
    adding.value = anime.id
    try {
        await saveItems(async () => {
            const item = await addItemMutation.mutateAsync({ playlistId: props.playlist!.id, anime_id: anime.id! })
            items.value.push(item)
            savedOrder.push(item.id)
        })
        // Added again by hand: Undo would be refused as a double.
        if (undo.value?.item.anime.id === anime.id) undo.value = null
        searchQuery.value = ''
    } catch (error) {
        failed(`${displayTitle(anime)} wasn't added. Try again.`, error)
    } finally {
        adding.value = null
    }
}

// Remove item
async function removeItem(item: PlaylistItem) {
    if (!props.playlist || removing.value.includes(item.id)) return
    removing.value.push(item.id)
    try {
        await saveItems(async () => {
            await removeItemMutation.mutateAsync({ playlistId: props.playlist!.id, itemId: item.id })
            const index = items.value.findIndex(i => i.id === item.id)
            undo.value = { item: { ...items.value[index]! }, index }
            items.value.splice(index, 1)
            savedOrder = savedOrder.filter(id => id !== item.id)
        })
        focusOn('[data-test="undo-remove"]')
    } catch {
        failed(`${displayTitle(item.anime)} wasn't removed. Try again.`)
    } finally {
        removing.value = removing.value.filter(id => id !== item.id)
    }
}

async function undoRemove() {
    if (!props.playlist || !undo.value || undoing.value) return
    undoing.value = true
    const { item, index } = undo.value
    try {
        await saveItems(async () => {
            const restored = await addItemMutation.mutateAsync({
                playlistId: props.playlist!.id,
                anime_id: item.anime.id!,
                note: item.note,
                is_optional: item.is_optional,
                position: index + 1,
            })
            items.value.splice(index, 0, restored)
            savedOrder.splice(index, 0, restored.id)
            undo.value = null
            focusOn(`[data-remove="${restored.id}"]`)
        })
    } catch {
        failed(`${displayTitle(item.anime)} wasn't put back. Try again.`)
    } finally {
        undoing.value = false
    }
}

// Update item note/optional
async function updateItem(item: PlaylistItem, patch: { note?: string | null; is_optional?: boolean }): Promise<boolean> {
    if (!props.playlist) return false
    try {
        await saveItems(() => updateItemMutation.mutateAsync({
            playlistId: props.playlist!.id,
            itemId: item.id,
            ...patch,
        }))
        const idx = items.value.findIndex(i => i.id === item.id)
        if (idx !== -1) Object.assign(items.value[idx], patch)
        return true
    } catch {
        failed(`The change to ${displayTitle(item.anime)} wasn't saved. Try again.`)
        return false
    }
}

async function changeOptional(item: PlaylistItem, box: HTMLInputElement) {
    if (!await updateItem(item, { is_optional: box.checked })) box.checked = item.is_optional
}

const iconButton = 'flex size-10 shrink-0 items-center justify-center rounded-lg text-gray-400 transition hover:bg-gray-800 hover:text-gray-100 disabled:pointer-events-none disabled:opacity-30'

// Move item up/down
async function moveItem(index: number, direction: 'up' | 'down') {
    if (!props.playlist) return
    const newIndex = direction === 'up' ? index - 1 : index + 1
    if (newIndex < 0 || newIndex >= items.value.length) return

    const temp = items.value[index]
    items.value[index] = items.value[newIndex]
    items.value[newIndex] = temp

    // The focus stays on the item that moved; at the end of the list its button is off.
    const atEnd = direction === 'up' ? newIndex === 0 : newIndex === items.value.length - 1
    focusOn(`[data-${atEnd === (direction === 'up') ? 'down' : 'up'}="${temp!.id}"]`)

    try {
        await saveItems(async () => {
            const order = items.value.map(i => i.id)
            await reorderMutation.mutateAsync({ playlistId: props.playlist!.id, itemIds: order })
            savedOrder = order
        })
    } catch {
        items.value.sort((a, b) => savedOrder.indexOf(a.id) - savedOrder.indexOf(b.id))
        failed('The order is back to how it was. Try again.')
    }
}

// Delete playlist
async function deletePlaylist() {
    if (!props.playlist) return
    const count = items.value.length
    const lost = count === 0 ? '' : ` Its list of ${count} anime and your notes are deleted too.`
    if (!window.confirm(`Delete "${savedDetails.value.title}"?${lost} Links you shared stop working. This can't be undone.`)) return
    try {
        await destroyMutation.mutateAsync(props.playlist.id)
        router.visit(route('playlists.index'))
    } catch {
        toast.add({ severity: 'error', summary: "Couldn't delete", detail: 'The playlist is still here. Try again.', life: 6000, key: 'playlist-error' })
    }
}
</script>

<template>
    <Head :title="isNew ? 'Create Playlist' : `Edit: ${savedDetails.title}`" />
    <div class="max-w-3xl mx-auto">
        <PageHeader :title="isNew ? 'Create Playlist' : 'Edit Playlist'" class="mb-6">
            <template v-if="!isNew" #actions>
                <div class="flex gap-2">
                    <AppButton :href="route('playlist.show', { playlist: playlist!.slug })" label="View" size="small" severity="secondary" text />
                    <AppButton label="Delete" size="small" severity="danger" text :loading="destroyMutation.isPending.value" @click="deletePlaylist" />
                </div>
            </template>
        </PageHeader>

        <!-- Metadata form -->
        <div class="bg-gray-900 border border-gray-800 rounded-xl p-6 space-y-4 mb-6">
            <div>
                <label for="playlist-title" class="block text-sm text-gray-400 mb-1">Title</label>
                <AppInputText id="playlist-title" v-model="title" maxlength="255" class="w-full" placeholder="e.g. Gundam Watch Order" />
            </div>
            <div>
                <label for="playlist-description" class="block text-sm text-gray-400 mb-1">Description</label>
                <AppTextarea id="playlist-description" v-model="description" maxlength="2000" class="w-full" rows="3" placeholder="Describe this watch order..." />
            </div>
            <div class="flex items-center gap-3">
                <AppToggleSwitch id="playlist-public" v-model="isPublic" aria-describedby="playlist-public-help" />
                <div>
                    <label for="playlist-public" class="text-sm text-gray-300 cursor-pointer">Public</label>
                    <p id="playlist-public-help" class="text-xs text-gray-400">
                        {{ isPublic ? 'Anyone with the link can see it.' : 'Only you can see it.' }}
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <AppButton
                    :label="isNew ? 'Create Playlist' : 'Save Changes'"
                    :loading="saving"
                    :disabled="!title.trim()"
                    @click="savePlaylist"
                />
                <span v-if="!isNew" role="status" class="text-sm" :class="detailsChanged ? 'text-amber-400' : 'text-green-400'">
                    {{ detailsChanged ? 'Not saved yet' : detailsSaved ? 'Saved' : '' }}
                </span>
            </div>
        </div>

        <!-- Items section (only after playlist is created) -->
        <template v-if="!isNew">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-3">
                <h2 class="text-lg font-semibold">Anime in this playlist</h2>
                <span role="status" class="text-sm" :class="itemsStatus === 'Saved' ? 'text-green-400' : 'text-gray-400'">{{ itemsStatus }}</span>
                <p class="w-full text-sm text-gray-400">Changes here save by themselves.</p>
            </div>

            <!-- Add anime search -->
            <div class="mb-4">
                <label class="block text-sm text-gray-400 mb-1">Add anime</label>
                <AppInputText
                    v-model="searchQuery"
                    class="w-full"
                    aria-label="Search for anime to add"
                    placeholder="Search for anime to add..."
                />
                <div v-if="showSearch" class="mt-1 bg-gray-900 border border-gray-700 rounded-lg overflow-hidden max-h-60 overflow-y-auto">
                    <div v-if="searching" role="status" class="p-4 text-center text-sm text-gray-500">Searching...</div>
                    <EmptyState v-else-if="searchFailed" failed @action="retrySearch" />
                    <EmptyState
                        v-else-if="!searchResults.length"
                        title="No results found"
                        :text="results.length ? 'Every match is in this playlist already.' : `Nothing matches &quot;${searchQuery}&quot;.`"
                        :action="suggestion && `Did you mean &quot;${suggestion}&quot;?`"
                        @action="searchQuery = suggestion ?? ''"
                    />
                    <button
                        v-for="anime in searching ? [] : searchResults"
                        :key="anime.id!"
                        class="flex items-center gap-3 w-full px-3 py-2 hover:bg-gray-800 text-left transition"
                        :class="adding !== null && adding !== anime.id ? 'opacity-50' : ''"
                        :aria-busy="adding === anime.id || undefined"
                        @click="addAnime(anime)"
                    >
                        <img
                            v-if="anime.cover_image_medium"
                            :src="anime.cover_image_medium"
                            :alt="displayTitle(anime)"
                            class="w-8 h-11 object-cover rounded"
                        />
                        <div class="flex-1 min-w-0">
                            <div class="text-sm text-gray-100 truncate">{{ displayTitle(anime) }}</div>
                            <div class="text-xs text-gray-500">{{ anime.format }} &middot; {{ anime.episodes ? `${anime.episodes} eps` : 'Ongoing' }}</div>
                        </div>
                        <span v-if="adding === anime.id" class="text-xs text-gray-400" role="status">Adding…</span>
                    </button>
                </div>
            </div>

            <!-- Items list -->
            <ol class="space-y-2">
                <template v-for="{ item, index, removed } in rows" :key="removed ? 'removed' : item.id">
                    <li v-if="removed" class="flex items-center justify-between gap-3 rounded-lg border border-dashed border-gray-700 p-3 text-sm text-gray-400">
                        <span class="min-w-0">Removed {{ displayTitle(item.anime) }}</span>
                        <AppButton
                            label="Undo"
                            severity="secondary"
                            :loading="undoing"
                            :aria-label="`Undo: put ${displayTitle(item.anime)} back`"
                            data-test="undo-remove"
                            @click="undoRemove"
                        />
                    </li>
                    <li
                        v-else
                        class="bg-gray-900 border border-gray-800 rounded-lg p-3 transition-opacity"
                        :class="removing.includes(item.id) ? 'opacity-40' : ''"
                        :aria-busy="removing.includes(item.id) || undefined"
                    >
                        <!-- On phones the buttons get their own line, so the title keeps its room -->
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 sm:flex-nowrap">
                            <span class="text-sm text-gray-400 w-6 text-center">{{ index + 1 }}</span>

                            <img
                                v-if="item.anime.cover_image_medium"
                                :src="item.anime.cover_image_medium"
                                alt=""
                                class="w-10 h-14 object-cover rounded flex-shrink-0"
                            />

                            <div class="min-w-0 flex-1 basis-1/2 sm:basis-0">
                                <div class="text-sm font-medium text-gray-100 line-clamp-2" data-test="item-title">{{ displayTitle(item.anime) }}</div>
                                <div class="text-xs text-gray-400">{{ item.anime.format }} &middot; {{ item.anime.episodes ? `${item.anime.episodes} eps` : 'Ongoing' }}</div>
                            </div>

                            <div class="flex w-full items-center justify-end gap-1 sm:w-auto">
                                <label class="mr-auto flex min-h-10 items-center gap-1.5 text-xs text-gray-400 cursor-pointer sm:mr-2">
                                    <input
                                        type="checkbox"
                                        :checked="item.is_optional"
                                        :aria-label="`${displayTitle(item.anime)} is optional`"
                                        class="rounded border-control-border"
                                        @change="changeOptional(item, $event.target as HTMLInputElement)"
                                    />
                                    Optional
                                </label>
                                <button
                                    type="button"
                                    :class="iconButton"
                                    :disabled="index === 0"
                                    :aria-label="`Move ${displayTitle(item.anime)} up`"
                                    :data-up="item.id"
                                    @click="moveItem(items.indexOf(item), 'up')"
                                >
                                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><path d="M5 12l5-5 5 5" /></svg>
                                </button>
                                <button
                                    type="button"
                                    :class="iconButton"
                                    :disabled="index === items.length - 1"
                                    :aria-label="`Move ${displayTitle(item.anime)} down`"
                                    :data-down="item.id"
                                    @click="moveItem(items.indexOf(item), 'down')"
                                >
                                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><path d="M5 8l5 5 5-5" /></svg>
                                </button>
                                <button
                                    type="button"
                                    :class="[iconButton, 'hover:text-red-400']"
                                    :aria-label="`Remove ${displayTitle(item.anime)}`"
                                    :data-remove="item.id"
                                    @click="removeItem(item)"
                                >
                                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" class="size-5" aria-hidden="true"><path d="M5 5l10 10M15 5L5 15" /></svg>
                                </button>
                            </div>
                        </div>

                        <!-- Note -->
                        <div class="mt-2 sm:ml-9">
                            <input
                                :value="item.note ?? ''"
                                type="text"
                                maxlength="500"
                                :aria-label="`Note for ${displayTitle(item.anime)}`"
                                class="w-full bg-transparent border-0 border-b border-gray-800 text-base sm:text-sm text-gray-300 placeholder-gray-400 focus:border-primary-400 focus:ring-0 px-0 py-1"
                                placeholder="Add a note (e.g. 'Watch after Season 1 episode 12')..."
                                @blur="($event.target as HTMLInputElement).value !== (item.note ?? '') && updateItem(item, { note: ($event.target as HTMLInputElement).value || null })"
                            />
                        </div>
                    </li>
                </template>
            </ol>

            <div v-if="rows.length === 0" class="text-center py-8 text-gray-500 text-sm">
                Search above to add anime to this playlist.
            </div>
        </template>
    </div>
</template>
