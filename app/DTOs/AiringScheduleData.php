<?php

namespace App\DTOs;

use App\Support\AniListValue;
use Carbon\Carbon;
use Spatie\LaravelData\Data;

class AiringScheduleData extends Data
{
    public function __construct(
        public readonly int $anilist_airing_id,
        public readonly int $episode,
        public readonly Carbon $airs_at,
        public readonly ?int $time_until_airing,
    ) {}

    /** Null when it has no id, no time or no possible episode number (card 7127). */
    public static function fromAniList(array $node): ?self
    {
        $id = AniListValue::id($node['id'] ?? null);
        $episode = AniListValue::int($node['episode'] ?? null, 1, 65535);
        $airsAt = AniListValue::time($node['airingAt'] ?? null);

        if ($id === null || $episode === null || $airsAt === null) {
            return null;
        }

        return new self(
            anilist_airing_id: $id,
            episode: $episode,
            airs_at: $airsAt,
            time_until_airing: AniListValue::int($node['timeUntilAiring'] ?? null, -2147483648, 2147483647),
        );
    }
}
