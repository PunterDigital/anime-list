<?php

namespace App\DTOs;

use App\Support\AirDates;
use App\Support\AniListValue;
use Carbon\Carbon;
use InvalidArgumentException;
use Spatie\LaravelData\Data;

class AnimeData extends Data
{
    public function __construct(
        public readonly int $anilist_id,
        public readonly ?int $mal_id,
        public readonly string $title_romaji,
        public readonly ?string $title_english,
        public readonly ?string $title_native,
        public readonly ?array $title_synonyms,
        public readonly ?string $format,
        public readonly ?string $status,
        public readonly ?string $season,
        public readonly ?int $season_year,
        public readonly ?string $source,
        public readonly ?int $episodes,
        public readonly ?int $duration,
        public readonly bool $episode_count_unknown,
        public readonly ?Carbon $aired_from,
        public readonly ?Carbon $aired_to,
        /** How much of each date AniList knows (App\Support\AirDates); the rest is filled up with 1. */
        public readonly ?string $aired_from_precision,
        public readonly ?string $aired_to_precision,
        public readonly ?string $synopsis,
        public readonly ?string $cover_image_large,
        public readonly ?string $cover_image_medium,
        public readonly ?string $cover_image_color,
        public readonly ?string $banner_image,
        public readonly ?string $trailer_url,
        public readonly ?int $average_score,
        public readonly ?int $mean_score,
        public readonly ?int $popularity,
        public readonly ?int $trending,
        public readonly ?int $favourites,
        /** Null when AniList didn't say. */
        public readonly ?bool $is_adult,
        public readonly ?Carbon $anilist_updated_at,
        /** @var GenreData[] */
        public readonly array $genres,
        /** @var StudioEdgeData[] */
        public readonly array $studios,
        /** @var AnimeRelationData[] */
        public readonly array $relations,
        /** @var ExternalLinkData[] */
        public readonly array $external_links,
        /** @var AiringScheduleData[] */
        public readonly array $airing_schedules,
        /** @var CharacterEdgeData[] */
        public readonly array $characters,
        /** @var EpisodeData[] */
        public readonly array $episodes_data,
        /** @var AnimeRecommendationData[] */
        public readonly array $recommendations,
    ) {}

    /**
     * Every value is checked against its column (card 7127): what doesn't fit is cut or left out.
     *
     * @throws InvalidArgumentException when it has no id, the one thing a title can't do without
     */
    public static function fromAniList(array $media): self
    {
        $id = AniListValue::id($media['id'] ?? null)
            ?? throw new InvalidArgumentException('An AniList title without an id');

        $titles = is_array($media['title'] ?? null) ? $media['title'] : [];
        $romaji = AniListValue::text($titles['romaji'] ?? null);
        $english = AniListValue::text($titles['english'] ?? null);
        $native = AniListValue::text($titles['native'] ?? null);

        $status = AniListValue::word($media['status'] ?? null, 20);
        $episodes = AniListValue::int($media['episodes'] ?? null, 0, EpisodeData::MAX_EPISODE_NUMBER);
        $duration = AniListValue::int($media['duration'] ?? null, 0, 65535);
        $startDate = is_array($media['startDate'] ?? null) ? $media['startDate'] : null;
        $endDate = is_array($media['endDate'] ?? null) ? $media['endDate'] : null;

        return new self(
            anilist_id: $id,
            mal_id: AniListValue::id($media['idMal'] ?? null),
            title_romaji: $romaji ?? $english ?? $native ?? "Unknown Title [AniList #{$id}]",
            title_english: $english,
            title_native: $native,
            title_synonyms: is_array($media['synonyms'] ?? null)
                ? array_slice(array_values(array_filter(array_map(AniListValue::text(...), $media['synonyms']), is_string(...))), 0, 50)
                : null,
            format: AniListValue::word($media['format'] ?? null, 20),
            status: $status,
            season: AniListValue::word($media['season'] ?? null, 10),
            season_year: AniListValue::int($media['seasonYear'] ?? null, 1000, 9999),
            source: AniListValue::word($media['source'] ?? null, 30),
            episodes: $episodes,
            duration: $duration,
            episode_count_unknown: $episodes === null && $status === 'RELEASING',
            aired_from: AirDates::firstDay($startDate),
            aired_to: AirDates::firstDay($endDate),
            aired_from_precision: AirDates::precisionOf($startDate),
            aired_to_precision: AirDates::precisionOf($endDate),
            synopsis: AniListValue::text($media['description'] ?? null, 16000),
            cover_image_large: AniListValue::url($media['coverImage']['large'] ?? null),
            cover_image_medium: AniListValue::url($media['coverImage']['medium'] ?? null),
            cover_image_color: AniListValue::text($media['coverImage']['color'] ?? null, 7),
            banner_image: AniListValue::url($media['bannerImage'] ?? null),
            trailer_url: AniListValue::url(self::buildTrailerUrl($media['trailer'] ?? null)),
            average_score: AniListValue::int($media['averageScore'] ?? null, 0, 100),
            mean_score: AniListValue::int($media['meanScore'] ?? null, 0, 100),
            popularity: AniListValue::int($media['popularity'] ?? null),
            trending: AniListValue::int($media['trending'] ?? null),
            favourites: AniListValue::int($media['favourites'] ?? null),
            is_adult: is_bool($media['isAdult'] ?? null) ? $media['isAdult'] : null,
            anilist_updated_at: AniListValue::time($media['updatedAt'] ?? null),
            genres: array_values(array_map(
                fn (string $genre) => GenreData::fromAniList(AniListValue::text($genre)),
                array_filter(is_array($media['genres'] ?? null) ? $media['genres'] : [], is_string(...)),
            )),
            studios: self::each($media['studios']['edges'] ?? [], StudioEdgeData::fromAniList(...)),
            relations: self::each(
                $media['relations']['edges'] ?? [],
                fn (array $edge) => ($edge['node']['type'] ?? null) === 'ANIME' ? AnimeRelationData::fromAniList($edge) : null,
            ),
            external_links: self::each($media['externalLinks'] ?? [], ExternalLinkData::fromAniList(...)),
            airing_schedules: self::each([$media['nextAiringEpisode'] ?? null], AiringScheduleData::fromAniList(...)),
            characters: self::each($media['characters']['edges'] ?? [], CharacterEdgeData::fromAniList(...)),
            episodes_data: EpisodeData::mergeFromAniList(
                streaming: AniListValue::rows($media['streamingEpisodes'] ?? []),
                schedule: AniListValue::rows($media['airingSchedule']['nodes'] ?? []),
                totalEpisodes: $episodes,
                defaultDuration: $duration,
            ),
            recommendations: self::each($media['recommendations']['edges'] ?? [], AnimeRecommendationData::fromAniList(...)),
        );
    }

    /**
     * One object per entry, without the entries that can't be used.
     *
     * @template T of object
     *
     * @param  callable(array<string, mixed>): ?T  $make
     * @return list<T>
     */
    private static function each(mixed $entries, callable $make): array
    {
        return array_values(array_filter(array_map($make, AniListValue::rows($entries))));
    }

    private static function buildTrailerUrl(mixed $trailer): ?string
    {
        if (! is_array($trailer) || ! is_string($trailer['id'] ?? null) || ! is_string($trailer['site'] ?? null)) {
            return null;
        }

        return match ($trailer['site']) {
            'youtube' => "https://www.youtube.com/watch?v={$trailer['id']}",
            'dailymotion' => "https://www.dailymotion.com/video/{$trailer['id']}",
            default => null,
        };
    }
}
