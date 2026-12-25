import { onScopeDispose, ref, shallowRef, watch, type Ref } from 'vue'

interface QueryOptions<T> {
    /** How long an answer is reused for the same key, in ms. */
    staleTime: number
    /** Ask again after this many ms (`false`: don't), given the answer and how many have come. */
    refetchAfter?: (data: T, answers: number) => number | false
}

const cache = new Map<string, { data: unknown, at: number }>()

/**
 * The slice of TanStack Query's useQuery the app used (card 6404). `key` names the request;
 * null means "nothing to ask". A new key cancels the request in flight, and an answer is
 * reused for `staleTime`. Nothing is fetched during server rendering.
 */
export function useQuery<T>(
    key: Ref<string | null>,
    fetcher: (signal: AbortSignal) => Promise<T>,
    options: QueryOptions<T>,
) {
    const data = shallowRef<T>()
    const isFetching = ref(false)
    const isError = ref(false)
    let controller: AbortController | null = null
    let timer: ReturnType<typeof setTimeout> | undefined
    let answers = 0

    function stop() {
        controller?.abort()
        controller = null
        clearTimeout(timer)
        isFetching.value = false
    }

    function scheduleNext(answer: T) {
        const after = options.refetchAfter?.(answer, answers)
        if (after !== undefined && after !== false) timer = setTimeout(() => run(key.value), after)
    }

    async function run(k: string | null) {
        if (k === null) return
        stop()
        const mine = (controller = new AbortController())
        isFetching.value = true
        isError.value = false
        try {
            const answer = await fetcher(mine.signal)
            if (mine !== controller) return
            cache.set(k, { data: answer, at: Date.now() })
            data.value = answer
            isError.value = false
            answers++
            scheduleNext(answer)
        } catch {
            if (mine === controller && !mine.signal.aborted) isError.value = true
        } finally {
            if (mine === controller) isFetching.value = false
        }
    }

    if (typeof window !== 'undefined') {
        watch(key, (k) => {
            stop()
            answers = 0
            isError.value = false
            const hit = k === null ? undefined : cache.get(k)
            data.value = hit?.data as T | undefined
            if (k === null) return
            if (hit && Date.now() - hit.at < options.staleTime) {
                answers = 1
                scheduleNext(hit.data as T)
                return
            }
            run(k)
        }, { immediate: true })
        onScopeDispose(stop)
    }

    return { data, isFetching, isError, retry: () => run(key.value) }
}
