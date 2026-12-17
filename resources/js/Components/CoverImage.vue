<script setup lang="ts">
import { ref } from 'vue'
import { useNearScreen } from '@/composables/useNearScreen'

/**
 * A cover that fills its box and downloads only once it's nearly on screen (card 6407).
 * Until then the box shows the anime's own colour. The box's size comes from the parent,
 * so nothing moves when the image arrives.
 */
defineProps<{
    src: string | null | undefined
    alt: string
    color?: string | null
    /** Already on the first screen: part of the server HTML, so it doesn't wait for our code. */
    eager?: boolean
    imgClass?: string
}>()

const box = ref<HTMLElement | null>(null)
const near = useNearScreen(box)
</script>

<template>
    <div ref="box" class="h-full w-full" :style="color ? { backgroundColor: color } : undefined">
        <img
            v-if="src && (eager || near)"
            :src="src"
            :alt="alt"
            class="h-full w-full object-cover"
            :class="imgClass"
            decoding="async"
        />
    </div>
</template>
