<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useNearScreen } from '@/composables/useNearScreen'
import { EMPTY_IMAGE } from '@/lib/emptyImage'

/**
 * A cover that fills its box and downloads only once it's nearly on screen (card 6407).
 * Until then the box shows the anime's own colour. The box's size comes from the parent,
 * so nothing moves when the image arrives.
 */
const props = defineProps<{
    src: string | null | undefined
    alt: string
    color?: string | null
    /**
     * Already on the first screen. Wide screens download it straight from the server HTML.
     * Phones wait until the page can be used: on slow 3G these covers held our code back by
     * up to a second (card 6509). Without JavaScript the noscript copy shows it.
     */
    eager?: boolean
    /** The page's main picture: ahead of the other ones. */
    priority?: boolean
    imgClass?: string
}>()
/** The cover has arrived, or won't. */
const emit = defineEmits<{ done: [] }>()

const box = ref<HTMLElement | null>(null)
const image = ref<HTMLImageElement | null>(null)
const near = useNearScreen(box)

function checkDone() {
    if (image.value?.complete && image.value.currentSrc !== EMPTY_IMAGE) emit('done')
}
// The server HTML's cover can be done before this code runs: no load event then.
onMounted(checkDone)

const escape = (text: string) => text.replace(/[&<>"]/g, (c) => `&#${c.charCodeAt(0)};`)
const withoutScript = computed(() =>
    `<img src="${escape(props.src ?? '')}" alt="${escape(props.alt)}" class="absolute inset-0 h-full w-full object-cover">`)
</script>

<template>
    <div ref="box" class="relative h-full w-full" :style="color ? { backgroundColor: color } : undefined">
        <template v-if="src && eager">
            <picture>
                <source media="(min-width: 768px)" :srcset="src" />
                <img
                    ref="image"
                    :src="near ? src : EMPTY_IMAGE"
                    :alt="alt"
                    class="h-full w-full object-cover"
                    :class="imgClass"
                    :fetchpriority="priority ? 'high' : undefined"
                    decoding="async"
                    @load="checkDone"
                    @error="checkDone"
                />
            </picture>
            <!-- Both values are escaped above. A browser with JavaScript reads this as plain text. -->
            <!-- eslint-disable-next-line vue/no-v-html -->
            <noscript v-html="withoutScript" />
        </template>
        <img
            v-else-if="src && near"
            :src="src"
            :alt="alt"
            class="h-full w-full object-cover"
            :class="imgClass"
            decoding="async"
        />
    </div>
</template>
