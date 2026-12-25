<?php

namespace App\Mcp;

use App\Models\Anime;
use App\Models\UserAnimeList;

/** What the tools say about a title and a list entry (card 7046). */
class AnimeData
{
    /** The columns title() reads. */
    public const COLUMNS = ['id', 'slug', 'title_romaji', 'title_english', 'format', 'status', 'episodes', 'duration', 'season', 'season_year', 'bayesian_score'];

    /** @return array<string, mixed> */
    public static function title(Anime $anime): array
    {
        return [
            'anime_id' => $anime->id,
            'title' => $anime->title_english ?? $anime->title_romaji,
            'title_romaji' => $anime->title_romaji,
            'format' => $anime->format,
            'airing_status' => $anime->status,
            'episodes' => $anime->episodes,
            'minutes_per_episode' => $anime->duration,
            'season' => $anime->season,
            'year' => $anime->season_year,
            'genres' => $anime->genres->pluck('name')->all(),
            'url' => route('anime.show', $anime->slug),
        ];
    }

    /** @return array<string, mixed> */
    public static function entry(UserAnimeList $entry): array
    {
        return [
            'list_status' => $entry->status,
            // 0 is "no score" in the database.
            'score' => $entry->score ?: null,
            'episodes_watched' => $entry->progress,
            'started_on' => $entry->started_at?->toDateString(),
            'finished_on' => $entry->completed_at?->toDateString(),
            'notes' => $entry->notes,
            ...self::title($entry->anime),
        ];
    }
}
