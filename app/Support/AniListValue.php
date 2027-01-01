<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Values from AniList, checked before they are stored (card 7127). What can't be stored becomes
 * null, so one odd value costs that value and not the title, or the page of 50 it came in.
 */
final class AniListValue
{
    /** What an unsigned INT column holds. */
    public const MAX_INT = 4294967295;

    /** The last second a TIMESTAMP column holds. */
    private const MAX_TIMESTAMP = 2147483647;

    /** Text, cut to the length of its column. */
    public static function text(mixed $value, int $max = 255): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return mb_substr(mb_scrub($value, 'UTF-8'), 0, $max, 'UTF-8');
    }

    /**
     * An http(s) address. It ends up in links, so nothing else will do (card 7156), and one that is
     * too long is left out: half of one leads nowhere.
     */
    public static function url(mixed $value, int $max = 255): ?string
    {
        return is_string($value) && mb_strlen($value) <= $max && preg_match('~^https?://~i', $value) === 1
            ? self::text($value, $max)
            : null;
    }

    /** A colour as #rrggbb. It ends up in styles (card 7156). */
    public static function color(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) === 1 ? $value : null;
    }

    /** A name from AniList's lists (format, status, season): "TV_SHORT". */
    public static function word(mixed $value, int $max): ?string
    {
        return is_string($value) && strlen($value) <= $max && preg_match('/^[A-Z0-9_]+$/', $value) === 1 ? $value : null;
    }

    public static function int(mixed $value, int $min = 0, int $max = self::MAX_INT): ?int
    {
        $number = is_int($value) ? $value : filter_var($value, FILTER_VALIDATE_INT);

        return is_int($number) && $number >= $min && $number <= $max ? $number : null;
    }

    /** An AniList id. Nothing can be stored without one. */
    public static function id(mixed $value): ?int
    {
        return self::int($value, 1, PHP_INT_MAX);
    }

    public static function time(mixed $value): ?Carbon
    {
        $timestamp = self::int($value, 1, self::MAX_TIMESTAMP);

        return $timestamp === null ? null : Carbon::createFromTimestamp($timestamp);
    }

    /**
     * The entries of a list that are lists themselves.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
