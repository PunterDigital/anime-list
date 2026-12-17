import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue'

// `loading="lazy"` isn't enough on a phone: on a slow connection Chrome starts images up to
// 2,500 px below the screen, so home downloaded 32 covers (2.2 MB) before anyone scrolled
// (card 6407). One observer for every cover: only what's on screen until the first scroll, and
// well ahead after that, so covers are there by the time they're scrolled to.
const BEFORE_SCROLLING = 0
const WHILE_SCROLLING = 800

const waiting = new Map<Element, () => void>()
let observer: IntersectionObserver | null = null

function observe(margin: number) {
    observer?.disconnect()
    observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue
            waiting.get(entry.target)?.()
            forget(entry.target)
        }
        // scrollMargin does the same inside sideways rows; older browsers ignore it.
    }, { rootMargin: `${margin}px`, scrollMargin: `${margin}px` } as IntersectionObserverInit)
    for (const element of waiting.keys()) observer.observe(element)
}

function forget(element: Element) {
    waiting.delete(element)
    observer?.unobserve(element)
}

/** False until `element` has come on (or, while scrolling, near) the screen, then true for good. */
export function useNearScreen(element: Ref<HTMLElement | null>): Ref<boolean> {
    const near = ref(false)

    onMounted(() => {
        if (!element.value) return
        if (!observer) {
            observe(window.scrollY > 0 ? WHILE_SCROLLING : BEFORE_SCROLLING)
            window.addEventListener('scroll', () => observe(WHILE_SCROLLING), { once: true, passive: true, capture: true })
        }
        waiting.set(element.value, () => { near.value = true })
        observer!.observe(element.value)
    })
    onBeforeUnmount(() => {
        if (element.value) forget(element.value)
    })

    return near
}
