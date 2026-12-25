/** Pages that a visitor doesn't need to come back to after signing in. */
const SIGN_IN_PAGES = ['/login', '/register', '/forgot-password', '/reset-password']

/**
 * The query for a login or sign-up link that brings the visitor back to the page they are on
 * (card 6688). Between the sign-in pages themselves, the place to go back to is passed on.
 * The server decides what it accepts (App\Support\RedirectPath): only paths on this site.
 */
export function signInQuery(url: string, component?: string): { redirect?: string } {
    const [path = '/', query = ''] = url.split('#')[0]!.split('?')

    if (SIGN_IN_PAGES.some((page) => path === page || path.startsWith(`${page}/`))) {
        const redirect = new URLSearchParams(query).get('redirect')
        return redirect ? { redirect } : {}
    }

    return path === '/' || component === 'ErrorPage' ? {} : { redirect: query ? `${path}?${query}` : path }
}
