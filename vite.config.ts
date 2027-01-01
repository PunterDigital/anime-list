import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import { resolve } from 'path'

// Helpers of a few hundred bytes that several pages share. Each used to be a file of its own, and
// the public pages have a limit on the number of files (tests/e2e/size-limits.json). The button is
// on every page, covers and scores are on most, and the plugin's own helper has 84 bytes. One
// group: a second one gave Vue a file too.
const SMALL_SHARED = /[\\/]resources[\\/]js[\\/](lib[\\/](lazyPart|labels|mutation|emptyImage)\.ts|composables[\\/](useDebounce|useNearScreen)\.ts|types[\\/](index|list)\.ts|Components[\\/](ui[\\/]AppButton|CoverImage|ScoreBadge|PageHeader)\.vue)|plugin-vue:export-helper/

export default defineConfig({
    environments: {
        client: {
            build: {
                rolldownOptions: {
                    output: {
                        codeSplitting: {
                            // Only the helpers: their imports (Vue) stay in app.js.
                            includeDependenciesRecursively: false,
                            groups: [{ name: 'shared', test: SMALL_SHARED }],
                        },
                    },
                },
            },
        },
    },
    plugins: [
        laravel({
            input: 'resources/js/app.ts',
            ssr: 'resources/js/ssr.ts',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': resolve(import.meta.dirname, 'resources/js'),
            'ziggy-js': resolve(import.meta.dirname, 'vendor/tightenco/ziggy'),
        },
    },
    optimizeDeps: {
        include: [
            'vue',
            '@inertiajs/vue3',
            'ziggy-js',
        ],
    },
    server: {
        // Only this machine. In Docker the port is published on 127.0.0.1, and Vite has to listen
        // on the container's own address for that (docker-compose.yml).
        host: process.env.VITE_HOST ?? 'localhost',
        hmr: {
            host: 'localhost',
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
})
