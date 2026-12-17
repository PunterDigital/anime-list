/** How long covers may hold the tag back once the page can be used. */
const LONGEST_WAIT = 5_000

/**
 * Download Google's tag once the page can be used (card 6403). It weighs more than all of
 * our own JavaScript, and on 3G it used to delay search and buttons by 1.5 s or more.
 *
 * app.blade.php has already queued the consent default and the config on `dataLayer`, in
 * that order, so nothing is lost by the wait; the tag reads the queue when it arrives.
 * Call this after the app has mounted.
 */
export function loadGoogleTag(): void {
    const src = document.querySelector<HTMLMetaElement>('meta[name="google-tag-src"]')?.content
    if (!src) return

    let started = false
    const start = () => {
        if (started) return
        started = true
        const load = () => {
            const script = document.createElement('script')
            script.async = true
            script.src = src
            script.nonce = document.querySelector<HTMLScriptElement>('script[nonce]')?.nonce ?? ''
            document.head.append(script)
        }
        // Safari has no requestIdleCallback.
        if (typeof window.requestIdleCallback === 'function') window.requestIdleCallback(load, { timeout: 2_000 })
        else setTimeout(load, 200)
    }

    if (document.readyState === 'complete') {
        start()
    } else {
        window.addEventListener('load', start, { once: true })
        setTimeout(start, LONGEST_WAIT)
    }
}
