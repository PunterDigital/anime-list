import { inject, reactive, type App, type InjectionKey } from 'vue'

// Card 4272: replaces PrimeVue's ToastService/useToast with the same `add`
// call. One store per app (installed in app.ts and ssr.ts), so SSR requests
// never share toasts. AppToast in the layout shows them.
export type ToastSeverity = 'success' | 'info' | 'warn' | 'error'

export interface ToastMessage {
    severity?: ToastSeverity
    summary?: string
    detail?: string
    /** Milliseconds before it closes itself; leave out to keep it until closed. */
    life?: number
    /** A new toast with the same key takes the place of the old one. */
    key?: string
    /** A button in the toast; pressing it closes the toast. */
    action?: { label: string, run: () => void }
}

export interface ShownToast extends Required<Pick<ToastMessage, 'severity'>>, Omit<ToastMessage, 'severity'> {
    id: number
}

export interface ToastStore {
    messages: ShownToast[]
    add(message: ToastMessage): void
    remove(id: number): void
    /** Keeps a toast open while someone points at it or has the focus in it; `false` starts its time again. */
    hold(id: number, held: boolean): void
    removeAll(): void
}

const key: InjectionKey<ToastStore> = Symbol('toast')

const MAX_SHOWN = 3

export function createToast() {
    let next = 0
    const timers = new Map<number, ReturnType<typeof setTimeout>>()

    const store: ToastStore = reactive({
        messages: [] as ShownToast[],
        add(message: ToastMessage) {
            // Card 6715: a message that is already there starts its time again instead of
            // stacking, and the oldest makes room for a fourth.
            const { severity = 'info', summary, detail } = message
            const same = store.messages.find((m) => m.severity === severity && m.summary === summary && m.detail === detail)
            const id = same?.id ?? ++next
            // Its button does what the newest one would.
            if (same) Object.assign(same, message)
            else {
                const replaced = message.key && store.messages.find((m) => m.key === message.key)
                if (replaced) store.remove(replaced.id)
                if (store.messages.length >= MAX_SHOWN) store.remove(store.messages[0]!.id)
                store.messages.push({ ...message, severity, id })
            }
            store.hold(id, false)
        },
        hold(id: number, held: boolean) {
            clearTimeout(timers.get(id))
            timers.delete(id)
            const life = store.messages.find((m) => m.id === id)?.life
            if (!held && life && typeof window !== 'undefined') {
                timers.set(id, setTimeout(() => store.remove(id), life))
            }
        },
        remove(id: number) {
            clearTimeout(timers.get(id))
            timers.delete(id)
            const index = store.messages.findIndex((m) => m.id === id)
            if (index !== -1) store.messages.splice(index, 1)
        },
        removeAll() {
            for (const timer of timers.values()) clearTimeout(timer)
            timers.clear()
            store.messages.splice(0)
        },
    })

    return {
        store,
        install(app: App) {
            app.provide(key, store)
        },
    }
}

export function useToast(): ToastStore {
    const store = inject(key)
    if (!store) throw new Error('useToast() needs createToast() installed on the app')
    return store
}
