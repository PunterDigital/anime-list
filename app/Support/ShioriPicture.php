<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Which picture of Shiori, AniTrack's mascot, goes with a date or an anime season (card 7082).
 * The names are files in public/shiori: `<name>-640.webp` for phones, `<name>-1280.webp` for wider screens.
 */
class ShioriPicture
{
    public const EVERYDAY = 'everyday';

    /** First and last day (month and day, both included). The first match wins: holidays come before seasons. */
    private const DAYS = [
        ['1227', '1231', 'new-year'],
        ['0101', '0107', 'new-year'],
        ['0208', '0214', 'valentines'],
        ['1017', '1031', 'halloween'],
        ['1201', '1226', 'christmas'],
        ['0301', '0531', 'spring'],
        ['0601', '0831', 'summer'],
        ['0901', '1130', 'autumn'],
    ];

    /** The snowy shrine is the only winter picture that isn't tied to Christmas. */
    private const SEASONS = [
        'WINTER' => 'new-year',
        'SPRING' => 'spring',
        'SUMMER' => 'summer',
        'FALL' => 'autumn',
    ];

    public static function forDate(CarbonInterface $date): string
    {
        $day = $date->format('md');

        foreach (self::DAYS as [$first, $last, $name]) {
            if ($day >= $first && $day <= $last) {
                return $name;
            }
        }

        return self::EVERYDAY;
    }

    public static function forSeason(string $season): string
    {
        return self::SEASONS[$season] ?? self::EVERYDAY;
    }
}
