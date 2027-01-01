<?php

namespace App\Http\Middleware;

use App\Support\ConnectedApps;
use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\Bridge\Client;
use Laravel\Passport\Bridge\Scope;
use Laravel\Passport\Bridge\User;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Read only" on the page where someone approves an app (card 7145): the app gets less than it
 * asked for. There is no way here to give it more. The request it asked with is in the session,
 * the way Passport put it there (AuthorizationController).
 */
class NarrowAppAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $asked = $request->session()->get('authRequest');

        if ($request->input('access') === 'read' && is_string($asked)) {
            $authRequest = unserialize($asked, ['allowed_classes' => [AuthorizationRequest::class, Client::class, Scope::class, User::class]]);
            abort_unless($authRequest instanceof AuthorizationRequest, 400);

            $authRequest->setScopes([new Scope(ConnectedApps::READ_SCOPE)]);
            $request->session()->put('authRequest', serialize($authRequest));
        }

        return $next($request);
    }
}
