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
        // The page gets `aired` instead: the dates as far as they are known (AirDates).
        'aired_from', 'aired_to',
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

        $next = $anime['next_airing_episode']['episode'] ?? null;
        $anime = array_diff_key($anime, array_flip(self::UNUSED));

        // Card 6691: how many there are, or have been so far, when AniList knows. The list below can have fewer.
        $anime['episodes_total'] = $anime['episodes'] ?? ($next !== null ? $next - 1 : null);

        $anime['external_ids'] = $pick($anime['external_ids'] ?? [], ['id', 'platform', 'url']);
        $anime['episodes_list'] = $pick($anime['episodes_list'] ?? [], [
            'number', 'title', 'air_date', 'runtime_minutes', 'status',
        ]);
        $anime['episodes_list'] = self::markAired($anime['episodes_list'], $anime['status'] ?? null, $next);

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

    /**
     * AniList has no air date for many episodes. One of a finished show, or one before an episode that
     * did air, has aired all the same: "TBA" would be wrong (card 6691).
     *
     * @param  list<array<string, mixed>>  $episodes
     * @return list<array<string, mixed>>
     */
    private static function markAired(array $episodes, ?string $status, ?int $next): array
    {
        $aired = array_column(array_filter($episodes, fn (array $episode) => $episode['status'] === 'aired'), 'number');
        $last = max([0, ($next ?? 1) - 1, ...$aired]);

        return array_map(fn (array $episode) => $episode['status'] === 'unknown' && ($status === 'FINISHED' || $episode['number'] <= $last)
            ? [...$episode, 'status' => 'aired']
            : $episode, $episodes);
    }
}
