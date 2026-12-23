import { devices, expect, test } from '@playwright/test';
import { readFileSync, writeFileSync } from 'node:fs';
import { basename, join } from 'node:path';
import { brotliCompressSync, constants } from 'node:zlib';

// Card 6408: the public entry pages stay light. Every page in size-limits.json has a limit
// for its compressed HTML, CSS and JS and for its number of JS files. A page over a limit
// fails this required check. Sizes only: CI timings vary too much to block a merge.
//
// To change a limit, edit size-limits.json, or measure every page again and write new
// limits (needs `npm run build` first):
//
//   UPDATE_SIZE_LIMITS=1 npx playwright test --project=ssr size-limits
//
// The pages show the E2E data, so the HTML numbers are lower than on the live site.
test.use({ ...devices['Pixel 7'] });

type Sizes = { html: number; css: number; js: number; jsFiles: number };
type Entry = { limits: Sizes; files: Record<string, number> };

const LIMITS_FILE = join('tests', 'e2e', 'size-limits.json');
const update = Boolean(process.env.UPDATE_SIZE_LIMITS);
const pages: Record<string, Entry> = JSON.parse(readFileSync(LIMITS_FILE, 'utf8'));

// About what Cloudflare sends; `artisan serve` doesn't compress.
const compressed = (data: string | Buffer) => brotliCompressSync(data, {
    params: { [constants.BROTLI_PARAM_QUALITY]: 4 },
}).length;
// app-Dk3_x9aB.js -> app.js: the hash changes with every edit.
const withoutHash = (file: string) => file.replace(/-[\w-]{8}(\.\w+)$/, '$1');

for (const [path, entry] of Object.entries(pages)) {
    test(`${path} stays within its size limits`, async ({ page }) => {
        const downloads = new Set<string>();
        page.on('request', (request) => {
            const { pathname } = new URL(request.url());
            if (/^\/build\/.*\.(js|css)$/.test(pathname)) downloads.add(basename(pathname));
        });

        const response = await page.goto(path);
        expect(response!.status()).toBe(200);
        // On a first visit the CSS is inside the HTML (card 6510): it still counts as CSS.
        let inlineCss = '';
        const html = (await response!.text()).replace(/<style data-file="[^"]*\/([^"/]+)">[\s\S]*?<\/style>/, (_, file) => {
            inlineCss = file;
            return '';
        });
        expect(inlineCss, 'the CSS is in the HTML').toMatch(/^app-.*\.css$/);
        expect(html, 'the page is server-rendered').toContain('data-server-rendered="true"');
        await page.waitForFunction(() => performance.getEntriesByName('anitrack:ready').length > 0);
        await page.waitForLoadState('networkidle');

        const files: Record<string, number> = {};
        const sizes: Sizes = { html: compressed(html), css: 0, js: 0, jsFiles: 0 };
        for (const file of [...downloads].sort()) {
            const size = compressed(readFileSync(join('public', 'build', 'assets', file)));
            const name = withoutHash(file);
            files[name] = (files[name] ?? 0) + size;
            if (file.endsWith('.css')) {
                sizes.css += size;
            } else {
                sizes.js += size;
                sizes.jsFiles++;
            }
        }
        expect(sizes.jsFiles, 'the page loads JS').toBeGreaterThan(0);

        if (update) {
            // 5% room. The HTML gets 1,000 bytes: what the E2E data shows depends on the date.
            const round = (size: number) => Math.ceil(size / 100) * 100;
            const all = JSON.parse(readFileSync(LIMITS_FILE, 'utf8'));
            all[path] = {
                limits: { html: round(sizes.html + 1000), css: round(sizes.css * 1.05), js: round(sizes.js * 1.05), jsFiles: sizes.jsFiles + 1 },
                files,
            };
            writeFileSync(LIMITS_FILE, JSON.stringify(all, null, 4) + '\n');
            return;
        }

        const over = (Object.keys(entry.limits) as (keyof Sizes)[]).filter((kind) => sizes[kind] > entry.limits[kind]);
        const grown = Object.entries(files)
            .map(([name, size]) => ({ name, size, before: entry.files[name] ?? 0 }))
            .filter(({ size, before }) => size - before > 50)
            .sort((a, b) => (b.size - b.before) - (a.size - a.before));
        const message = [
            `${path} is over its size limit (compressed bytes, tests/e2e/size-limits.json):`,
            ...over.map((kind) => `  ${kind}: ${sizes[kind]}, limit ${entry.limits[kind]}`),
            'Files that grew or are new since the limits were set:',
            ...(grown.length
                ? grown.map(({ name, size, before }) => `  ${name}: ${before ? `${before} -> ${size}` : `new, ${size}`}`)
                : ['  none (the HTML itself grew)']),
        ].join('\n');
        expect(over, message).toEqual([]);
    });
}
