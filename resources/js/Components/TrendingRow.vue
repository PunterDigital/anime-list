<script setup lang="ts">
import CardRow from '@/Components/CardRow.vue'
import CoverImage from '@/Components/CoverImage.vue'
import ScoreBadge from '@/Components/ScoreBadge.vue'
import { animeUrl, displayTitle } from '@/lib/animeLink'
import type { RowCard } from '@/types/anime'

defineProps<{ items: RowCard[] }>()
</script>

<template>
    <section>
        <header class="mb-6 flex items-end justify-between gap-4 border-b border-gray-800 pb-4">
            <div>
                <h2 class="text-2xl font-bold text-gray-100">Trending this week</h2>
                <p class="mt-1 text-sm text-gray-400">The top 10 right now.</p>
            </div>
            <Link :href="route('anime.index', { sort: '-trending' })" class="shrink-0 text-sm text-primary-400 transition hover:text-primary-300" aria-label="See all trending anime">See all</Link>
        </header>

        <CardRow label="Trending this week">
            <Link
                v-for="(anime, index) in items"
                :key="anime.id ?? anime.anilist_id"
                :href="animeUrl(anime)"
                class="group relative w-[40%] shrink-0 sm:w-44"
            >
                <div class="relative aspect-[5/7] overflow-hidden rounded-lg bg-gray-800">
                    <CoverImage
                        v-if="anime.cover_image_large || anime.cover_image_medium"
                        :src="anime.cover_image_large || anime.cover_image_medium"
                        :alt="displayTitle(anime)"
                        :color="anime.cover_image_color"
                        img-class="transition-transform group-hover:scale-105"
                    />
                    <div
                        class="absolute -bottom-2 -left-2 text-6xl font-black leading-none text-white drop-shadow-[0_2px_8px_rgba(0,0,0,0.9)] sm:text-7xl"
                        style="-webkit-text-stroke: 2px rgb(17 24 39);"
                    >
                        {{ index + 1 }}
                    </div>
                    <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/80 to-transparent p-2 text-right">
                        <ScoreBadge :score="anime.average_score" size="sm" />
                    </div>
                </div>
                <h3 class="mt-1.5 line-clamp-2 text-sm font-medium text-gray-200 transition group-hover:text-primary-400">
                    {{ displayTitle(anime) }}
                </h3>
            </Link>
        </CardRow>
    </section>
</template>
