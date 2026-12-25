import { onMounted, onUnmounted } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import type { Page } from '@inertiajs/core'
import { useToast, type ToastSeverity } from '@/composables/useToast'

const SEVERITIES: Record<string, ToastSeverity> = { success: 'success', error: 'error', warning: 'warn', info: 'info' }

// These show the message themselves, because it has to stay: how to get a closed account back,
// for example.
const SHOWN_ON_THE_PAGE = ['LoginPage', 'ContactPage']

/**
 * Shows what a controller sent with `->with('message', …)` as a toast. It says that something
 * worked unless `->with('status', 'error' | 'warning' | 'info')` says otherwise (card 6715).
 */
export function useFlashToast() {
    const page = usePage()
    const toast = useToast()

    function show({ component, props }: Pick<Page, 'component' | 'props'>) {
        const { message, status } = (props.flash ?? {}) as { message?: string | null; status?: string | null }
        if (!message || SHOWN_ON_THE_PAGE.includes(component)) return
        toast.add({ severity: SEVERITIES[status ?? 'success'] ?? 'info', summary: message, life: 6000 })
    }

    // Every visit, not a watcher on the prop: Inertia keeps a prop that arrives with the same
    // value, so saving twice in a row wouldn't show the second time.
    onUnmounted(router.on('success', (event) => show(event.detail.page)))
    onMounted(() => show(page))
}
