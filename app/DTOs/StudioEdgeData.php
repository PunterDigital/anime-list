<?php

namespace App\DTOs;

use App\Support\AniListValue;
use Spatie\LaravelData\Data;

class StudioEdgeData extends Data
{
    public function __construct(
        public readonly StudioData $studio,
        public readonly bool $is_main,
    ) {}

    /** Null without an id or a name (card 7127). */
    public static function fromAniList(array $edge): ?self
    {
        $id = AniListValue::id($edge['node']['id'] ?? null);
        $name = trim(AniListValue::text($edge['node']['name'] ?? null) ?? '');

        return $id === null || $name === '' ? null : new self(
            studio: new StudioData(
                anilist_id: $id,
                name: $name,
                is_animation_studio: ($edge['node']['isAnimationStudio'] ?? false) === true,
                website_url: AniListValue::url($edge['node']['siteUrl'] ?? null),
            ),
            is_main: ($edge['isMain'] ?? false) === true,
        );
    }
}
