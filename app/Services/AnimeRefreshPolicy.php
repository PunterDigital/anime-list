<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Decides which anime the stale-refresh sweep should stop fetching.
 *
 * The catalogue is overwhelmingly made up of shows that finished airing years
 * ago and will never change on AniList again. Re-fetching all of them on every
 * sweep burns the API rate limit without producing new data, so once such a
 * row has been refreshed it is flagged out of future sweeps. Genuine upstream
 * edits are still picked up by the monthly FINISHED incremental sync, which
 * queries AniList by updatedAt rather than walking our own table. What that sync
 * misses is caught twice a year: a flag older than `excluded_again_after_days`
 * puts the title in one more sweep (card 7127).
 */
class AnimeRefreshPolicy
{
    public const REASON_FINISHED = 'finished';

    public const REASON_MISSING_UPSTREAM = 'missing_upstream';

    public const REASON_MANUAL = 'manual';

    /**
     * Why this anime should be skipped from now on, or null to keep refreshing it.
     */
    public function exclusionReasonFor(Anime $anime): ?string
    {
        if (! in_array($anime->status, ['FINISHED', 'CANCELLED'], true)) {
            return null;
        }

        $days = (int) config('anilist.refresh.exclude_finished_after_days', 180);
        $cutoff = now()->subDays($days);

        if ($anime->aired_to !== null) {
            return $anime->aired_to->lt($cutoff) ? self::REASON_FINISHED : null;
        }

        // No end date recorded — fall back to the season it aired in, treating
        // the season as ending at the close of its year.
        if ($anime->season_year !== null) {
            return $anime->season_year < $cutoff->year ? self::REASON_FINISHED : null;
        }

        // Nothing to date it by; keep it in the sweep rather than guessing.
        return null;
    }

    /**
     * Flag every anime in the collection that has settled, and return how many
     * were newly excluded. One that was flagged before was due for another look:
     * it is flagged again from today, or goes back into the sweep when it came
     * back to life.
     *
     * @param  Collection<int, Anime>  $anime
     */
    public function applyTo(Collection $anime): int
    {
        $excluded = [];
        $back = [];

        foreach ($anime as $item) {
            if ($item->refresh_exclusion_reason === self::REASON_MANUAL) {
                continue;
            }

            $reason = $this->exclusionReasonFor($item);
            if ($item->refresh_excluded_at !== null) {
                if ($reason === null) {
                    $back[] = $item->id;
                } else {
                    $this->renew([$item->id], $reason);
                }
            } elseif ($reason !== null) {
                $excluded[$reason][] = $item->id;
            }
        }

        $this->include($back);

        $count = 0;
        foreach ($excluded as $reason => $ids) {
            $count += $this->exclude($ids, $reason);
        }

        return $count;
    }

    /**
     * @param  array<int, int>  $animeIds
     */
    public function exclude(array $animeIds, string $reason): int
    {
        if (empty($animeIds)) {
            return 0;
        }

        return Anime::whereIn('id', $animeIds)
            ->whereNull('refresh_excluded_at')
            ->update([
                'refresh_excluded_at' => now(),
                'refresh_exclusion_reason' => $reason,
                'updated_at' => now(),
            ]);
    }

    /**
     * AniList answered without these. Too many of them missing at once is a bad answer, not that
     * many deleted titles. Otherwise one is gone when it was missing a few nights in a row (card 7127).
     *
     * @param  Collection<int, Anime>  $missing
     * @return int how many are gone
     */
    public function noteMissing(Collection $missing, int $asked): int
    {
        // Known to be gone, and still gone.
        [$gone, $missing] = $missing->partition(fn (Anime $item) => $item->refresh_exclusion_reason === self::REASON_MISSING_UPSTREAM);
        $this->renew($gone->pluck('id')->all(), self::REASON_MISSING_UPSTREAM);

        if ($missing->isEmpty()) {
            return 0;
        }

        if ($missing->count() > max(5, intdiv($asked, 5))) {
            Log::warning('AniList left out many of the titles it was asked for, so none is taken for deleted', [
                'asked' => $asked,
                'missing' => $missing->count(),
            ]);

            return 0;
        }

        $ids = $missing->pluck('id')->all();
        Anime::whereIn('id', $ids)->toBase()->increment('refresh_missing_count');

        return $this->exclude(
            Anime::whereIn('id', $ids)
                ->where('refresh_missing_count', '>=', max(1, (int) config('anilist.refresh.missing_nights', 3)))
                ->pluck('id')
                ->all(),
            self::REASON_MISSING_UPSTREAM,
        );
    }

    /**
     * @param  array<int, int>  $animeIds
     */
    private function renew(array $animeIds, string $reason): void
    {
        if ($animeIds !== []) {
            Anime::whereIn('id', $animeIds)->toBase()->update(['refresh_excluded_at' => now(), 'refresh_exclusion_reason' => $reason]);
        }
    }

    /**
     * Put anime back into the sweep.
     *
     * @param  array<int, int>  $animeIds
     */
    public function include(array $animeIds): int
    {
        if (empty($animeIds)) {
            return 0;
        }

        return Anime::whereIn('id', $animeIds)
            ->update([
                'refresh_excluded_at' => null,
                'refresh_exclusion_reason' => null,
                'refresh_tried_at' => null,
                'refresh_missing_count' => 0,
                'updated_at' => now(),
            ]);
    }
}
