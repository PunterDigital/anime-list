<?php

namespace App\Support;

use App\Models\User;
use Laravel\Sanctum\NewAccessToken;

/**
 * Every API token is made here (card 7145), so each has abilities and an end. Tokens from before
 * that have the ability `*` and no end date, and keep both.
 */
class NewApiToken
{
    public const READ = 'list:read';

    public const WRITE = 'list:write';

    public const ABILITIES = [self::READ, self::WRITE];

    /** A token that isn't used ends sooner (ApiTokenLifetime). */
    public const MONTHS = 12;

    /** @param  list<string>  $abilities */
    public static function make(User $user, string $name, array $abilities = self::ABILITIES): NewAccessToken
    {
        return $user->createToken(
            $name,
            array_values(array_intersect(self::ABILITIES, $abilities)),
            now()->addMonthsNoOverflow(self::MONTHS),
        );
    }
}
