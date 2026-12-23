import { whenPageSettled } from '@/lib/pageSettled'

/**
 * After a first visit, whose CSS came inside the HTML: put the CSS file in the browser's
 * cache and tell the server so, and the next pages are 16 KB lighter (card 6510,
 * App\Support\PageStyles). Call this after the app has mounted.
 */
export function keepStyles(): void {
    const file = document.querySelector<HTMLStyleElement>('style[data-file]')?.dataset.file
    if (!file) return

    whenPageSettled(async () => {
        try {
            const response = await fetch(file)
            if (!response.ok) return
            await response.blob()
            const secure = location.protocol === 'https:' ? '; Secure' : ''
            document.cookie = `styles=${file.split('/').pop()}; Path=/; Max-Age=31536000; SameSite=Lax${secure}`
        } catch {
            // Offline or cut off: the next page brings its CSS along again.
        }
    })
}
