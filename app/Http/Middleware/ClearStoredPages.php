<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Card 6475: on 22 December 2026 a Cloudflare rule told browsers to keep every
 * page for a year. Purging Cloudflare can't reach those copies, so the first
 * response each browser gets clears its cache for this site. A cookie marks it
 * as done, so build files stay cached after that.
 *
 * First in the web group: Inertia's 409 (an old page following a link) must
 * carry it too, and the cookie stays outside EncryptCookies. The stored copies
 * run out on UNTIL; this class can be deleted then.
 */
class ClearStoredPages
{
    public const string COOKIE = 'pages-cleared';

    public const string UNTIL = '2027-12-23';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->cookies->has(self::COOKIE) || now()->gte(self::UNTIL)) {
            return $response;
        }

        $response->headers->set('Clear-Site-Data', '"cache"');
        $response->headers->setCookie(Cookie::create(
            self::COOKIE, '1', now()->addYear(), '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX,
        ));

        return $response;
    }
}
