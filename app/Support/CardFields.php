<?php

namespace App\Support;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Card 6406: the fields each public page reads from an anime card. The page data repeats what
 * the server HTML already shows, so on a slow phone every unused field is only a longer wait.
 *
 * The cards themselves (AnimeCardResource) stay complete: the public API, the search and the
 * caches use them. These lists trim a copy on its way to a page. The matching TypeScript types
 * are GridCard, BrowseCard, RankedCard and RowCard in resources/js/types/anime.ts: add a field
 * in both places.
 */
final class CardFields
{
    /** Components/AnimeCard.vue, grid view. */
    public const GRID = [
        'id', 'slug', 'title_romaji', 'title_english', 'format', 'episodes',
        'cover_image_large', 'cover_image_color', 'average_score', 'next_airing_episode',
    ];

    /** /anime: AnimeCard.vue in the grid and the list view. */
    public const BROWSE = [...self::GRID, 'cover_image_medium', 'genres'];

    /** /top and /top/popular. */
    public const RANKED = [
        'id', 'slug', 'title_romaji', 'title_english', 'format', 'episodes', 'status',
        'cover_image_medium', 'cover_image_color', 'bayesian_score', 'popularity',
    ];

    /** A cover with its title: home's rows, "You might also enjoy". */
    public const ROW = [
        'id', 'slug', 'title_romaji', 'title_english', 'format',
        'cover_image_large', 'cover_image_color', 'average_score',
    ];

    /**
     * @param  iterable<array<string, mixed>>  $cards  resolved AnimeCardResources
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    public static function only(iterable $cards, array $fields): array
    {
        $trimmed = [];
        foreach ($cards as $card) {
            $trimmed[] = self::card($card, $fields);
        }

        return $trimmed;
    }

    /**
     * @param  array<string, mixed>  $card
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function card(array $card, array $fields): array
    {
        $kept = array_intersect_key($card, array_flip($fields));

        // What the pages fall back to: the other cover size, the AniList link of a title without
        // a slug, and the plain score of one without a weighted score.
        foreach (['cover_image_large' => 'cover_image_medium', 'cover_image_medium' => 'cover_image_large'] as $size => $other) {
            if (in_array($size, $fields, true) && empty($card[$size])) {
                $kept[$other] = $card[$other] ?? null;
            }
        }
        if (in_array('bayesian_score', $fields, true) && ($card['bayesian_score'] ?? null) === null) {
            $kept['average_score'] = $card['average_score'] ?? null;
        }
        if (empty($card['slug'])) {
            $kept['anilist_id'] = $card['anilist_id'] ?? null;
        }

        // Only the episode number is shown. Cached cards hold the nested resource itself.
        $next = $kept['next_airing_episode'] ?? null;
        if ($next !== null) {
            $next = $next instanceof JsonResource ? $next->resolve() : $next;
            $kept['next_airing_episode'] = ['episode' => $next['episode']];
        }

        return $kept;
    }
}
