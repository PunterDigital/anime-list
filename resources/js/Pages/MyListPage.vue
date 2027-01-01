<script setup lang="ts">
import { ref, computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import AppToggleSwitch from '@/Components/ui/AppToggleSwitch.vue'
import ListEntries from '@/Components/ListEntries.vue'
import ListToolbar from '@/Components/ListToolbar.vue'
import ListEntryDialog from '@/Components/ListEntryDialog.vue'
import { useListEntries } from '@/composables/useListEntries'
import { useListView } from '@/composables/useListView'
import { useListVisibility } from '@/composables/useListVisibility'
import { useToast } from '@/composables/useToast'
import { currentEntries } from '@/lib/listEntries'
import type { ListEntryResource } from '@/types'
import { LIST_STATUS_LABELS } from '@/types'

defineOptions({ layout: AppLayout })

const props = defineProps<{
    entries: ListEntryResource[]
    /** Titles the export leaves out */
    not_exported: number
}>()

const { addEpisode, offerUndo } = useListEntries(openEdit)
const entries = computed(() => currentEntries(props.entries))

const page = usePage<{ auth: { user: import('@/types').User } }>()

const {
    status, sort, text, genres, viewMode, setViewMode,
    filtered, visible, remaining, showMore, counts, allGenres, isFiltered, clearFilters,
} = useListView(entries, () => props.entries, 'list_view')

// A new list shows where to start, not zeros and filters (card 6688).
const isEmpty = computed(() => props.entries.length === 0)

const stats = computed(() => {
    const scored = entries.value.filter(e => e.display_score != null && e.display_score > 0)
    const average = scored.reduce((sum, e) => sum + (e.display_score as number), 0) / scored.length
    const episodes = entries.value.reduce((sum, e) => sum + e.progress, 0)

    return [
        { label: 'Watching', value: counts.value.watching ?? 0 },
        { label: 'Completed', value: counts.value.completed ?? 0 },
        { label: 'Avg score', value: scored.length ? average.toFixed(1) : '—' },
        { label: 'Time', value: `${Math.round((episodes * 24) / 60 / 24 * 10) / 10}d`, title: `${episodes.toLocaleString('en-US')} episodes` },
    ]
})

const user = computed(() => page.props.auth.user)

const { isPublic: listIsPublic, savedPublic, save: saveVisibility } = useListVisibility()

const publicUrl = computed(() => {
    if (!savedPublic.value || !user.value?.username) return null
    return route('profile.list', { user: user.value.username })
})

const copied = ref(false)
function copyUrl() {
    if (!publicUrl.value) return
    navigator.clipboard.writeText(publicUrl.value)
    copied.value = true
    setTimeout(() => { copied.value = false }, 2000)
}

const editingEntry = ref<ListEntryResource | null>(null)
const showEditModal = ref(false)

function openEdit(entry: ListEntryResource) {
    editingEntry.value = entry
    showEditModal.value = true
}

const toast = useToast()

function onSaved(entry: ListEntryResource) {
    showEditModal.value = false
    const anime = editingEntry.value?.anime
    toast.add({
        severity: 'success',
        summary: 'List Updated',
        detail: `${anime?.title_english || anime?.title_romaji} — ${LIST_STATUS_LABELS[entry.status]}`,
        life: 3000,
    })
}

function onDeleted() {
    showEditModal.value = false
    const entry = editingEntry.value!
    offerUndo(entry, entry.anime?.title_english || entry.anime?.title_romaji || '')
}
</script>

<template>
    <Head title="Library" />
    <div class="space-y-3 sm:space-y-4">
        <!-- Card 6711: the titles start in the top half of the screen -->
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
            <h1 class="text-2xl font-bold text-gray-100 md:text-3xl">Your collection</h1>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 max-sm:order-last max-sm:w-full">
                <div class="flex items-center gap-2">
                    <AppToggleSwitch id="list-is-public" v-model="listIsPublic" @update:model-value="saveVisibility" />
                    <label for="list-is-public" class="text-sm text-gray-400">Public</label>
                </div>
                <AppButton
                    v-if="publicUrl"
                    size="small"
                    severity="secondary"
                    :class="copied ? 'text-green-400!' : ''"
                    @click="copyUrl"
                >
                    <svg v-if="!copied" xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                        <path d="M15 8a3 3 0 10-2.977-2.63l-4.94 2.47a3 3 0 100 4.319l4.94 2.47a3 3 0 10.895-1.789l-4.94-2.47a3.027 3.027 0 000-.74l4.94-2.47C13.456 7.68 14.19 8 15 8z" />
                    </svg>
                    <svg v-else xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                    </svg>
                    {{ copied ? 'Copied!' : 'Share' }}
                </AppButton>
                <a v-if="!isEmpty" :href="route('list.export')" class="text-sm text-gray-400 transition hover:text-gray-200">Export XML</a>
                <Link v-if="!isEmpty" :href="route('import')" class="text-sm text-gray-400 transition hover:text-gray-200">Import</Link>
                <p v-if="not_exported > 0" class="w-full text-xs text-gray-400" data-test="not-exported">
                    The export is for MyAnimeList and leaves out {{ not_exported }} {{ not_exported === 1 ? 'title' : 'titles' }} it doesn't have.
                </p>
            </div>
            <dl v-if="!isEmpty" class="flex w-full flex-wrap gap-x-2.5 gap-y-0.5 text-sm text-gray-400 sm:gap-x-5" data-test="list-stats">
                <div v-for="stat in stats" :key="stat.label" class="flex gap-1 max-sm:text-xs" :title="stat.title">
                    <dt>{{ stat.label }}</dt>
                    <dd class="font-semibold text-gray-100">{{ stat.value }}</dd>
                </div>
            </dl>
        </div>

        <ListToolbar
            v-if="!isEmpty"
            v-model:status="status"
            v-model:sort="sort"
            v-model:text="text"
            v-model:genres="genres"
            :view-mode="viewMode"
            :counts="counts"
            :matching="filtered.length"
            :all-genres="allGenres"
            @update:view-mode="setViewMode"
        />

        <ListEntries
            :entries="visible"
            :view-mode="viewMode"
            :remaining="remaining"
            :filtered="isFiltered && !isEmpty"
            :status="isEmpty ? undefined : status"
            @edit="openEdit"
            @progress="(entry) => addEpisode(entry, entry.anime?.episodes)"
            @more="showMore"
            @clear="clearFilters"
        >
            <template #empty>
                <p class="text-lg font-medium text-gray-200">Your list is empty</p>
                <p class="mt-1 text-sm text-gray-400">Find something you're watching, or bring your list with you.</p>
                <div class="mt-6 flex flex-wrap justify-center gap-3">
                    <AppButton label="Browse anime" :href="route('anime.index')" />
                    <AppButton label="Import from MyAnimeList" severity="secondary" :href="route('import')" />
                </div>
            </template>
        </ListEntries>

        <ListEntryDialog
            v-if="showEditModal && editingEntry?.anime"
            :anime="editingEntry.anime"
            :entry="editingEntry"
            @close="showEditModal = false"
            @saved="onSaved"
            @deleted="onDeleted"
        />
    </div>
</template>
