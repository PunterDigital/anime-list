/** How long the page's own images may hold the extras back once it can be used. */
const LONGEST_WAIT = 5_000

/**
 * Run `callback` once the page has loaded and the browser has a quiet moment: for extras
 * that mustn't compete with the text, our code and the first cover for a slow connection
 * (cards 6403, 6407). Call it after the app has mounted. Returns a cancel function.
 */
export function whenPageSettled(callback: () => void): () => void {
    let done = false
    let timer: ReturnType<typeof setTimeout> | undefined
    const run = () => {
        if (done) return
        done = true
        callback()
    }
    const start = () => {
        clearTimeout(timer)
        // Safari has no requestIdleCallback.
        if (typeof window.requestIdleCallback === 'function') window.requestIdleCallback(run, { timeout: 2_000 })
        else setTimeout(run, 200)
    }

    if (document.readyState === 'complete') {
        start()
    } else {
        window.addEventListener('load', start, { once: true })
        timer = setTimeout(start, LONGEST_WAIT)
    }

    return () => {
        done = true
        clearTimeout(timer)
        window.removeEventListener('load', start)
    }
}
