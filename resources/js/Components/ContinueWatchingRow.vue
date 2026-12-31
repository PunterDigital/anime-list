<script setup lang="ts">
import { computed, ref } from 'vue'
import CardRow from '@/Components/CardRow.vue'
import CoverImage from '@/Components/CoverImage.vue'
import ListEntryDialog from '@/Components/ListEntryDialog.vue'
import { useListEntries } from '@/composables/useListEntries'
import { useToast } from '@/composables/useToast'
import { currentEntries } from '@/lib/listEntries'
import type { ListEntryResource } from '@/types'

// Card 6679: home's row of what someone is watching, with +1.
const props = defineProps<{ entries: ListEntryResource[] }>()

const toast = useToast()
const editing = ref<ListEntryResource | null>(null)
const { addEpisode, offerUndo } = useListEntries((entry) => { editing.value = entry })

// Which titles and their order are settled when the row appears: +1 moves nothing, and a title
// that is finished here stays, with its last number, until the next visit.
const now = computed(() => new Map(currentEntries(props.entries).map(entry => [entry.id, entry])))
const ids = [...now.value.values()]
    .filter(entry => entry.status === 'watching')
    .sort((a, b) => b.updated_at.localeCompare(a.updated_at))
    .map(entry => entry.id)
const shown = computed(() => ids.map(id => now.value.get(id)).filter(entry => entry !== undefined))

function title(entry: ListEntryResource): string {
    return entry.anime?.title_english || entry.anime?.title_romaji || 'Unknown'
}

function finished(entry: ListEntryResource): boolean {
    return !!entry.anime?.episodes && entry.progress >= entry.anime.episodes
}

function onSaved() {
    toast.add({ severity: 'success', summary: 'List Updated', detail: title(editing.value!), life: 3000 })
    editing.value = null
}

function onDeleted() {
    offerUndo(editing.value!, title(editing.value!))
    editing.value = null
}
</script>

<template>
    <CardRow as="ul" label="Continue watching">
        <li v-for="entry in shown" :key="entry.id" class="w-[40%] shrink-0 sm:w-44">
            <Link :href="entry.anime?.slug ? route('anime.show', { anime: entry.anime.slug }) : '#'" class="group block">
                <div class="relative aspect-[5/7] overflow-hidden rounded-lg bg-gray-800">
                    <CoverImage
                        v-if="entry.anime?.cover_image_large || entry.anime?.cover_image_medium"
                        :src="entry.anime.cover_image_large || entry.anime.cover_image_medium"
                        :alt="title(entry)"
                        :color="entry.anime.cover_image_color"
                        img-class="transition-transform group-hover:scale-105"
                    />
                    <div v-if="entry.anime?.episodes" class="absolute inset-x-0 bottom-0 h-1 bg-gray-950/60">
                        <div class="h-full bg-primary-400" :style="{ width: `${Math.min(100, entry.progress / entry.anime.episodes * 100)}%` }" />
                    </div>
                </div>
                <h3 class="mt-1.5 truncate text-sm font-medium text-gray-200 transition group-hover:text-primary-400">
                    {{ title(entry) }}
                </h3>
            </Link>
            <div class="mt-1.5 flex items-center justify-between gap-2">
                <span class="font-mono text-xs text-gray-400">{{ entry.progress }} / {{ entry.anime?.episodes ?? '?' }}</span>
                <button
                    type="button"
                    class="h-9 min-w-14 rounded-lg border border-gray-700 bg-gray-800 px-3 text-sm font-medium text-gray-100 transition hover:border-primary-400 hover:text-primary-400 aria-disabled:cursor-default aria-disabled:text-gray-500 aria-disabled:hover:border-gray-700"
                    :aria-label="`One more episode of ${title(entry)}`"
                    :aria-disabled="finished(entry) || undefined"
                    @click="addEpisode(entry, entry.anime?.episodes)"
                >
                    +1
                </button>
            </div>
        </li>
    </CardRow>

    <ListEntryDialog
        v-if="editing?.anime"
        :anime="editing.anime"
        :entry="editing"
        @close="editing = null"
        @saved="onSaved"
        @deleted="onDeleted"
    />
</template>
