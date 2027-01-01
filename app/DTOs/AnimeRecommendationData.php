<?php

namespace App\DTOs;

use App\Support\AniListValue;
use Spatie\LaravelData\Data;

class AnimeRecommendationData extends Data
{
    public function __construct(
        public readonly ?int $anilist_recommendation_id,
        public readonly int $recommended_anilist_id,
        public readonly int $rating,
    ) {}

    public static function fromAniList(array $edge): ?self
    {
        $node = $edge['node'] ?? null;
        if (! $node) {
            return null;
        }

        $media = $node['mediaRecommendation'] ?? null;
        $recommended = AniListValue::id($media['id'] ?? null);
        if ($recommended === null || ($media['type'] ?? null) !== 'ANIME') {
            return null;
        }

        return new self(
            anilist_recommendation_id: AniListValue::id($node['id'] ?? null),
            recommended_anilist_id: $recommended,
            rating: AniListValue::int($node['rating'] ?? 0, -2147483648, 2147483647) ?? 0,
        );
    }
}
