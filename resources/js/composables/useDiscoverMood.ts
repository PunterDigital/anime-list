import { computed, type Ref } from 'vue'
import { http } from '@/lib/http'
import { useQuery } from '@/lib/query'
import type { AnimeCard } from '@/types/anime'

export type DiscoverLength = 'short' | 'standard' | 'long' | 'movie'

interface MoodResponse {
    slug: string
    length: DiscoverLength | null
    data: AnimeCard[]
}

export function useDiscoverMood(
    selectedMood: Ref<string | null>,
    selectedLength: Ref<DiscoverLength | null>,
) {
    const key = computed(() => (selectedMood.value === null ? null : `discover-mood:${selectedMood.value}:${selectedLength.value ?? ''}`))

    const { data, isFetching, isError, retry } = useQuery<MoodResponse>(
        key,
        async (signal) => (await http.get<MoodResponse>(
            `/api/discover/mood/${encodeURIComponent(selectedMood.value ?? '')}`,
            {
                params: selectedLength.value ? { length: selectedLength.value } : undefined,
                signal,
            },
        )).data,
        { staleTime: 5 * 60 * 1000 },
    )

    const results = computed<AnimeCard[]>(() => data.value?.data ?? [])

    return {
        results,
        isLoading: isFetching,
        isError,
        retry,
    }
}
