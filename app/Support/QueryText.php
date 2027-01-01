<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * A word from the address, as text (card 7112). `?q[]=x` makes an array of it, which a page
 * treats like nothing typed.
 */
final class QueryText
{
    /** Longer than any title, name or filter. */
    public const MAX_LENGTH = 200;

    public static function from(Request $request, string $key, string $default = ''): string
    {
        $value = $request->query($key, $default);

        return is_string($value) ? trim(mb_substr($value, 0, self::MAX_LENGTH)) : $default;
    }
}
