import { computed, useAttrs, type StyleValue } from 'vue'

// Card 4272: for components whose `class`/`style` go on a wrapper while
// every other attribute (id, aria-*, disabled, listeners) goes on the
// control inside. Use with `defineOptions({ inheritAttrs: false })`.
export function useSplitAttrs() {
    const attrs = useAttrs()

    return {
        rootClass: computed(() => attrs.class),
        rootStyle: computed(() => attrs.style as StyleValue),
        controlAttrs: computed(() =>
            Object.fromEntries(Object.entries(attrs).filter(([key]) => key !== 'class' && key !== 'style')),
        ),
    }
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
