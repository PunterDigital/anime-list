<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The one-time code that the Chrome extension swaps for an API token (card 7098). It lasts a
 * minute, works once, and only for the browser that asked: that one has the verifier behind the
 * challenge (PKCE, S256).
 */
class ExtensionSignIn
{
    public const SECONDS = 60;

    /** An S256 challenge: 32 bytes in base64url. */
    public const CHALLENGE = '/^[A-Za-z0-9_-]{43}$/D';

    /** Chrome catches this address itself, in the extension that it belongs to. */
    public static function isOurs(string $redirectUri): bool
    {
        return in_array($redirectUri, array_map(
            fn (string $id): string => "https://{$id}.chromiumapp.org/",
            array_values(config('extension.ids')),
        ), true);
    }

    public static function issue(User $user, string $redirectUri, string $challenge): string
    {
        $code = Str::random(64);

        Cache::put(self::key($code), [
            'user_id' => $user->id,
            'redirect_uri' => $redirectUri,
            'challenge' => $challenge,
        ], self::SECONDS);

        return $code;
    }

    /** The account behind the code. Any try uses the code up, a wrong one too. */
    public static function redeem(string $code, string $redirectUri, string $verifier): ?User
    {
        $key = self::key($code);
        $grant = Cache::get($key);

        // add() succeeds once, so two requests at the same time can't both have it.
        if (! is_array($grant) || ! Cache::add("{$key}:used", true, self::SECONDS * 2)) {
            return null;
        }
        Cache::forget($key);

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return hash_equals($grant['challenge'], $challenge) && hash_equals($grant['redirect_uri'], $redirectUri)
            ? User::find($grant['user_id'])
            : null;
    }

    private static function key(string $code): string
    {
        return 'extension-sign-in:'.hash('sha256', $code);
    }
}
