<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { EMPTY_IMAGE } from '@/lib/emptyImage'

/**
 * Shiori, AniTrack's mascot, with the page's title beside her (card 7082). The name comes from
 * App\Support\ShioriPicture. On phones she stands above the title, and her picture waits until
 * the page can be used, like the covers (card 6509).
 */
defineProps<{ name: string }>()

const ready = ref(false)
onMounted(() => { ready.value = true })
</script>

<template>
    <!-- z-10: the search list opens over the next part of the page. -->
    <section class="relative z-10 md:flex md:min-h-72 md:items-center" data-test="shiori">
        <div class="relative aspect-video overflow-hidden rounded-xl bg-gray-900 md:absolute md:inset-0 md:aspect-auto">
            <picture>
                <source media="(min-width: 768px)" :srcset="`/shiori/${name}-1280.webp`" />
                <img
                    :src="ready ? `/shiori/${name}-640.webp` : EMPTY_IMAGE"
                    alt="Shiori, AniTrack's mascot"
                    class="h-full w-full object-cover object-top"
                    decoding="async"
                />
            </picture>
            <div class="absolute inset-0 hidden bg-linear-to-r from-gray-950 via-gray-950/80 to-transparent to-75% md:block lg:to-60%" />
        </div>
        <div class="relative mt-6 md:mt-0 md:w-1/2 md:p-8">
            <slot />
        </div>
    </section>
</template>
