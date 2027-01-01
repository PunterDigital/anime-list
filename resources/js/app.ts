import { createSSRApp, h, type DefineComponent } from 'vue'
import { createInertiaApp, Link, Head, router } from '@inertiajs/vue3'
import { route, ZiggyVue } from 'ziggy-js'
import { createToast } from '@/composables/useToast'
import { loadGoogleTag } from '@/lib/googleTag'
import { keepStyles } from '@/lib/keepStyles'
import '../css/app.css'

// For <script setup> blocks. @routes prints the route list only (config/ziggy.php).
window.route = route

const toast = createToast()

// A page or part of one that can't be fetched left the old page up without a word (card 6667).
router.on('networkError', () => {
    toast.store.add({
        key: 'network',
        severity: 'error',
        summary: "Couldn't load the page",
        detail: 'Check your connection and try again.',
        life: 6000,
    })
    // Handled: no uncaught error in the console.
    return false
})

// iOS shows a button's pressed look (app.css) only on pages that listen for touches.
document.addEventListener('touchstart', () => {}, { passive: true })

// Pages with passwords or tokens have no outside scripts, so the server turns a visit between
// the two kinds of page into a full page load (card 7164, App\Support\OutsideScripts).
const outsideScripts: Record<string, string> = document.querySelector('meta[name="outside-scripts"]') ? { 'X-Outside-Scripts': '1' } : {}

router.on('httpException', ({ detail: { response } }) => {
    const address = response.headers['x-full-load']
    if (!address) return
    window.location.assign(address)
    return false
})

createInertiaApp({
    defaults: {
        visitOptions: (_href, options) => ({ headers: { ...options.headers, ...outsideScripts } }),
    },
    title: (title) => title ? `${title} — AniTrack` : 'AniTrack',
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue')
        const page = pages[`./Pages/${name}.vue`]
        if (!page) throw new Error(`Page not found: ${name}`)
        return page()
    },
    setup({ el, App, props, plugin }) {
        const app = createSSRApp({ render: () => h(App, props) })

        app.use(plugin)
        app.use(ZiggyVue)
        app.use(toast)

        // Inertia's own names for these globals.
        // eslint-disable-next-line vue/multi-word-component-names, vue/no-reserved-component-names
        app.component('Link', Link)
        // eslint-disable-next-line vue/multi-word-component-names, vue/no-reserved-component-names
        app.component('Head', Head)

        app.mount(el)
        // "The page can be used" for scripts/measure-3g.mjs (card 6402).
        performance.mark('anitrack:ready')
        loadGoogleTag()
        keepStyles()
    },
})
