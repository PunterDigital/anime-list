import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'
import { resolve } from 'path'

// Helpers of a few hundred bytes that several pages share. Each used to be a file of its own, and
// the public pages have a limit on the number of files (tests/e2e/size-limits.json).
const SMALL_SHARED = /[\\/]resources[\\/]js[\\/](lib[\\/](lazyPart|labels|mutation)|composables[\\/](useDebounce|useLibraryTheme)|types[\\/](index|list))\.ts$/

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
    build: {
        rolldownOptions: {
            output: {
                codeSplitting: {
                    // Almost every page with a cover has a score: one request instead of two (card 6719).
                    groups: [{ name: 'CoverImage', test: /Components\/(CoverImage|ScoreBadge)\.vue|useNearScreen|emptyImage/ }],
                },
            },
        },
    },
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
        host: '0.0.0.0',
        hmr: {
            host: 'localhost',
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
})
