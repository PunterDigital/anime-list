import type { Page } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';

const axe = readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8');

/** What axe finds on the page for these rules, one line a hit. */
export async function hits(page: Page, rules: string[]): Promise<string[]> {
    // evaluate() isn't bound by the page's CSP, a <script> tag would be.
    await page.evaluate(axe);
    return page.evaluate(async (values) => {
        const run = (window as unknown as { axe: { run: (c: unknown, o: unknown) => Promise<{ violations: { id: string, nodes: { html: string, any: { message: string }[] }[] }[] }> } }).axe.run;
        const { violations } = await run(document, { runOnly: { type: 'rule', values }, resultTypes: ['violations'] });
        return violations.flatMap((v) => v.nodes.map((n) => `${v.id}: ${n.html.slice(0, 160)} (${n.any[0]?.message.slice(0, 130)})`));
    }, rules);
}

/** Every public page, each with the flags the seeder switches on. */
export const PUBLIC_PAGES = [
    '/', '/anime', '/anime/airing-e2e-show', '/seasonal', '/top', '/top/popular', '/schedule', '/people', '/people/voice-e2e', '/studios',
    '/login', '/register', '/forgot-password', '/welcome', '/contact', '/about', '/how-it-works', '/alternatives', '/developers', '/terms', '/privacy', '/stats',
    '/blog', '/blog/welcome-to-the-anitrack-blog', '/user/shelf-e2e', '/user/shelf-e2e/list', '/nope',
];
