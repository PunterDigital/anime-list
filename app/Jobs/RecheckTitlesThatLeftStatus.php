<?php

namespace App\Jobs;

use App\Exceptions\AniListServiceUnavailableException;
use App\Models\Anime;
use App\Services\AniListClient;
use App\Services\AniListQueryBuilder;
use App\Services\AnimeDataPersistenceService;
use App\Services\AnimeRefreshPolicy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Card 7773: asks AniList by id for the titles we still have in a status that
 * a complete sweep of that status didn't return. That is how a title that has
 * finished, was cancelled or went on a break gets its new status the same day.
 *
 * Titles on a break have no sweep: the schedule asks for all of them every day (card 8328).
 *
 * One request per batch, in id order. What AniList doesn't return is left
 * alone: the nightly stale refresh decides when a title is gone for good.
 */
class RecheckTitlesThatLeftStatus implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** The statuses with a frequent sweep of their own (routes/console.php). */
    public const STATUSES = ['RELEASING', 'NOT_YET_RELEASED'];

    public int $timeout = 300;

    /** Bounded by retryUntil(): waiting out an AniList outage must not use up attempts. */
    public int $tries = 0;

    public int $maxExceptions = 3;

    public function __construct(
        public readonly string $status,
        public readonly int $sweepStartedAt,
        public readonly int $afterId = 0,
    ) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(AniListClient $client, AnimeDataPersistenceService $persistenceService): void
    {
        $batchSize = min(50, max(1, (int) config('anilist.refresh.batch_size', 50)));

        $titles = Anime::query()
            ->where('status', $this->status)
            ->whereNotNull('anilist_id')
            ->where('id', '>', $this->afterId)
            ->where(fn (Builder $query) => $query
                ->whereNull('synced_at')
                ->orWhere('synced_at', '<', now()->setTimestamp($this->sweepStartedAt)))
            // Gone from AniList, and not seen there since.
            ->whereNot(fn (Builder $query) => $query
                ->whereNotNull('refresh_excluded_at')
                ->where('refresh_exclusion_reason', AnimeRefreshPolicy::REASON_MISSING_UPSTREAM)
                ->where(fn (Builder $seen) => $seen
                    ->whereNull('synced_at')
                    ->orWhereColumn('synced_at', '<=', 'refresh_excluded_at')))
            ->orderBy('id')
            ->limit($batchSize)
            ->get(['id', 'anilist_id']);

        if ($titles->isEmpty()) {
            return;
        }

        try {
            $data = $client->query(AniListQueryBuilder::animeByIds(), [
                'page' => 1,
                'perPage' => $titles->count(),
                'ids' => $titles->pluck('anilist_id')->all(),
            ]);
        } catch (AniListServiceUnavailableException $e) {
            $this->release($e->retryAfter);

            return;
        }

        $client->storeRawResponse('Page.media', "left-status:{$this->status}:after:{$this->afterId}", $data);

        $mediaItems = $data['Page']['media'] ?? [];
        if ($mediaItems !== []) {
            $persistenceService->persistBatch($mediaItems, linksMatter: true);
        }

        Log::info('Rechecked titles that left a status', [
            'status' => $this->status,
            'asked' => $titles->count(),
            'returned' => count($mediaItems),
            'changed' => count(array_filter($mediaItems, fn (array $item): bool => ($item['status'] ?? null) !== $this->status)),
        ]);

        if ($titles->count() === $batchSize) {
            self::dispatch(
                status: $this->status,
                sweepStartedAt: $this->sweepStartedAt,
                afterId: $titles->last()->id,
            )->onQueue('sync');
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('RecheckTitlesThatLeftStatus failed', [
            'status' => $this->status,
            'after_id' => $this->afterId,
            'exception' => $e,
        ]);
    }
}
