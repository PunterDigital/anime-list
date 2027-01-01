<?php

namespace App\Jobs;

use App\DTOs\AiringScheduleData;
use App\Exceptions\AniListServiceUnavailableException;
use App\Models\Anime;
use App\Models\SyncRun;
use App\Services\AiringScheduleStore;
use App\Services\AniListClient;
use App\Services\AniListPageDepth;
use App\Services\AniListQueryBuilder;
use App\Services\SyncRunTracker;
use App\Support\AniListValue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncAiringSchedulePage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    /**
     * Attempts are bounded by retryUntil() rather than a fixed count: the job
     * releases itself back onto the queue while AniList is unavailable, and
     * every one of those releases would otherwise burn an attempt and kill the
     * whole page chain with MaxAttemptsExceededException.
     */
    public int $tries = 0;

    /**
     * Genuine errors (as opposed to outage releases) still fail fast.
     */
    public int $maxExceptions = 3;

    /**
     * Declared with a default rather than promoted in the constructor: a
     * promoted property has no class-level default, so a job payload
     * serialized before this property existed unserializes with it
     * uninitialized and every read throws. Payloads queued across a deploy
     * have to land on null instead.
     */
    public ?int $syncRunId = null;

    public function __construct(
        public readonly int $page,
        public readonly int $airingAtGreater,
        public readonly int $airingAtLesser,
        public readonly int $perPage = 50,
        ?int $syncRunId = null,
    ) {
        $this->syncRunId = $syncRunId;
    }

    /**
     * Long enough to sit out several AniList circuit-breaker windows
     * (900s each by default) before giving up on the page.
     */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(4);
    }

    public function handle(AniListClient $client, SyncRunTracker $tracker, AiringScheduleStore $store): void
    {
        $run = $tracker->find($this->syncRunId)
            ?? $tracker->start(SyncRun::MODE_SCHEDULE);

        if ($run->isOver()) {
            Log::info('SyncAiringSchedulePage stopped: its run is over', ['page' => $this->page, 'run_status' => $run->status]);

            return;
        }

        try {
            $data = $client->query(AniListQueryBuilder::airingSchedulePage(), [
                'page' => $this->page,
                'perPage' => $this->perPage,
                'airingAt_greater' => $this->airingAtGreater,
                'airingAt_lesser' => $this->airingAtLesser,
            ]);
        } catch (AniListServiceUnavailableException $e) {
            $this->pauseForOutage($tracker, $run, $e);

            return;
        }

        // Store raw response
        $client->storeRawResponse(
            'Page.airingSchedules',
            "schedule:page:{$this->page}",
            $data,
        );

        $schedules = AniListValue::rows($data['Page']['airingSchedules'] ?? []);
        $pageInfo = $data['Page']['pageInfo'] ?? [];

        Log::info('SyncAiringSchedulePage fetched', [
            'page' => $this->page,
            'items' => count($schedules),
        ]);

        // Batch-load anime ID map to avoid N+1
        $anilistIds = collect($schedules)->map(fn (array $node) => AniListValue::id($node['media']['id'] ?? null))->filter()->unique()->values();
        $animeMap = Anime::whereIn('anilist_id', $anilistIds)->pluck('id', 'anilist_id')->all();

        $rows = [];
        foreach ($schedules as $node) {
            $animeAnilistId = AniListValue::id($node['media']['id'] ?? null);
            if (! $animeAnilistId) {
                Log::warning('Airing schedule node missing media ID', ['node_id' => $node['id'] ?? 'unknown']);

                continue;
            }

            // One row that can't be stored must not stop the page and the ones after it (card 7127).
            $airing = AiringScheduleData::fromAniList($node);
            if ($airing === null || ! $this->isInWindow($airing->airs_at->getTimestamp())) {
                Log::warning('Skipped an airing with missing or impossible values', [
                    'node_id' => $node['id'] ?? 'unknown',
                    'episode' => $node['episode'] ?? null,
                    'airing_at' => $node['airingAt'] ?? null,
                ]);

                continue;
            }

            $animeId = $animeMap[$animeAnilistId] ?? null;
            if (! $animeId) {
                Log::debug('Skipping airing schedule for unknown anime', [
                    'anilist_id' => $animeAnilistId,
                    'airing_id' => $airing->anilist_airing_id,
                ]);

                continue;
            }

            $rows[] = [
                'anime_id' => $animeId,
                'anilist_airing_id' => $airing->anilist_airing_id,
                'episode' => $airing->episode,
                'airs_at' => $airing->airs_at,
                'time_until_airing' => $airing->time_until_airing,
            ];
        }

        $store->store($rows);

        $tracker->advance(
            run: $run,
            page: $this->page,
            lastPage: (int) ($pageInfo['lastPage'] ?? 0),
            totalItems: (int) ($pageInfo['total'] ?? 0),
            processedDelta: count($rows),
        );

        if (! ($pageInfo['hasNextPage'] ?? false)) {
            $this->finalize($tracker, $run);

            return;
        }

        // Chain the next page while it stays inside the AniList page depth
        // limit; past it the schedule is time-ordered, so the sweep carries on
        // from the last airing time it saw instead of asking for a page
        // AniList answers with a 400.
        if (AniListPageDepth::allows($this->page + 1, $this->perPage)) {
            self::dispatch(
                $this->page + 1,
                $this->airingAtGreater,
                $this->airingAtLesser,
                $this->perPage,
                $run->id,
            )->onQueue('sync');

            return;
        }

        // One second back from the last airing seen: airingAt_greater is
        // exclusive and shows routinely share an airing time, so resuming at
        // the timestamp itself would drop the rest of that second. The overlap
        // re-fetches a handful of rows, which upsert absorbs.
        $lastAiringAt = collect($schedules)
            ->map(fn (array $node) => AniListValue::int($node['airingAt'] ?? null))
            ->filter(fn (?int $airingAt) => $airingAt !== null && $this->isInWindow($airingAt))
            ->max();
        $nextWindowStart = $lastAiringAt === null ? null : $lastAiringAt - 1;

        if ($nextWindowStart === null || $nextWindowStart <= $this->airingAtGreater) {
            Log::warning('Airing schedule sync stopped at AniList page depth limit', [
                'pages_covered' => $this->page,
                'airing_at_greater' => $this->airingAtGreater,
            ]);

            $this->finalize($tracker, $run, sprintf(
                'Stopped at the AniList page depth limit (%d entries). Sync a shorter window with --days.',
                AniListPageDepth::limit(),
            ));

            return;
        }

        Log::info('Airing schedule sync re-windowing at page depth limit', [
            'pages_covered' => $this->page,
            'airing_at_greater' => $nextWindowStart,
        ]);

        self::dispatch(
            1,
            $nextWindowStart,
            $this->airingAtLesser,
            $this->perPage,
            $run->id,
        )->onQueue('sync');
    }

    /** AniList was asked for this window only. */
    private function isInWindow(int $airingAt): bool
    {
        return $airingAt >= $this->airingAtGreater && $airingAt <= $this->airingAtLesser;
    }

    private function finalize(SyncRunTracker $tracker, SyncRun $run, ?string $notice = null): void
    {
        $this->invalidateScheduleCaches();
        $tracker->complete($run, $notice);
        Log::info('Airing schedule sync complete', [
            'total_pages' => $this->page,
            'notice' => $notice,
        ]);
    }

    private function pauseForOutage(SyncRunTracker $tracker, SyncRun $run, AniListServiceUnavailableException $e): void
    {
        $tracker->pause($run, $e->getMessage());

        Log::warning('SyncAiringSchedulePage paused: AniList unavailable', [
            'page' => $this->page,
            'retry_after_s' => $e->retryAfter,
        ]);

        $this->release($e->retryAfter);
    }

    private function invalidateScheduleCaches(): void
    {
        $today = now();
        for ($i = 0; $i < 7; $i++) {
            $date = $today->copy()->addDays($i);
            Cache::forget("schedule:daily:{$date->toDateString()}");
        }
        Cache::forget("schedule:week:{$today->year}:{$today->weekOfYear}");
    }

    public function failed(\Throwable $e): void
    {
        $tracker = app(SyncRunTracker::class);
        $run = $tracker->find($this->syncRunId);

        if ($run !== null) {
            $tracker->fail($run, $e);
        }

        Log::error('SyncAiringSchedulePage failed', [
            'page' => $this->page,
            'exception' => $e,
        ]);
    }
}
