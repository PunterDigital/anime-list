<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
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

const box = ref<HTMLElement | null>(null)
const near = useNearScreen(box)

// A picture that doesn't load leaves the colour with the title on it, not the browser's
// broken-image icon (card 6719). One from the server HTML may have failed before we got here.
const failed = ref(false)
watch(() => props.src, () => { failed.value = false })
onMounted(() => {
    const img = box.value?.querySelector('img')
    if (img?.complete && img.naturalWidth === 0) failed.value = true
})

const escape = (text: string) => text.replace(/[&<>"]/g, (c) => `&#${c.charCodeAt(0)};`)
const withoutScript = computed(() =>
    `<img src="${escape(props.src ?? '')}" alt="${escape(props.alt)}" class="absolute inset-0 h-full w-full object-cover">`)
</script>

<template>
    <div ref="box" class="relative h-full w-full" :style="color ? { backgroundColor: color } : undefined">
        <span
            v-if="src && failed"
            class="absolute inset-0 flex items-center justify-center overflow-hidden bg-gray-950/70 p-2 text-center text-xs font-medium text-gray-200"
            data-test="cover-failed"
        >{{ alt }}</span>
        <template v-else-if="src && eager">
            <picture>
                <source media="(min-width: 768px)" :srcset="src" />
                <img
                    :src="near ? src : EMPTY_IMAGE"
                    :alt="alt"
                    class="h-full w-full object-cover"
                    :class="imgClass"
                    :fetchpriority="priority ? 'high' : undefined"
                    decoding="async"
                    @error="failed = true"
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
            @error="failed = true"
        />
    </div>
</template>
