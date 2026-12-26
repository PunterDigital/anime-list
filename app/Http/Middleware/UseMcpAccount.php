<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server\Registrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Behind the sign-in of /mcp (card 7046): the token must be one for AI apps, and from here on
 * the request is the account itself, not Passport's view of it (App\Models\McpUser).
 */
class UseMcpAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user();
        $user = $token === null ? null : User::find($token->getAuthIdentifier());

        if ($user === null || ! $token->tokenCan(Registrar::OAUTH_SCOPE)) {
            return response()->json(['message' => 'This sign-in is not for AniTrack for AI apps.'], 403);
        }

        Auth::guard('mcp')->setUser($user);

        return $next($request);
    }
}
