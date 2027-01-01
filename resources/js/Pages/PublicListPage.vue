<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, shallowRef } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ListEntries from '@/Components/ListEntries.vue'
import ListToolbar from '@/Components/ListToolbar.vue'
import { useListView } from '@/composables/useListView'
import { http } from '@/lib/http'
import type { ListEntryResource, ListStatus, UserProfile } from '@/types'

defineOptions({ layout: AppLayout })

const props = defineProps<{
    profile: UserProfile
    is_public: boolean
    /** The last changed ones; a long list has more (card 7112). */
    entries: ListEntryResource[]
    counts: Partial<Record<ListStatus, number>>
}>()

const total = Object.values(props.counts).reduce((sum, count) => sum + count, 0)
const rest = shallowRef<ListEntryResource[]>([])
const allEntries = computed(() => [...props.entries, ...rest.value])

const {
    status, sort, text, genres, viewMode, setViewMode,
    filtered, visible, remaining, showMore, counts: loadedCounts, allGenres, isFiltered, clearFilters,
} = useListView(allEntries, () => allEntries.value, 'public_list_view')

const loading = ref<'no' | 'yes' | 'failed'>(props.entries.length < total ? 'yes' : 'no')
// The tabs are right from the start.
const tabCounts = computed(() => (loading.value === 'no' ? loadedCounts.value : { all: total, ...props.counts }))
const leaving = new AbortController()

async function loadRest() {
    loading.value = 'yes'
    try {
        const url = route('profile.list.entries', { user: props.profile.username })
        const found = new Map(props.entries.map(entry => [entry.id, entry]))
        for (let page = 2; ; page++) {
            const { data } = await http.get<{ entries: ListEntryResource[] }>(url, { params: { page }, signal: leaving.signal })
            // Someone who changes their list meanwhile moves a title to another page.
            for (const entry of data.entries) if (!found.has(entry.id)) found.set(entry.id, entry)
            if (data.entries.length < props.entries.length) break
        }
        rest.value = [...found.values()].slice(props.entries.length)
        loading.value = 'no'
    } catch {
        if (!leaving.signal.aborted) loading.value = 'failed'
    }
}

onMounted(() => {
    if (loading.value === 'yes') void loadRest()
})
onUnmounted(() => leaving.abort())
</script>

<template>
    <Head :title="`${profile.name}'s Anime List`">
        <meta name="description" :content="`Browse ${profile.name}'s anime list on AniTrack.`" />
        <link rel="canonical" :href="route('profile.list', { user: profile.username })" />
    </Head>

    <div v-if="!is_public" class="mx-auto max-w-4xl py-16 text-center">
        <h1 class="mb-2 text-2xl font-bold">{{ profile.name }}'s Anime List</h1>
        <p class="text-gray-400">This list is private.</p>
        <Link
            :href="route('profile.show', { user: profile.username })"
            class="mt-4 inline-block text-sm text-primary-400 hover:text-primary-300"
        >
            View profile
        </Link>
    </div>

    <div v-else class="space-y-3 sm:space-y-4">
        <h1 class="text-2xl font-bold text-gray-100 md:text-3xl">
            <Link :href="route('profile.show', { user: profile.username })" class="transition hover:text-primary-400">{{ profile.name }}</Link>'s Anime List
        </h1>

        <ListToolbar
            v-model:status="status"
            v-model:sort="sort"
            v-model:text="text"
            v-model:genres="genres"
            :view-mode="viewMode"
            :counts="tabCounts"
            :matching="filtered.length"
            :all-genres="allGenres"
            @update:view-mode="setViewMode"
        />

        <p v-if="loading !== 'no'" role="status" class="text-sm text-gray-400">
            <template v-if="loading === 'yes'">Loading the rest of the list. Search and sorting use the last {{ allEntries.length }} titles until then.</template>
            <template v-else>
                The rest of the list didn't load.
                <button type="button" class="text-primary-400 underline hover:text-primary-300" @click="loadRest">Try again</button>
            </template>
        </p>

        <ListEntries
            readonly
            :entries="visible"
            :view-mode="viewMode"
            :remaining="remaining"
            :filtered="isFiltered && allEntries.length > 0"
            :status="allEntries.length > 0 ? status : undefined"
            @more="showMore"
            @clear="clearFilters"
        >
            <template #empty>
                <p class="text-gray-400">{{ profile.name }} hasn't added any titles yet.</p>
            </template>
        </ListEntries>
    </div>
</template>
