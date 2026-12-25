<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Where a queued MyAnimeList import stands (card 6678). Kept per user, so /import finds a running
 * one again after the page was left, and nobody can read someone else's.
 */
class RunningImport
{
    private const TTL = 7200;

    /**
     * @param  array<string, mixed>|null  $result
     */
    public static function put(int $userId, string $token, string $status, int $processed, int $total, ?array $result = null): void
    {
        Cache::put(self::key($userId), array_filter([
            'token' => $token,
            'status' => $status,
            'processed' => $processed,
            'total' => $total,
            'result' => $result,
        ], fn ($value) => $value !== null), self::TTL);
    }

    /**
     * @return array{token: string, status: string, processed: int, total: int, result?: array<string, mixed>}|null
     */
    public static function get(int $userId): ?array
    {
        return Cache::get(self::key($userId));
    }

    /**
     * @param  array{status: string}  $import
     */
    public static function isOver(array $import): bool
    {
        return in_array($import['status'], ['done', 'failed'], true);
    }

    public static function forget(int $userId): void
    {
        Cache::forget(self::key($userId));
    }

    private static function key(int $userId): string
    {
        return "import:running:{$userId}";
    }
}
