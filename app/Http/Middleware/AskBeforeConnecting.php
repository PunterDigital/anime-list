<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\Exceptions\OAuthServerException;
use League\OAuth2\Server\Exception\OAuthServerException as LeagueException;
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
            // Passport reads it from the body when there is one.
            $request->merge(['prompt' => 'consent']);

            // The server's metadata names S256 only, but the library also takes "plain" (card 7147).
            if ($request->query->has('code_challenge') && $request->query->get('code_challenge_method') !== 'S256') {
                throw new OAuthServerException(LeagueException::invalidRequest('code_challenge_method', 'Use S256.'));
            }
        }

        return $next($request);
    }
}
