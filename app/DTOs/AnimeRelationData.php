<?php

namespace App\DTOs;

use App\Support\AniListValue;
use Spatie\LaravelData\Data;

class AnimeRelationData extends Data
{
    public function __construct(
        public readonly int $related_anilist_id,
        public readonly string $relation_type,
    ) {}

    public static function fromAniList(array $edge): ?self
    {
        $related = AniListValue::id($edge['node']['id'] ?? null);
        $type = AniListValue::word($edge['relationType'] ?? null, 30);

        return $related === null || $type === null ? null : new self(
            related_anilist_id: $related,
            relation_type: $type,
        );
    }
}
