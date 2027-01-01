<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/PageHeader.vue'
import type { PlaylistCard } from '@/types'
import AppButton from '@/Components/ui/AppButton.vue'
import CoverImage from '@/Components/CoverImage.vue'
import PaginationBar from '@/Components/PaginationBar.vue'

defineOptions({ layout: AppLayout })

defineProps<{
    playlists: {
        data: PlaylistCard[]
        meta: { current_page: number; last_page: number; total: number; per_page: number }
    }
}>()
</script>

<template>
    <Head title="My Playlists" />
    <div>
        <PageHeader title="My Playlists" class="mb-6"><template #actions><AppButton :href="route('playlists.create')" label="Create Playlist" size="small" /></template></PageHeader>

        <div v-if="playlists.data.length === 0" class="text-center py-16 text-gray-500">
            <p class="text-lg mb-2">No playlists yet</p>
            <p class="text-sm">Create a watch order playlist to help others discover anime in the right order.</p>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-for="playlist in playlists.data"
                :key="playlist.id"
                :href="route('playlists.edit', { playlist: playlist.slug })"
                class="block bg-gray-900 border border-gray-800 rounded-xl p-4 hover:border-gray-700 transition group"
            >
                <!-- Cover thumbnails -->
                <div v-if="playlist.cover_images.length > 0" class="mb-3 grid grid-cols-4 gap-1.5">
                    <div v-for="(src, i) in playlist.cover_images" :key="i" class="aspect-[5/7] overflow-hidden rounded bg-gray-800">
                        <CoverImage :src="src" alt="" />
                    </div>
                </div>
                <div v-else class="mb-3 flex h-20 items-center justify-center rounded-lg bg-gray-800 text-sm text-gray-400">
                    No anime added
                </div>

                <h2 class="font-semibold text-gray-100 group-hover:text-primary-400 transition truncate">
                    {{ playlist.title }}
                </h2>
                <div class="flex items-center gap-2 mt-1 text-xs text-gray-500">
                    <span>{{ playlist.item_count }} anime</span>
                    <span>&middot;</span>
                    <span :class="playlist.is_public ? 'text-green-500' : 'text-gray-500'">
                        {{ playlist.is_public ? 'Public' : 'Private' }}
                    </span>
                </div>
            </Link>
        </div>

        <PaginationBar
            class="mt-8"
            :current-page="playlists.meta.current_page"
            :last-page="playlists.meta.last_page"
            :total="playlists.meta.total"
        />
    </div>
</template>
