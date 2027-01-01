<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Redis;

/** Lists and sorted sets in memory, with the few commands the sync uses. There is no Redis in CI. */
class FakeRedisLists
{
    /** @var array<string, list<string>> */
    public array $lists = [];

    /** @var array<string, array<string, int>> member => score */
    public array $sets = [];

    public static function install(): self
    {
        $fake = new self;
        Redis::swap($fake);

        return $fake;
    }

    public function rpush(string $key, string ...$items): int
    {
        $this->lists[$key] = [...$this->lists[$key] ?? [], ...$items];

        return count($this->lists[$key]);
    }

    /** @return list<string> */
    public function lrange(string $key, int $from, int $to): array
    {
        return array_slice($this->lists[$key] ?? [], $from, $to - $from + 1);
    }

    public function ltrim(string $key, int $from, int $to): bool
    {
        $this->lists[$key] = array_slice($this->lists[$key], $from);

        return $to === -1;
    }

    /** @param  array<string, int>  $scores */
    public function zadd(string $key, string $option, array $scores): int
    {
        $this->sets[$key] = ($this->sets[$key] ?? []) + ($option === 'NX' ? $scores : []);

        return count($scores);
    }

    /** @return list<string> */
    public function zrange(string $key, int $from, int $to): array
    {
        $set = $this->sets[$key] ?? [];
        asort($set);

        return array_map(strval(...), array_slice(array_keys($set), $from, $to - $from + 1));
    }

    public function zrem(string $key, string ...$members): int
    {
        $this->sets[$key] = array_diff_key($this->sets[$key], array_flip($members));

        return count($members);
    }

    public function zremrangebyscore(string $key, string $from, string $to): int
    {
        $this->sets[$key] = array_filter($this->sets[$key] ?? [], fn (int $score) => $score > (int) $to);

        return 0;
    }

    public function zremrangebyrank(string $key, int $from, int $to): int
    {
        return 0;
    }
}
