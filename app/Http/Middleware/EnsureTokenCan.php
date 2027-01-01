<?php

namespace App\Http\Middleware;

use App\Support\NewApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What an API token may do with the list and the playlists (card 7145): looking needs `list:read`,
 * anything else `list:write`, unless the route names the ability.
 */
class EnsureTokenCan
{
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $ability ??= $request->isMethodSafe() ? NewApiToken::READ : NewApiToken::WRITE;

        if (! $request->user()?->tokenCan($ability)) {
            return response()->json(['message' => "This token can't do that: it needs the ability {$ability}."], 403);
        }

        return $next($request);
    }
}
