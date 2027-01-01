<?php

namespace App\Http\Middleware;

use App\Support\EmailProof;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For what adds a way into an account (card 7150): passkeys, API tokens, the Chrome extension and
 * AI apps. Only stops a sign-up made with the flag on that hasn't opened its link; guests go on,
 * because the routes that need someone signed in say so themselves.
 */
class EnsureEmailIsVerified
{
    public const MESSAGE = 'Confirm your email address first. The link is in the email we sent you.';

    public function handle(Request $request, Closure $next): Response
    {
        if (! EmailProof::isMissing($request->user())) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return redirect()->guest(route('verification.notice'));
    }
}
