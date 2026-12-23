import { createSSRApp, h, type DefineComponent } from 'vue'
import { createInertiaApp, Link, Head } from '@inertiajs/vue3'
import { route, ZiggyVue } from 'ziggy-js'
import { createToast } from '@/composables/useToast'
import { loadGoogleTag } from '@/lib/googleTag'
import { keepStyles } from '@/lib/keepStyles'
import '../css/app.css'

// For <script setup> blocks. @routes prints the route list only (config/ziggy.php).
window.route = route

createInertiaApp({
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
        app.use(createToast())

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
