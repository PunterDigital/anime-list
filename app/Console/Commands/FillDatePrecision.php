<?php

namespace App\Console\Commands;

use App\Models\Anime;
use App\Services\AniListClient;
use App\Services\AniListQueryBuilder;
use App\Support\AirDates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Asks AniList how exact the stored dates are that fall on the 1st, where a missing day was filled
 * in (card 6691). Any other day is real, so those titles need no request. The normal syncs store
 * the precision too, but leave out titles that finished long ago.
 */
class FillDatePrecision extends Command
{
    private const PER_REQUEST = 50;

    protected $signature = 'anime:fill-date-precision {--limit=500 : Titles per run, 50 per AniList request}';

    protected $description = 'Store whether AniList knows the day, the month or only the year of air dates on the 1st';

    public function handle(AniListClient $client): int
    {
        $titles = Anime::query()
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->whereNull('aired_from_precision')->whereDay('aired_from', 1))
                ->orWhere(fn ($q) => $q->whereNull('aired_to_precision')->whereDay('aired_to', 1)))
            ->orderByDesc('popularity')
            ->limit(max(1, (int) $this->option('limit')))
            ->get(['id', 'anilist_id', 'aired_from', 'aired_to']);

        foreach ($titles->chunk(self::PER_REQUEST) as $chunk) {
            $dates = collect($client->query(AniListQueryBuilder::animeDates(), [
                'ids' => $chunk->pluck('anilist_id')->values()->all(),
            ])['Page']['media'] ?? [])->keyBy('id');

            // An empty answer is a fault, not 50 deleted titles: ask again next hour (card 7127).
            if ($dates->isEmpty() && $chunk->count() > 1) {
                $this->warn('AniList sent no dates for '.$chunk->count().' titles, they are asked for again next time.');

                continue;
            }

            foreach ($chunk as $anime) {
                $media = $dates->get($anime->anilist_id);

                // The date comes along: AniList may have moved it since. A title AniList dropped
                // keeps its dates, as exact as they can be trusted.
                Anime::whereKey($anime->id)->toBase()->update($media !== null ? [
                    'aired_from' => AirDates::firstDay($media['startDate'] ?? null)?->toDateString(),
                    'aired_to' => AirDates::firstDay($media['endDate'] ?? null)?->toDateString(),
                    'aired_from_precision' => AirDates::precisionOf($media['startDate'] ?? null),
                    'aired_to_precision' => AirDates::precisionOf($media['endDate'] ?? null),
                ] : [
                    'aired_from_precision' => $anime->aired_from ? AirDates::guessPrecision($anime->aired_from) : null,
                    'aired_to_precision' => $anime->aired_to ? AirDates::guessPrecision($anime->aired_to) : null,
                ]);
                Cache::forget(Anime::pageCacheKey($anime->id));
            }
        }

        $this->info("Checked the dates of {$titles->count()} titles.");

        return self::SUCCESS;
    }
}
