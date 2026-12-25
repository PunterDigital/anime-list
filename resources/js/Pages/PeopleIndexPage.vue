<script setup lang="ts">
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import EmptyState from '@/Components/EmptyState.vue'
import PaginationBar, { numbered, paged } from '@/Components/PaginationBar.vue'
import type { PersonCard } from '@/types/anime'
import CoverImage from '@/Components/CoverImage.vue'

defineOptions({ layout: AppLayout })

interface PeopleData {
    data: PersonCard[]
    meta: {
        current_page: number
        last_page: number
        per_page: number
        total: number
    }
}

const props = defineProps<{
    people: PeopleData
    filters: { search: string }
}>()

const search = ref(props.filters.search)

let searchDebounce: ReturnType<typeof setTimeout> | null = null

function applySearch() {
    const params: Record<string, string> = {}
    const term = search.value.trim()
    if (term !== '') {
        params.search = term
    }

    router.get(route('people.index'), params, {
        preserveState: true,
        preserveScroll: false,
        replace: true,
    })
}

function onSearchInput() {
    if (searchDebounce) clearTimeout(searchDebounce)
    searchDebounce = setTimeout(applySearch, 400)
}

function onSearchSubmit() {
    if (searchDebounce) {
        clearTimeout(searchDebounce)
        searchDebounce = null
    }
    applySearch()
}

function clearSearch() {
    search.value = ''
    onSearchSubmit()
}

function personUrl(person: PersonCard): string {
    return person.slug ? route('people.show', { person: person.slug }) : '#'
}
</script>

<template>
    <Head :title="numbered('Voice Actors', people.meta.current_page)">
        <meta name="description" content="Browse voice actors and their anime roles on AniTrack." />
        <link rel="canonical" :href="paged(route('people.index'), people.meta.current_page)" />
    </Head>

    <div>
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-100 md:text-3xl">Voice Actors</h1>
            <p class="mt-1 text-sm text-gray-400">
                Browse {{ people.meta.total.toLocaleString('en-US') }} voice actors.
            </p>
        </div>

        <div class="mb-6">
            <form @submit.prevent="onSearchSubmit">
                <input
                    v-model="search"
                    type="search"
                    placeholder="Search voice actors..."
                    class="w-full rounded-lg border border-control-border bg-gray-900 px-4 py-3 text-gray-200 placeholder-gray-400 outline-none transition focus:border-primary-400 focus:ring-1 focus:ring-primary-400"
                    @input="onSearchInput"
                />
            </form>
        </div>

        <div v-if="people.data.length" class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 2xl:grid-cols-8">
            <Link
                v-for="person in people.data"
                :key="person.id"
                :href="personUrl(person)"
                class="group block"
            >
                <div class="aspect-[5/7] overflow-hidden rounded-lg bg-gray-800">
                    <CoverImage
                        v-if="person.image_medium"
                        :src="person.image_medium"
                        :alt="person.name_full"
                        img-class="transition-transform group-hover:scale-105"
                    />
                    <div v-else class="flex h-full items-center justify-center text-gray-600">
                        <span class="text-4xl">?</span>
                    </div>
                </div>
                <div class="mt-2">
                    <h3 class="line-clamp-2 text-sm font-medium text-gray-200 group-hover:text-primary-400 transition">
                        {{ person.name_full }}
                    </h3>
                    <p v-if="person.name_native" class="line-clamp-1 text-xs text-gray-500">{{ person.name_native }}</p>
                    <p class="mt-0.5 text-xs text-gray-500">{{ person.role_count }} role{{ person.role_count === 1 ? '' : 's' }}</p>
                </div>
            </Link>
        </div>
        <EmptyState
            v-else
            title="No voice actors found"
            :text="filters.search ? `Nothing matches &quot;${filters.search}&quot;.` : undefined"
            :action="filters.search ? 'Clear search' : undefined"
            @action="clearSearch"
        />

        <div class="mt-8">
            <PaginationBar
                :current-page="people.meta.current_page"
                :last-page="people.meta.last_page"
                :total="people.meta.total"
            />
        </div>
    </div>
</template>
