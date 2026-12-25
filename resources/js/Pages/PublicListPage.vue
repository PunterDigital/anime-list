<script setup lang="ts">
import { computed } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import ListEntries from '@/Components/ListEntries.vue'
import ListToolbar from '@/Components/ListToolbar.vue'
import { useListView } from '@/composables/useListView'
import type { ListEntryResource, UserProfile } from '@/types'

defineOptions({ layout: AppLayout })

const props = defineProps<{
    profile: UserProfile
    is_public: boolean
    entries: ListEntryResource[]
}>()

const {
    status, sort, text, genres, viewMode, setViewMode,
    filtered, visible, remaining, showMore, counts, allGenres, isFiltered, clearFilters,
} = useListView(computed(() => props.entries), () => props.entries, 'public_list_view')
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
        <h1 class="text-2xl font-bold tracking-tight text-gray-100 sm:text-3xl">
            <Link :href="route('profile.show', { user: profile.username })" class="transition hover:text-primary-400">{{ profile.name }}</Link>'s Anime List
        </h1>

        <ListToolbar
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
            readonly
            :entries="visible"
            :view-mode="viewMode"
            :remaining="remaining"
            :filtered="isFiltered && entries.length > 0"
            :status="entries.length > 0 ? status : undefined"
            @more="showMore"
            @clear="clearFilters"
        >
            <template #empty>
                <p class="text-gray-400">{{ profile.name }} hasn't added any titles yet.</p>
            </template>
        </ListEntries>
    </div>
</template>
