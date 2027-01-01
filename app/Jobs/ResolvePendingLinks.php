<?php

namespace App\Jobs;

use App\Models\Anime;
use App\Support\AniListValue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

/**
 * Stores the links between titles (relations, recommendations) that a sync left in Redis, because
 * the other title may not have been here yet (card 7135).
 *
 * A link leaves Redis only after it is in the database, so a job that is cut off loses nothing and
 * the next one goes on. Links to a title we don't have wait in a sorted set, by the time they were
 * first seen, and are dropped after 90 days: AniList sends them again when they still exist.
 */
abstract class ResolvePendingLinks implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use DetectsConcurrencyErrors, DetectsLostConnections;
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600;

    public int $tries = 2;

    /** One waiting job is enough, it takes everything there is. */
    public int $uniqueFor = 900;

    private const BATCH = 500;

    private const WAIT_DAYS = 90;

    private const MAX_WAITING = 200_000;

    private int $stored = 0;

    private int $waiting = 0;

    private int $dropped = 0;

    /** "relations" or "recommendations": the end of the Redis keys. */
    abstract protected function kind(): string;

    /**
     * The row for one link, or null when it can't be one.
     *
     * @param  array<string, mixed>  $link
     * @return array<string, mixed>|null
     */
    abstract protected function row(array $link, int $fromId, int $toId): ?array;

    /** @param  list<array<string, mixed>>  $rows */
    abstract protected function store(array $rows): void;

    /** @return array<int, object> */
    public function middleware(): array
    {
        // Two at once would each take away what the other is working on.
        return [(new WithoutOverlapping)->dontRelease()->expireAfter($this->timeout + 60)];
    }

    public function handle(): void
    {
        $this->retryWaiting();

        // The second list is where links waited before the sorted set.
        foreach (["sync:pending_{$this->kind()}", "sync:unresolved_{$this->kind()}"] as $list) {
            while (($items = Redis::lrange($list, 0, self::BATCH - 1)) !== [] && is_array($items)) {
                $this->keepWaiting($this->resolve($items)['waiting']);

                // New links are added at the other end.
                Redis::ltrim($list, count($items), -1);
            }
        }

        // The ones that waited longest go first.
        Redis::zremrangebyrank($this->waitingKey(), 0, -(self::MAX_WAITING + 1));

        Log::info(class_basename($this).' complete', [
            'inserted' => $this->stored,
            'waiting' => $this->waiting,
            'dropped' => $this->dropped,
        ]);
    }

    private function waitingKey(): string
    {
        return "sync:waiting_{$this->kind()}";
    }

    private function retryWaiting(): void
    {
        $key = $this->waitingKey();
        Redis::zremrangebyscore($key, '-inf', (string) now()->subDays(self::WAIT_DAYS)->timestamp);

        $offset = 0;
        while (($items = Redis::zrange($key, $offset, $offset + self::BATCH - 1)) !== [] && is_array($items)) {
            $done = $this->resolve($items)['done'];
            if ($done !== []) {
                Redis::zrem($key, ...$done);
            }

            $offset += count($items) - count($done);
        }
    }

    /** @param  list<string>  $items */
    private function keepWaiting(array $items): void
    {
        if ($items !== []) {
            // NX: one that waits already keeps its first date.
            Redis::zadd($this->waitingKey(), 'NX', array_fill_keys($items, now()->timestamp));
        }
    }

    /**
     * Store the links whose titles are both here.
     *
     * @param  array<int, string>  $items
     * @return array{done: list<string>, waiting: list<string>}
     */
    private function resolve(array $items): array
    {
        $links = [];
        $done = [];

        foreach ($items as $item) {
            $link = json_decode($item, true);
            $from = AniListValue::id($link['from_anilist_id'] ?? null);
            $to = AniListValue::id($link['to_anilist_id'] ?? null);

            if (! is_array($link) || $from === null || $to === null || $from === $to || $this->row($link, 1, 2) === null) {
                $done[] = $item;
                $this->dropped++;
            } else {
                $links[] = [$item, $link, $from, $to];
            }
        }

        $ids = Anime::whereIn('anilist_id', array_unique([...array_column($links, 2), ...array_column($links, 3)]))->pluck('id', 'anilist_id');
        $rows = [];
        $waiting = [];

        foreach ($links as [$item, $link, $from, $to]) {
            if (isset($ids[$from], $ids[$to])) {
                $rows[] = $this->row($link, $ids[$from], $ids[$to]);
                $done[] = $item;
            } else {
                $waiting[] = $item;
            }
        }

        $this->write(array_values(array_filter($rows)));
        $this->waiting += count($waiting);

        return ['done' => $done, 'waiting' => $waiting];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function write(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        try {
            $this->store($rows);
            $this->stored += count($rows);

            return;
        } catch (\Throwable $e) {
            $this->throwIfPassing($e);
        }

        // One bad link would otherwise hold up all the links after it.
        $failed = 0;
        foreach ($rows as $row) {
            try {
                $this->store([$row]);
                $this->stored++;
            } catch (\Throwable $e) {
                $this->throwIfPassing($e);
                $failed++;
                Log::error('Skipped a link between titles that could not be stored', [...$row, 'error' => $e->getMessage()]);
            }
        }

        // Not one of several: that is a fault here. They stay in Redis.
        if ($failed > 1 && $failed === count($rows)) {
            throw $e;
        }
    }

    private function throwIfPassing(\Throwable $e): void
    {
        if ($this->causedByLostConnection($e) || $this->causedByConcurrencyError($e)) {
            throw $e;
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error(class_basename($this).' failed', [
            'exception' => $e,
        ]);
    }
}
