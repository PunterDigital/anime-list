import { computed, ref, type Ref } from 'vue'
import { http } from '@/lib/http'
import { useQuery } from '@/lib/query'
import { useNearScreen } from '@/composables/useNearScreen'
import type { FilterOption } from '@/types/anime'

interface FilterOptions {
    genres: FilterOption[]
    studios: FilterOption[]
}

/**
 * The genre and studio lists for the browse filters (card 6406): ~11 KB, downloaded once
 * `filters` is on screen. On phones that is when someone opens the filters.
 */
export function useFilterOptions(filters: Ref<HTMLElement | null>) {
    const onScreen = useNearScreen(filters)
    const attempt = ref(0)
    const key = computed(() => (onScreen.value ? `filter-options:${attempt.value}` : null))

    const { data, isError } = useQuery<FilterOptions>(
        key,
        async (signal) => (await http.get<FilterOptions>('/api/anime/filters', { signal })).data,
        { staleTime: 60 * 60 * 1000 },
    )

    return {
        genres: computed(() => data.value?.genres),
        studios: computed(() => data.value?.studios),
        failed: isError,
        retry: () => { attempt.value++ },
    }
}
