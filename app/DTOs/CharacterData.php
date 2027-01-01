<?php

namespace App\DTOs;

use App\Support\AniListValue;
use Spatie\LaravelData\Data;

class CharacterData extends Data
{
    public function __construct(
        public readonly int $anilist_id,
        public readonly string $name_full,
        public readonly ?string $name_native,
        public readonly ?string $image_large,
        public readonly ?string $image_medium,
        public readonly ?string $description,
        public readonly ?string $gender,
        public readonly ?string $site_url,
    ) {}

    /** Null without an id (card 7127). */
    public static function fromAniList(array $node): ?self
    {
        $id = AniListValue::id($node['id'] ?? null);
        if ($id === null) {
            return null;
        }

        $name = is_array($node['name'] ?? null) ? $node['name'] : [];
        $fullName = trim(
            AniListValue::text($name['full'] ?? null)
                ?? trim(implode(' ', array_map(fn (string $part) => AniListValue::text($name[$part] ?? null) ?? '', ['first', 'middle', 'last'])))
        );

        if ($fullName === '') {
            $fullName = "Character #{$id}";
        }

        return new self(
            anilist_id: $id,
            name_full: AniListValue::text($fullName),
            name_native: AniListValue::text($name['native'] ?? null),
            image_large: AniListValue::url($node['image']['large'] ?? null),
            image_medium: AniListValue::url($node['image']['medium'] ?? null),
            description: AniListValue::text($node['description'] ?? null, 16000),
            gender: AniListValue::text($node['gender'] ?? null),
            site_url: AniListValue::url($node['siteUrl'] ?? null),
        );
    }
}
