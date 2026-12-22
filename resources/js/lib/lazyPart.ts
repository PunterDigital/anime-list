import { onBeforeUnmount, ref, shallowRef, type Component } from 'vue'

export type LazyPartState = 'loading' | 'failed' | 'ready'

/**
 * Code for a part of the page that starts hidden (card 6405): it downloads when `load()` is
 * called, and a failed download can be tried again. `import()` is written at the call site,
 * so Vite gives the part its own files.
 */
export function useLazyPart<T extends Component>(importer: () => Promise<{ default: T }>) {
    const component = shallowRef<T | null>(null)
    const state = ref<LazyPartState>('loading')
    let failures = 0
    let gone = false
    onBeforeUnmount(() => { gone = true })

    async function load() {
        // After a deploy this page's files no longer exist, so trying again can't work: the
        // second time round, load the page anew.
        if (failures > 1) {
            window.location.reload()
            return
        }
        state.value = 'loading'
        try {
            const loaded = await importer()
            if (gone) return
            component.value = loaded.default
            state.value = 'ready'
        } catch {
            failures++
            if (!gone) state.value = 'failed'
        }
    }

    return { component, state, load }
}
