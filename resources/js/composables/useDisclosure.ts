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
