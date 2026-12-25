<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\FeatureFlagService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Server\Registrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Card 7046, the `mcp` flag. An app looks the server up and registers before anyone has signed
 * in, so `mcp` lets those through as soon as the flag is on for somebody. `mcp:account` comes
 * after the sign-in and asks for the flag of that person.
 */
class EnsureMcpEnabled
{
    public function __construct(
        private readonly FeatureFlagService $flags,
    ) {}

    public function handle(Request $request, Closure $next, ?string $step = null): Response
    {
        if ($step !== 'account') {
            abort_unless($this->flags->activeForAnyone('mcp'), 404);

            return $next($request);
        }

        $token = $request->user();
        $user = $token === null ? null : User::find($token->getAuthIdentifier());

        if ($user === null || ! $token->tokenCan(Registrar::OAUTH_SCOPE) || ! $this->flags->active('mcp', $user)) {
            return response()->json(['message' => 'AniTrack for AI apps is not enabled for this account.'], 403);
        }

        // From here on it's the account itself, not Passport's view of it (App\Models\McpUser).
        Auth::guard('mcp')->setUser($user);

        return $next($request);
    }
}
