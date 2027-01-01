<?php

namespace App\DTOs;

use App\Support\AniListValue;
use Spatie\LaravelData\Data;

class ExternalLinkData extends Data
{
    public function __construct(
        public readonly string $platform,
        public readonly ?string $url,
    ) {}

    /** Null when nothing says where it leads (card 7127). */
    public static function fromAniList(array $link): ?self
    {
        $platform = trim(AniListValue::text($link['site'] ?? null, 30) ?? '');

        return $platform === '' ? null : new self(
            platform: $platform,
            url: AniListValue::url($link['url'] ?? null),
        );
    }
}
