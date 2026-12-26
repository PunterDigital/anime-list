<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page where someone approves an app (card 7046). Passport skips it for an app that was
 * approved before, or when the app asks for `prompt=none`; here every connection is asked about,
 * because any app can use another one's public client id.
 */
class AskBeforeConnecting
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET')) {
            $request->query->set('prompt', 'consent');
        }

        return $next($request);
    }
}
