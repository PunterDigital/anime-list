import { ref, type Ref } from 'vue'

export interface MutateCallbacks<TResult> {
    onSuccess?: (result: TResult) => void
    onError?: (error: unknown) => void
}

export interface Mutation<TArgs, TResult> {
    /** Fire and forget: an error goes to `onError` and is never thrown. */
    mutate: (args: TArgs, callbacks?: MutateCallbacks<TResult>) => void
    mutateAsync: (args: TArgs) => Promise<TResult>
    isPending: Ref<boolean>
}

/**
 * The slice of TanStack Query's useMutation the app used (card 6404): TanStack Query was
 * about 28 KB of JavaScript on every page for a few calls.
 */
export function useMutation<TArgs, TResult>(fn: (args: TArgs) => Promise<TResult>): Mutation<TArgs, TResult> {
    const isPending = ref(false)
    let running = 0

    async function mutateAsync(args: TArgs): Promise<TResult> {
        running++
        isPending.value = true
        try {
            return await fn(args)
        } finally {
            isPending.value = --running > 0
        }
    }

    function mutate(args: TArgs, callbacks: MutateCallbacks<TResult> = {}): void {
        mutateAsync(args).then(
            (result) => callbacks.onSuccess?.(result),
            (error) => callbacks.onError?.(error),
        )
    }

    return { mutate, mutateAsync, isPending }
}
