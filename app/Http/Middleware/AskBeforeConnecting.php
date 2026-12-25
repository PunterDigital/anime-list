<?php

namespace App\Http\Middleware;

use App\Services\FeatureFlagService;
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
    public function __construct(
        private readonly FeatureFlagService $flags,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user() !== null && ! $this->flags->active('mcp', $request->user()), 404);

        if ($request->isMethod('GET')) {
            $request->query->set('prompt', 'consent');
        }

        return $next($request);
    }
}
