<?php

namespace App\Jobs;

use App\Models\AnimeRelation;
use App\Support\AniListValue;

class ResolveAnimeRelations extends ResolvePendingLinks
{
    protected function kind(): string
    {
        return 'relations';
    }

    protected function row(array $link, int $fromId, int $toId): ?array
    {
        $type = AniListValue::word($link['relation_type'] ?? null, 30);

        return $type === null ? null : [
            'anime_id' => $fromId,
            'related_anime_id' => $toId,
            'relation_type' => $type,
        ];
    }

    protected function store(array $rows): void
    {
        AnimeRelation::upsert($rows, ['anime_id', 'related_anime_id', 'relation_type'], ['updated_at']);
    }
}
