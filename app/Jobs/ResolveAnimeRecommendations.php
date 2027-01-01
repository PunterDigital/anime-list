<?php

namespace App\Jobs;

use App\Models\Recommendation;
use App\Support\AniListValue;

class ResolveAnimeRecommendations extends ResolvePendingLinks
{
    protected function kind(): string
    {
        return 'recommendations';
    }

    protected function row(array $link, int $fromId, int $toId): ?array
    {
        return [
            'anime_id' => $fromId,
            'recommended_anime_id' => $toId,
            'source' => 'anilist',
            'anilist_recommendation_id' => AniListValue::id($link['anilist_recommendation_id'] ?? null),
            'rating' => AniListValue::int($link['rating'] ?? 0, -2147483648, 2147483647) ?? 0,
        ];
    }

    protected function store(array $rows): void
    {
        // The same pair twice in one write: the higher rating counts.
        $unique = [];
        foreach ($rows as $row) {
            $pair = $row['anime_id'].'-'.$row['recommended_anime_id'];
            if (! isset($unique[$pair]) || $row['rating'] > $unique[$pair]['rating']) {
                $unique[$pair] = $row;
            }
        }

        Recommendation::upsert(
            array_values($unique),
            ['anime_id', 'recommended_anime_id', 'source'],
            ['anilist_recommendation_id', 'rating', 'updated_at'],
        );
    }
}
