<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The names this site answers to (card 7158): links in pages, feeds and the sitemap are built from
 * the address of the request, and some of those are cached. Anything else gets a 400.
 */
class SiteHosts
{
    /** Always allowed, so that a wrong APP_URL can't take the live site down. */
    private const LIVE = 'anitrack.app';

    /** The server's own check (`health` in bootstrap/app.php). It may ask by address, and has no links. */
    private const HEALTH_CHECK = '/up';

    /** @return list<string> patterns for the TrustHosts middleware; none means every name */
    public static function patterns(Request $request): array
    {
        if ($request->getPathInfo() === self::HEALTH_CHECK) {
            return [];
        }

        $configured = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $names = array_unique(array_filter([self::LIVE, preg_replace('/^www\./', '', $configured)]));
        $patterns = array_values(array_map(fn (string $name) => '^(www\.)?'.preg_quote($name).'$', $names));

        // Passkeys need `localhost`, and the E2E server is 127.0.0.1.
        if (! app()->isProduction()) {
            $patterns[] = '^(localhost|127\.0\.0\.1|\[::1\])$';
        }

        return $patterns;
    }
}
