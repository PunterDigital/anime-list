<?php

namespace App\DTOs;

use App\Support\AniListValue;
use Spatie\LaravelData\Data;

class CharacterEdgeData extends Data
{
    public function __construct(
        public readonly CharacterData $character,
        public readonly ?string $role,
        /** @var VoiceActorData[] */
        public readonly array $voice_actors,
    ) {}

    /** Null when the character has no id (card 7127). */
    public static function fromAniList(array $edge): ?self
    {
        $character = CharacterData::fromAniList(is_array($edge['node'] ?? null) ? $edge['node'] : []);

        return $character === null ? null : new self(
            character: $character,
            role: AniListValue::word($edge['role'] ?? null, 32),
            voice_actors: [
                ...self::voiceActors($edge['voiceActorsJp'] ?? [], 'JAPANESE'),
                ...self::voiceActors($edge['voiceActorsEn'] ?? [], 'ENGLISH'),
            ],
        );
    }

    /** @return VoiceActorData[] */
    private static function voiceActors(mixed $nodes, string $language): array
    {
        $people = array_filter(array_map(PersonData::fromAniList(...), AniListValue::rows($nodes)));

        return array_map(fn (PersonData $person) => new VoiceActorData(person: $person, language: $language), array_values($people));
    }
}
