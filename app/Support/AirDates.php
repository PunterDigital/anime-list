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
        [$year, $month, $day] = self::parts($date);

        return match (true) {
            $year === null => null,
            $month === null => self::YEAR,
            $day === null => self::MONTH,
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
        [$year, $month, $day] = self::parts($date);

        return $year === null ? null : Carbon::create($year, $month ?? 1, $day ?? 1);
    }

    /**
     * The parts that make a real date (card 7127). February 30th is some day in February.
     *
     * @param  array<string, mixed>|null  $date
     * @return array{?int, ?int, ?int} year, month, day
     */
    private static function parts(?array $date): array
    {
        $year = AniListValue::int($date['year'] ?? null, 1000, 9999);
        $month = $year === null ? null : AniListValue::int($date['month'] ?? null, 1, 12);
        $day = $month === null ? null : AniListValue::int($date['day'] ?? null, 1, 31);

        return [$year, $month, $day !== null && checkdate($month, $day, $year) ? $day : null];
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
