import type { Page } from '@playwright/test';

/**
 * Changes the page data in the HTML of `path` before the browser gets it, for content the seeder
 * doesn't have or that depends on the day. Not on the SSR server: its HTML is already drawn.
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export async function changeProps(page: Page, path: string, change: (props: any) => void) {
    await page.route((url) => url.pathname === path, async (route) => {
        const response = await route.fetch();
        const body = (await response.text()).replace(
            /(<script[^>]*data-page="app"[^>]*>)([\s\S]*?)(<\/script>)/,
            (_, open: string, json: string, close: string) => {
                const data = JSON.parse(json);
                change(data.props);
                return open + JSON.stringify(data).replace(/</g, '\\u003c') + close;
            },
        );
        await route.fulfill({ response, body });
    });
}
