<?php

namespace App\Services;

use App\Models\AiringSchedule;
use Illuminate\Support\Facades\DB;

/**
 * Stores airings from AniList, one per anime and episode (card 6683). When AniList plans an
 * episode again it can give the airing a new id: the row with the old id then has to go, or
 * the schedule lists the episode twice.
 */
class AiringScheduleStore
{
    /**
     * @param  list<array{anime_id: int, anilist_airing_id: int, episode: int, airs_at: mixed, time_until_airing: ?int}>  $rows
     */
    public function store(array $rows): void
    {
        // AniList's highest id for an episode is its latest.
        $latest = collect($rows)
            ->sortBy('anilist_airing_id')
            ->keyBy(fn (array $row) => $row['anime_id'].':'.$row['episode']);

        if ($latest->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($latest): void {
            $stale = AiringSchedule::query()
                ->whereIn('anime_id', $latest->pluck('anime_id')->unique()->values())
                ->whereIn('episode', $latest->pluck('episode')->unique()->values())
                ->get(['id', 'anime_id', 'episode', 'anilist_airing_id'])
                ->filter(function (AiringSchedule $stored) use ($latest): bool {
                    $row = $latest->get($stored->anime_id.':'.$stored->episode);

                    return $row !== null && (int) $row['anilist_airing_id'] !== (int) $stored->anilist_airing_id;
                });

            if ($stale->isNotEmpty()) {
                AiringSchedule::whereKey($stale->modelKeys())->delete();
            }

            AiringSchedule::upsert(
                $latest->map(fn (array $row) => [...$row, 'created_at' => now(), 'updated_at' => now()])->values()->all(),
                ['anilist_airing_id'],
                ['anime_id', 'episode', 'airs_at', 'time_until_airing', 'updated_at'],
            );
        });
    }
}
