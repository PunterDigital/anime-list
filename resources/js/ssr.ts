/// <reference types="node" />
import { createSSRApp, h, type DefineComponent } from 'vue'
import { createInertiaApp, Link, Head } from '@inertiajs/vue3'
import createServer from '@inertiajs/vue3/server'
import { renderToString } from 'vue/server-renderer'
import { ZiggyVue } from 'ziggy-js'
import { createToast } from '@/composables/useToast'

createServer(({ props: { ziggy: routes, ...pageProps }, ...rest }) => {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const ziggy = routes as any
    // The route list is for this server only: the browser has it from @routes. Taken out here,
    // it doesn't go into the page data a second time (card 6406).
    const page = { ...rest, props: pageProps } as typeof rest & { props: typeof pageProps }
    // Inertia 3 awaits renderToString and builds the #app markup as a string, so the
    // Inertia 2 workaround for "[object Promise]" (#3408, vuejs/core#15769) is gone.
    return createInertiaApp({
        page,
        render: renderToString,
        title: (title) => title ? `${title} — AniTrack` : 'AniTrack',
        resolve: (name) => {
            const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue', { eager: true })
            const page = pages[`./Pages/${name}.vue`]
            if (!page) return pages['./Pages/ErrorPage.vue']!
            return page
        },
        setup({ App, props, plugin }) {
            const app = createSSRApp({ render: () => h(App, props) })

            app.use(plugin)
            // Make Ziggy config available globally for SSR so route() works
            // (in the browser, @routes Blade directive sets window.Ziggy)
            // eslint-disable-next-line @typescript-eslint/no-explicit-any
            ;(globalThis as any).Ziggy = ziggy

            app.use(ZiggyVue, {
                ...ziggy,
                location: ziggy?.location ? new URL(ziggy.location) : undefined,
                // eslint-disable-next-line @typescript-eslint/no-explicit-any
            } as any)

            // Expose route() globally for <script setup> blocks
            // (in the browser, @routes Blade directive sets window.route)
            // eslint-disable-next-line @typescript-eslint/no-explicit-any
            ;(globalThis as any).route = app.config.globalProperties.route
            app.use(createToast())

            // Inertia's own names for these globals.
            // eslint-disable-next-line vue/multi-word-component-names, vue/no-reserved-component-names
            app.component('Link', Link)
            // eslint-disable-next-line vue/multi-word-component-names, vue/no-reserved-component-names
            app.component('Head', Head)

            return app
        },
    })
},
{
    // E2E runs its own SSR server next to a dev one; production uses the default.
    port: Number(process.env.INERTIA_SSR_PORT) || 13714,
    // Card 5717: only Laravel on this machine talks to it (config/inertia.php's
    // url is 127.0.0.1); Inertia's default host is 0.0.0.0.
    host: '127.0.0.1',
    // One worker per CPU, so a burst of crawler hits doesn't queue behind a
    // single Node thread. INERTIA_SSR_CLUSTER=false turns it off.
    cluster: process.env.INERTIA_SSR_CLUSTER !== 'false',
})
