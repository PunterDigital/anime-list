<?php

namespace App\Support;

use App\Models\Anime;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * When something airs or aired, no more exact than AniList is (card 6691). It often knows only
 * the month or the year; the date columns hold the first day then, and the precision column
 * says how much of it is real.
 */
final class AirDates
{
    public const DAY = 'day';

    public const MONTH = 'month';

    public const YEAR = 'year';

    /**
     * @param  array{year?: ?int, month?: ?int, day?: ?int}|null  $date  an AniList FuzzyDate
     */
    public static function precisionOf(?array $date): ?string
    {
        return match (true) {
            ! isset($date['year']) => null,
            ! isset($date['month']) => self::YEAR,
            ! isset($date['day']) => self::MONTH,
            default => self::DAY,
        };
    }

    /**
     * The date itself, with 1 for what is missing.
     *
     * @param  array{year?: ?int, month?: ?int, day?: ?int}|null  $date
     */
    public static function firstDay(?array $date): ?Carbon
    {
        return isset($date['year'])
            ? Carbon::create($date['year'], $date['month'] ?? 1, $date['day'] ?? 1)
            : null;
    }

    /**
     * For rows from before the precision was stored: a missing month or day became 1, so any
     * other number is real, and a 1 may not be. Says less rather than something wrong.
     */
    public static function guessPrecision(CarbonInterface $date): string
    {
        return match (true) {
            $date->day !== 1 => self::DAY,
            $date->month !== 1 => self::MONTH,
            default => self::YEAR,
        };
    }

    /**
     * @return array{label: string, text: string}|null
     */
    public static function describe(Anime $anime): ?array
    {
        $from = self::format($anime->aired_from, $anime->aired_from_precision);
        if ($from === null) {
            return null;
        }

        $to = self::format($anime->aired_to, $anime->aired_to_precision);

        return [
            'label' => $anime->status === 'NOT_YET_RELEASED' ? 'Airs' : 'Aired',
            'text' => $to === null || $to === $from ? $from : "{$from} – {$to}",
        ];
    }

    private static function format(?CarbonInterface $date, ?string $precision): ?string
    {
        return $date?->format(match ($precision ?? self::guessPrecision($date)) {
            self::YEAR => 'Y',
            self::MONTH => 'F Y',
            default => 'M j, Y',
        });
    }
}
