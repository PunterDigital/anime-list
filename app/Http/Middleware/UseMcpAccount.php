<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ConnectedApps;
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
    /** On the request: false for a read-only connection (card 7145). */
    public const CAN_CHANGE = 'mcp.can-change';

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user();
        $user = $token === null ? null : User::find($token->getAuthIdentifier());

        $canChange = $token?->tokenCan(Registrar::OAUTH_SCOPE) ?? false;

        if ($user === null || ! ($canChange || $token->tokenCan(ConnectedApps::READ_SCOPE))) {
            return response()->json(['message' => 'This sign-in is not for AniTrack for AI apps.'], 403);
        }

        Auth::guard('mcp')->setUser($user);
        $request->attributes->set(self::CAN_CHANGE, $canChange);

        return $next($request);
    }
}
