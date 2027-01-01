<?php

namespace App\Http\Middleware;

use App\Support\OutsideScripts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns an Inertia visit into a full page load where the new page can't share the document of
 * the old one: its outside scripts (OutsideScripts) or its content security policy differ.
 */
class OwnDocument
{
    /** app.ts loads this address. Inertia's own way is a 409, which browsers log as an error. */
    public const HEADER = 'X-Full-Load';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || ! $request->header('X-Inertia') || $request->header('X-Inertia-Partial-Component')) {
            return $next($request);
        }

        // These send people on to another site, which the policy of no other page allows.
        if ($request->routeIs(...SecurityHeaders::SENDS_PEOPLE_ON)) {
            return $this->load($request);
        }

        $response = $next($request);

        if (OutsideScripts::inUse()
            && $response->isOk()
            && preg_match('/^\{"component":"([^"]+)"/', (string) $response->getContent(), $match)
            && OutsideScripts::allowedOn(str_replace('\/', '/', $match[1])) !== OutsideScripts::inDocumentOf($request)
        ) {
            return $this->load($request);
        }

        return $response;
    }

    private function load(Request $request): Response
    {
        // The page that loads next shows the messages.
        $request->session()->reflash();

        // Not empty: Inertia turns an empty answer into a redirect back.
        return response('Loading the page.', headers: [self::HEADER => $request->fullUrl(), 'Cache-Control' => 'no-store, private']);
    }
}
