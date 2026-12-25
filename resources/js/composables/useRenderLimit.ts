import { computed, ref, watch, type Ref, type WatchSource } from 'vue'

/**
 * Render a long list a slice at a time (card 5718): a 2,000-entry list drew
 * 2,000 cards, server-side render included. Filtering, sorting and the
 * status tabs still work on every item; only the first `step` (then
 * "Show more") are drawn. The slice starts over when a `resetOn` source
 * changes (a new filter or sort), not when the items reload after an edit.
 * `initial` is how many a page that comes back had shown (card 6676).
 */
export function useRenderLimit<T>(items: Ref<T[]>, resetOn: WatchSource[], initial = 0, step = 120) {
    const limit = ref(Math.max(step, initial))

    watch(resetOn, () => {
        limit.value = step
    })

    const visible = computed(() => items.value.slice(0, limit.value))
    const remaining = computed(() => Math.max(0, items.value.length - limit.value))

    function showMore() {
        limit.value += step
    }

    return { visible, remaining, showMore, limit, step }
}
