import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import { resolve } from 'node:path';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

// public/manifest.json is the one people get: anitrack.app only. A development build may also
// reach a server on your own machine, or another one over https (card 7170).
function writeManifest(development: boolean) {
    return {
        name: 'write-manifest',
        closeBundle() {
            const out = resolve(import.meta.dirname, 'dist');
            const manifest = JSON.parse(readFileSync(resolve(import.meta.dirname, 'public/manifest.json'), 'utf8'));

            if (development) {
                manifest.host_permissions.push('http://localhost:8000/*', 'http://127.0.0.1:8000/*');
                const policy: string = manifest.content_security_policy.extension_pages;
                manifest.content_security_policy.extension_pages = policy.replace(
                    'connect-src https://anitrack.app',
                    'connect-src https: http://localhost:* http://127.0.0.1:*',
                );
            }

            mkdirSync(out, { recursive: true });
            writeFileSync(resolve(out, 'manifest.json'), JSON.stringify(manifest, null, 4) + '\n');
        },
    };
}

export default defineConfig(({ mode }) => ({
    plugins: [vue(), writeManifest(mode === 'development')],
    resolve: {
        alias: { '@': resolve(import.meta.dirname, 'src') },
    },
    build: {
        outDir: 'dist',
        emptyOutDir: true,
        rollupOptions: {
            input: {
                popup: resolve(import.meta.dirname, 'src/popup/index.html'),
                background: resolve(import.meta.dirname, 'src/background/service-worker.ts'),
            },
            output: {
                entryFileNames: (chunk) =>
                    chunk.name === 'background' ? 'background.js' : 'assets/[name]-[hash].js',
                chunkFileNames: 'assets/[name]-[hash].js',
                assetFileNames: 'assets/[name]-[hash].[ext]',
            },
        },
    },
}));
