<script setup lang="ts">
import { onMounted, ref, shallowRef, useId, useTemplateRef, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import { useDisclosure } from '@/composables/useDisclosure'
import type SearchSuggestions from '@/Components/SearchSuggestions.vue'

// The box is a plain form, so Enter (Go on a phone) opens Browse with the words. The
// suggestions are their own file (card 6665: this is in every page's header), downloaded
// when the box gets focus; if that fails, the form still works.
const props = withDefaults(defineProps<{
    placeholder?: string
    autofocus?: boolean
}>(), { placeholder: 'Search anime...' })

const id = useId()
const query = ref('')
const activeId = ref<string>()
const open = useDisclosure('root')
const input = ref<HTMLInputElement | null>(null)
const suggestions = shallowRef<typeof SearchSuggestions>()
const list = useTemplateRef<InstanceType<typeof SearchSuggestions>>('list')

watch(open, () => { activeId.value = undefined })

function onFocus() {
    open.value = true
    if (!suggestions.value) {
        import('@/Components/SearchSuggestions.vue').then((part) => { suggestions.value = part.default }, () => {})
    }
}

function onKeydown(event: KeyboardEvent) {
    // While a Japanese keyboard is composing, the keys belong to it.
    if (event.isComposing) return
    if (event.key === 'Escape' && list.value) {
        // Only the list closes; the next Escape is for the panel around the box.
        event.stopPropagation()
        open.value = false
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault()
        open.value = true
        list.value?.move(event.key === 'ArrowDown' ? 1 : -1)
    } else if (event.key === 'Enter' && activeId.value) {
        event.preventDefault()
        document.getElementById(activeId.value)?.click()
    }
}

function submit() {
    const search = query.value.trim()
    router.get(route('anime.index'), search ? { 'filter[search]': search } : {})
}

onMounted(() => { if (props.autofocus) input.value?.focus() })
</script>

<template>
    <div ref="root" class="relative">
        <form role="search" @submit.prevent="submit">
            <input
                ref="input"
                v-model="query"
                type="text"
                enterkeyhint="search"
                autocomplete="off"
                role="combobox"
                aria-label="Search anime"
                aria-autocomplete="list"
                :aria-expanded="!!list"
                :aria-controls="list ? id : undefined"
                :aria-activedescendant="list ? activeId : undefined"
                :placeholder="placeholder"
                class="w-full rounded-lg border border-control-border bg-gray-900 px-4 py-2.5 text-sm text-gray-200 placeholder-gray-400 outline-none transition focus:border-primary-400 focus:ring-1 focus:ring-primary-400"
                @focus="onFocus"
                @input="open = true"
                @keydown="onKeydown"
            />
        </form>
        <component
            :is="suggestions"
            v-if="suggestions && open && query.trim().length >= 2"
            :id="id"
            ref="list"
            v-model:active-id="activeId"
            :query="query.trim()"
        />
    </div>
</template>
