import { onScopeDispose, ref, useTemplateRef, watch } from 'vue'

/**
 * A button that opens a menu or panel (cards 6665 and 6670). `refName` is the template ref of
 * the box around both; the button inside it carries `aria-expanded`. It closes on Escape
 * (focus goes back to the button), on a press or focus outside the box, and when a link
 * inside it is followed or a form sent.
 */
export function useDisclosure(refName: string) {
    const root = useTemplateRef<HTMLElement>(refName)
    const open = ref(false)

    function onOutside(event: Event) {
        if (!root.value?.contains(event.target as Node)) open.value = false
    }

    function onLeave(event: Event) {
        const target = event.target as Element
        if (root.value?.contains(target) && (event.type === 'submit' || target.closest('a'))) open.value = false
    }

    function onKeydown(event: KeyboardEvent) {
        if (event.key !== 'Escape') return
        open.value = false
        root.value?.querySelector<HTMLElement>('[aria-expanded]')?.focus()
    }

    function listen(on: boolean) {
        if (typeof document === 'undefined') return
        const change = on ? document.addEventListener.bind(document) : document.removeEventListener.bind(document)
        change('pointerdown', onOutside)
        change('focusin', onOutside)
        change('click', onLeave)
        change('submit', onLeave)
        change('keydown', onKeydown as EventListener)
    }

    watch(open, listen)
    onScopeDispose(() => listen(false))

    return open
}
/**
 * Where a list goes next to its button (card 6713): under it, or above it when it doesn't fit
 * below and there's more room above. `maxHeight` keeps it on the screen, the part above a
 * phone's keyboard included. `wasUp` keeps the side while the page scrolls.
 */
export function placeNear(button: DOMRect, height: number, wasUp?: boolean) {
    const view = window.visualViewport
    const top = view?.offsetTop ?? 0
    const above = button.top - top - 10
    const below = top + (view?.height ?? window.innerHeight) - button.bottom - 10
    const up = wasUp !== undefined && (wasUp ? above : below) >= 120 ? wasUp : below < height && above > below
    return { up, maxHeight: Math.max(120, up ? above : below) }
}

/** Calls `fn` whenever the page scrolls or the screen (or a phone's keyboard) changes. */
export function onViewChange(fn: (event: Event) => void, on: boolean) {
    for (const [target, type] of [[window, 'scroll'], [window, 'resize'], [window.visualViewport, 'resize'], [window.visualViewport, 'scroll']] as const) {
        if (on) target?.addEventListener(type, fn, true)
        else target?.removeEventListener(type, fn, true)
    }
}
