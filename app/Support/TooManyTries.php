<?php

namespace App\Support;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a rate limit answers on a page's form (card 6687): back to the form, with the seconds
 * left as its `throttle` error, so the page can say so and keep what was typed. JSON callers
 * (the API, passkeys) keep the plain 429.
 */
class TooManyTries
{
    /**
     * @param  array<string, mixed>  $headers  the limiter's own headers
     */
    public static function response(Request $request, array $headers): Response
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, $headers);
        }

        return back()
            ->withErrors(['throttle' => self::message((int) ($headers['Retry-After'] ?? 60))])
            ->withHeaders($headers);
    }

    public static function message(int $seconds): string
    {
        $wait = $seconds > 90 ? ceil($seconds / 60).' minutes' : max(1, $seconds).' seconds';

        return "Too many tries. Please wait {$wait} and try again.";
    }
}
