<script setup lang="ts">
import { computed } from 'vue'
import LibraryCardsView from '@/Components/LibraryCardsView.vue'
import LibraryRowsView from '@/Components/LibraryRowsView.vue'
import LibraryDataTable from '@/Components/LibraryDataTable.vue'
import AppButton from '@/Components/ui/AppButton.vue'
import type { ListTab } from '@/composables/useListView'
import type { ListEntryResource, ListStatus, ListViewMode } from '@/types'
import { LIST_STATUS_LABELS } from '@/types'

/** The titles of a list in the chosen view, on My List and, `readonly`, on the public list (card 6712). */
const props = defineProps<{
    entries: ListEntryResource[]
    viewMode: ListViewMode
    /** Titles behind "Show more". */
    remaining: number
    /** A search or a genre leaves titles out. */
    filtered: boolean
    /** The chosen tab, unless the whole list is empty. */
    status?: ListTab
    readonly?: boolean
}>()

defineEmits<{
    edit: [entry: ListEntryResource]
    progress: [entry: ListEntryResource]
    more: []
    clear: []
}>()

const view = computed(() => ({ card: LibraryCardsView, compact: LibraryRowsView, table: LibraryDataTable })[props.viewMode])
</script>

<template>
    <div v-if="entries.length === 0" class="rounded-xl border border-dashed border-gray-700 bg-gray-900/30 px-6 py-16 text-center">
        <template v-if="filtered || (status && status !== 'all')">
            <p class="text-lg font-medium text-gray-200">{{ filtered ? 'No titles match' : `Nothing in ${LIST_STATUS_LABELS[status as ListStatus]}` }}</p>
            <p class="mt-1 mb-4 text-sm text-gray-400">
                {{ filtered ? 'Nothing on this list fits the tab, search and genres you picked.' : 'Titles with this status show up here.' }}
            </p>
            <AppButton :label="filtered ? 'Clear filters' : 'Show all titles'" severity="secondary" @click="$emit('clear')" />
        </template>
        <slot v-else name="empty" />
    </div>
    <template v-else>
        <component
            :is="view"
            :entries="entries"
            :readonly="readonly"
            @edit="(entry: ListEntryResource) => $emit('edit', entry)"
            @progress="(entry: ListEntryResource) => $emit('progress', entry)"
        />
        <div v-if="remaining > 0" class="mt-6 flex justify-center" data-test="list-show-more">
            <AppButton :label="`Show more (${remaining} left)`" severity="secondary" outlined @click="$emit('more')" />
        </div>
    </template>
</template>
