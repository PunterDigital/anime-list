import { computed, ref, type Ref } from 'vue'
import { http } from '@/lib/http'
import { useQuery } from '@/lib/query'
import { useDebounce } from './useDebounce'
import type { SearchResponse } from '@/types'

export function useAnimeSearch(query: Ref<string> = ref('')) {
    const debouncedQuery = useDebounce(query, 300)
    const key = computed(() => (debouncedQuery.value.length >= 2 ? `anime-search:${debouncedQuery.value}` : null))

    const { data, isFetching, isError, retry } = useQuery<SearchResponse>(
        key,
        async (signal) => (await http.get<SearchResponse>('/api/search', {
            params: { q: debouncedQuery.value },
            signal,
        })).data,
        {
            staleTime: 5 * 60 * 1000,
            // A miss queues an AniList lookup (card 5707): ask again every 2 s
            // while it's pending, up to 5 times, so new titles show up.
            refetchAfter: (answer, answers) => (answer.pending && answers <= 5 ? 2000 : false),
        },
    )

    const results = computed(() => data.value?.data ?? [])
    const total = computed(() => data.value?.total ?? 0)

    return {
        query,
        debouncedQuery,
        results,
        total,
        answer: data,
        suggestion: computed(() => data.value?.suggestion ?? undefined),
        // "Searching..." from the first letter until the first answer for these words; a refetch keeps it.
        isLoading: computed(() => query.value !== debouncedQuery.value || (isFetching.value && !data.value)),
        isError,
        retry,
    }
}
