<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\UserAnimeList;
use App\Support\EmailProof;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Card 7037: what everyone on AniTrack watched together, for /stats.
 *
 * Every list entry counts, private ones too, but only totals ever leave here,
 * never who. An anime or a genre is only named once MIN_USERS people track it,
 * so nobody can read one person's private list from the page. Removed entries
 * and closed accounts don't count.
 */
class SiteStatsService
{
    /** Fewer people than this and an anime or a genre isn't named. */
    public const MIN_USERS = 3;

    private const TOP_ANIME = 10;

    private const TOP_GENRES = 10;

    private const CACHE_KEY = 'site-stats:v2';

    private const CACHE_TTL_SECONDS = 3600;

    /** Capped at the anime's own total, like UserAnimeList::sumWatchedEpisodes(). */
    private const WATCHED = 'CASE WHEN anime.episodes > 0 AND user_anime_lists.progress > anime.episodes THEN anime.episodes ELSE user_anime_lists.progress END';

    /**
     * @return array{
     *     totals: array{minutes: int, episodes: int, entries: int, anime: int, completed: int, average_score: float|null, scores: int},
     *     statuses: array<string, int>,
     *     scores: array<int, int>,
     *     top_anime: list<array<string, mixed>>,
     *     top_genres: list<array{name: string, entries: int}>
     * }
     */
    public function get(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, fn (): array => $this->aggregate());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    private function aggregate(): array
    {
        $totals = $this->entries()
            ->join('anime', 'anime.id', '=', 'user_anime_lists.anime_id')
            ->selectRaw('COUNT(*) AS entries')
            ->selectRaw('SUM('.self::WATCHED.') AS episodes')
            // A title without a known length adds no time.
            ->selectRaw('SUM(('.self::WATCHED.') * COALESCE(anime.duration, 0)) AS minutes')
            ->toBase()
            ->first();

        $byStatus = $this->entries()
            ->selectRaw('user_anime_lists.status AS name, COUNT(*) AS total')
            ->groupBy('user_anime_lists.status')
            ->toBase()
            ->pluck('total', 'name');
        $statuses = [];
        foreach (UserAnimeList::STATUSES as $status) {
            $statuses[$status] = (int) ($byStatus[$status] ?? 0);
        }

        // 0 is "no score" in the list form.
        $byScore = $this->entries()
            ->whereBetween('user_anime_lists.score', [1, 10])
            ->selectRaw('user_anime_lists.score AS name, COUNT(*) AS total')
            ->groupBy('user_anime_lists.score')
            ->toBase()
            ->pluck('total', 'name');
        $scores = [];
        $sum = 0;
        foreach (range(1, 10) as $score) {
            $scores[$score] = (int) ($byScore[$score] ?? 0);
            $sum += $score * $scores[$score];
        }
        $scored = array_sum($scores);

        return [
            'totals' => [
                'minutes' => (int) ($totals->minutes ?? 0),
                'episodes' => (int) ($totals->episodes ?? 0),
                'entries' => (int) ($totals->entries ?? 0),
                'anime' => $this->findableAnime(),
                'completed' => $statuses[UserAnimeList::STATUS_COMPLETED],
                'average_score' => $scored > 0 ? round($sum / $scored, 1) : null,
                'scores' => $scored,
            ],
            'statuses' => $statuses,
            'scores' => $scores,
            'top_anime' => $this->topAnime(),
            'top_genres' => $this->topGenres(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function topAnime(): array
    {
        $people = $this->entries()
            ->whereIn('user_anime_lists.anime_id', $this->namedAnime())
            ->selectRaw('user_anime_lists.anime_id AS id, COUNT(*) AS total')
            ->groupBy('user_anime_lists.anime_id')
            ->havingRaw('COUNT(*) >= '.self::MIN_USERS)
            ->orderByDesc('total')
            ->orderBy('user_anime_lists.anime_id')
            ->limit(self::TOP_ANIME)
            ->toBase()
            ->pluck('total', 'id');

        $anime = Anime::query()->whereKey($people->keys())->get()->keyBy('id');

        $top = [];
        foreach ($people as $id => $total) {
            $top[] = [
                ...$anime[$id]->only(['id', 'slug', 'title_romaji', 'title_english', 'cover_image_medium', 'cover_image_color']),
                'people' => (int) $total,
            ];
        }

        return $top;
    }

    /** @return list<array{name: string, entries: int}> */
    private function topGenres(): array
    {
        return $this->entries()
            ->join('anime_genre', 'anime_genre.anime_id', '=', 'user_anime_lists.anime_id')
            ->join('genres', 'genres.id', '=', 'anime_genre.genre_id')
            ->whereIn('user_anime_lists.anime_id', $this->namedAnime())
            ->selectRaw('genres.name AS name, COUNT(*) AS total')
            ->groupBy('genres.id', 'genres.name')
            ->havingRaw('COUNT(DISTINCT user_anime_lists.user_id) >= '.self::MIN_USERS)
            ->orderByDesc('total')
            ->orderBy('genres.name')
            ->limit(self::TOP_GENRES)
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['name' => $row->name, 'entries' => (int) $row->total])
            ->all();
    }

    /** Every title people can open on the site, on a list or not (card 7762). */
    private function findableAnime(): int
    {
        return Anime::query()->onSite()->whereNotNull('slug')->count();
    }

    /** What a guest may see named: no adult, NSFW or hidden titles. */
    private function namedAnime(): Builder
    {
        return Anime::query()->safeForWork()->visible()->whereNotNull('slug')->select('anime.id');
    }

    /** @return Builder<UserAnimeList> */
    private function entries(): Builder
    {
        return UserAnimeList::query()
            ->join('users', 'users.id', '=', 'user_anime_lists.user_id')
            ->whereNull('users.deleted_at')
            ->when(EmailProof::on(), fn ($entries) => $entries->whereNull('users.email_unverified_since'));
    }
}
