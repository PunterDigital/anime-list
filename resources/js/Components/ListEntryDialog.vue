<script setup lang="ts">
import { onBeforeUnmount, onMounted, watch } from 'vue'
import { useLazyPart } from '@/lib/lazyPart'
import type { AnimeCard, ListEntryResource } from '@/types'

// Card 6405: the list entry dialog's code (dialog, select, slider: ~10 KB) downloads when
// someone opens it. Render this with v-if; it shows that it's loading straight away.
defineProps<{
    anime: Pick<AnimeCard, 'id' | 'title_english' | 'title_romaji' | 'episodes'>
    entry: ListEntryResource | null
}>()

const emit = defineEmits<{
    close: []
    saved: [entry: ListEntryResource]
    deleted: []
}>()

const { component: modal, state, load } = useLazyPart(() => import('@/Components/ListEntryModal.vue'))

// The dialog gives focus back to whatever had it when it opened: the button on the page,
// not our "Try again".
const opener = typeof document === 'undefined' ? null : document.activeElement as HTMLElement | null
watch(modal, () => opener?.focus?.(), { flush: 'sync' })

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape' && state.value !== 'ready') emit('close')
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown)
    load()
})
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown))
</script>

<template>
    <component
        :is="modal"
        v-if="modal"
        :anime="anime"
        :entry="entry"
        @close="emit('close')"
        @saved="(saved: ListEntryResource) => emit('saved', saved)"
        @deleted="emit('deleted')"
    />
    <Teleport v-else to="body">
        <div class="fixed inset-0 z-[1101] flex items-center justify-center bg-black/60" data-test="list-entry-loading">
            <div class="flex w-64 flex-col items-center gap-4 rounded-xl border border-control-track bg-control-overlay p-5 text-sm text-white">
                <p v-if="state === 'loading'" role="status">Loading…</p>
                <p v-else role="alert" class="text-center">This didn't load. Check your connection.</p>
                <div class="flex gap-2">
                    <button
                        v-if="state === 'failed'"
                        type="button"
                        class="rounded-lg bg-primary-500 px-3 py-1.5 font-medium text-white transition hover:bg-primary-600"
                        @click="load"
                    >
                        Try again
                    </button>
                    <button
                        type="button"
                        class="rounded-lg px-3 py-1.5 text-gray-400 transition hover:text-gray-100"
                        @click="emit('close')"
                    >
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
