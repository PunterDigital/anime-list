<?php

namespace App\Support;

/**
 * Card 6406: what AnimeDetailPage.vue reads from a resolved AnimeResource. The resource itself
 * stays complete, because the public API uses it. The TypeScript type is AnimeDetail.
 */
final class AnimePageFields
{
    /** The Characters tab shows the first 20, main characters first (the query's order). */
    private const CHARACTERS_SHOWN = 20;

    /** The "Related" box shows the first four with a title. */
    private const RELATIONS_SHOWN = 4;

    private const UNUSED = [
        'anilist_id', 'mal_id', 'title_synonyms', 'episode_count_unknown', 'mean_score', 'bayesian_score',
        'trending', 'favourites', 'is_adult', 'next_airing_episode',
    ];

    /**
     * @param  array<string, mixed>  $anime
     * @return array<string, mixed>
     */
    public static function trim(array $anime): array
    {
        $pick = fn (array $rows, array $fields): array => array_map(
            fn (array $row) => array_intersect_key($row, array_flip($fields)),
            array_values($rows),
        );

        $anime = array_diff_key($anime, array_flip(self::UNUSED));

        $anime['external_ids'] = $pick($anime['external_ids'] ?? [], ['id', 'platform', 'url']);
        $anime['episodes_list'] = $pick($anime['episodes_list'] ?? [], [
            'number', 'title', 'air_date', 'runtime_minutes', 'score', 'status',
        ]);

        $anime['characters'] = array_map(
            fn (array $character) => ['voice_actors' => $pick($character['voice_actors'] ?? [], [
                'id', 'slug', 'name_full', 'image_medium', 'language',
            ])] + array_intersect_key($character, array_flip(['id', 'name_full', 'image_medium', 'role'])),
            array_slice($anime['characters'] ?? [], 0, self::CHARACTERS_SHOWN),
        );

        $related = array_filter($anime['relations'] ?? [], fn (array $relation) => $relation['related_anime'] !== null);
        $anime['relations'] = array_map(
            fn (array $relation) => ['related_anime' => array_intersect_key($relation['related_anime'], array_flip([
                'slug', 'title_romaji', 'title_english', 'cover_image_medium',
            ]))] + $relation,
            array_slice(array_values($related), 0, self::RELATIONS_SHOWN),
        );

        return $anime;
    }
}
