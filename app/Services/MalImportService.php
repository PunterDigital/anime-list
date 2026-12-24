<?php

namespace App\Services;

use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;

class MalImportService
{
    private static function cacheKey(int $userId, string $token): string
    {
        return "mal_import:{$userId}:{$token}";
    }

    /**
     * Parse a MAL date string, returning null for invalid/partial dates.
     * MAL uses "0000-00-00" for unset and partial dates like "2023-00-00".
     */
    private static function parseMalDate(string $date): ?string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $part) === 1
            && checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $date : null;
    }

    /** The largest XML parsed, after decompressing (a MAL entry is about 1 KB). */
    public const MAX_XML_BYTES = 50 * 1024 * 1024;

    /** MAX_XML_BYTES, smaller in tests. */
    public int $maxXmlBytes = self::MAX_XML_BYTES;

    private const WHICH_FILE = 'Choose the .xml or .xml.gz file you exported from MyAnimeList.';

    private const MAX_PREVIEW_ROWS = 5000;

    public const STATE_NEW = 'new';

    public const STATE_ON_LIST = 'on_list';

    /** Not in our catalogue yet: the import asks AniList. */
    public const STATE_LOOK_UP = 'look_up';

    /** No MyAnimeList id in the file, so there is nothing to look up. */
    public const STATE_NOT_FOUND = 'not_found';

    private const STATES = [self::STATE_NEW, self::STATE_ON_LIST, self::STATE_LOOK_UP, self::STATE_NOT_FOUND];

    private const STATUS_MAP = [
        'Watching' => UserAnimeList::STATUS_WATCHING,
        'Completed' => UserAnimeList::STATUS_COMPLETED,
        'On-Hold' => UserAnimeList::STATUS_ON_HOLD,
        'Dropped' => UserAnimeList::STATUS_DROPPED,
        'Plan to Watch' => UserAnimeList::STATUS_PLAN_TO_WATCH,
    ];

    public function parse(string $xmlPath, int $userId): array
    {
        $content = file_get_contents($xmlPath);

        if ($content === false || trim($content) === '') {
            throw new \InvalidArgumentException('This file is empty. '.self::WHICH_FILE);
        }

        // Decompress gzip if needed (MAL exports as .xml.gz). The output is capped:
        // a 10 MB upload could otherwise inflate to gigabytes (card 5529).
        if (str_starts_with($content, "\x1f\x8b")) {
            $content = @gzdecode($content, $this->maxXmlBytes + 1);
            if ($content === false) {
                throw new \InvalidArgumentException('The uploaded gzip file could not be decompressed, or it is over 50 MB unzipped.');
            }
        }

        if (strlen($content) > $this->maxXmlBytes) {
            throw new \InvalidArgumentException('The list file is too large to import (50 MB at most unzipped).');
        }

        $content = preg_replace('/<!DOCTYPE[^>]*>/i', '', $content);
        $previousValue = libxml_use_internal_errors(true);

        try {
            $xml = new SimpleXMLElement($content, LIBXML_NOWARNING);
        } catch (\Exception $e) {
            libxml_clear_errors();
            libxml_use_internal_errors($previousValue);
            throw new \InvalidArgumentException("This isn't a list file. ".self::WHICH_FILE);
        }

        libxml_use_internal_errors($previousValue);

        if ($xml->getName() !== 'myanimelist') {
            throw new \InvalidArgumentException("This XML file isn't a MyAnimeList export. ".self::WHICH_FILE);
        }

        if (count($xml->anime) === 0) {
            throw new \InvalidArgumentException(count($xml->manga) > 0
                ? 'This is a manga list. AniTrack only keeps anime: choose "Anime List" when you export from MyAnimeList.'
                : 'There are no anime in this file, so there is nothing to import.');
        }

        $entries = [];
        foreach ($xml->anime as $anime) {
            $malStatus = html_entity_decode((string) $anime->my_status);
            $status = self::STATUS_MAP[$malStatus] ?? UserAnimeList::STATUS_PLAN_TO_WATCH;

            $malScore = (int) $anime->my_score;
            $score = $malScore > 0 ? min($malScore, 10) : 0;

            $startDate = self::parseMalDate((string) $anime->my_start_date);
            $finishDate = self::parseMalDate((string) $anime->my_finish_date);

            $entries[] = [
                'mal_id' => (int) $anime->series_animedb_id ?: null,
                'title' => html_entity_decode((string) $anime->series_title),
                'status' => $status,
                'score' => $score,
                'progress' => max(0, (int) $anime->my_watched_episodes),
                'started_at' => $startDate,
                'completed_at' => $finishDate,
                'notes' => self::parseNotes((string) $anime->my_comments),
            ];
        }

        $token = Str::uuid()->toString();
        Cache::put(self::cacheKey($userId, $token), $entries, 1800);

        $states = $this->states($entries, $userId);
        $counts = array_count_values($states) + array_fill_keys(self::STATES, 0);

        return [
            'token' => $token,
            // The counts cover the whole file; the rows stop at a number no real list reaches.
            'entries' => array_map(
                fn (array $entry, string $state) => [
                    'title' => $entry['title'],
                    'status' => $entry['status'],
                    'score' => $entry['score'],
                    'progress' => $entry['progress'],
                    'state' => $state,
                ],
                array_slice($entries, 0, self::MAX_PREVIEW_ROWS),
                array_slice($states, 0, self::MAX_PREVIEW_ROWS),
            ),
            'counts' => $counts,
            'total' => count($entries),
        ];
    }

    /** A note as our own form would accept it, or null. */
    private static function parseNotes(string $comments): ?string
    {
        $notes = trim($comments);

        return $notes === '' ? null : mb_substr($notes, 0, UserAnimeList::MAX_NOTES_LENGTH);
    }

    /**
     * What importing would do with each entry (card 6678).
     *
     * @param  list<array{mal_id: int|null}>  $entries
     * @return list<string> one of STATES per entry
     */
    private function states(array $entries, int $userId): array
    {
        $malIds = array_values(array_unique(array_filter(array_column($entries, 'mal_id'))));
        $animeIds = $this->animeIdsByMalId($malIds);
        $onList = UserAnimeList::where('user_id', $userId)->pluck('anime_id')->flip();

        return array_map(fn (array $entry) => match (true) {
            ! $entry['mal_id'] => self::STATE_NOT_FOUND,
            ! $animeIds->has($entry['mal_id']) => self::STATE_LOOK_UP,
            $onList->has($animeIds->get($entry['mal_id'])) => self::STATE_ON_LIST,
            default => self::STATE_NEW,
        }, $entries);
    }

    /**
     * @param  list<int>  $malIds
     * @return Collection<int, int> mal_id => anime.id
     */
    private function animeIdsByMalId(array $malIds): Collection
    {
        return collect($malIds)
            ->chunk(1000)
            ->reduce(
                fn (Collection $map, Collection $chunk) => $map->union(Anime::whereIn('mal_id', $chunk->all())->pluck('id', 'mal_id')),
                collect(),
            );
    }

    public function getPreview(int $userId, string $token): ?array
    {
        return Cache::get(self::cacheKey($userId, $token));
    }

    /**
     * A queued import may wait longer than the half hour a preview is kept for.
     *
     * @param  list<array<string, mixed>>  $entries
     */
    public function keepPreview(int $userId, string $token, array $entries): void
    {
        Cache::put(self::cacheKey($userId, $token), $entries, 7200);
    }

    public function forgetPreview(int $userId, string $token): void
    {
        Cache::forget(self::cacheKey($userId, $token));
    }

    /**
     * MAL ids in a preview that have no anime in the catalogue yet.
     *
     * @param  array<int, array{mal_id: int|null}>  $entries
     * @return list<int>
     */
    public function missingMalIds(array $entries): array
    {
        $malIds = array_values(array_unique(array_filter(array_column($entries, 'mal_id'))));

        return array_values(array_diff($malIds, $this->animeIdsByMalId($malIds)->keys()->all()));
    }

    public function processEntries(User $user, string $token, bool $overwrite): array
    {
        $entries = $this->getPreview($user->id, $token);

        if ($entries === null) {
            throw new \RuntimeException('Import session expired. Please upload the file again.');
        }

        $result = $this->importEntries($user, $entries, $overwrite);

        $this->forgetPreview($user->id, $token);

        return $result;
    }

    /**
     * Writes a preview to the list, in the request for a small one and in ProcessMalImport for
     * the rest.
     *
     * Titles on the list are left alone unless `$overwrite`. Then the file's values replace
     * theirs, except that an empty score, date or note keeps what is there (card 6678).
     *
     * @param  list<array<string, mixed>>  $entries
     * @param  (callable(string, int): void)|null  $onProgress  gets 'fetching' or 'processing', and how many are done
     * @return array{imported: int, updated: int, skipped: int, errors: int, total: int, skipped_titles: list<string>, not_found: list<array{mal_id: int|null, title: string}>, failed: list<string>}
     */
    public function importEntries(User $user, array $entries, bool $overwrite, ?callable $onProgress = null): array
    {
        $malIds = array_values(array_unique(array_filter(array_column($entries, 'mal_id'))));
        $animeMap = $this->animeIdsByMalId($malIds);

        $missingMalIds = array_values(array_diff($malIds, $animeMap->keys()->all()));
        if ($missingMalIds !== []) {
            $onProgress && $onProgress('fetching', 0);
            $animeMap = $this->fetchAndPersistMissing($missingMalIds, $animeMap);
        }

        $existing = $user->animeList()->pluck('status', 'anime_id');

        $imported = 0;
        $updated = 0;
        $skippedTitles = [];
        $notFound = [];
        $failed = [];

        foreach (array_chunk($entries, 50) as $index => $chunk) {
            foreach ($chunk as $entry) {
                $animeId = $entry['mal_id'] ? $animeMap->get($entry['mal_id']) : null;

                if ($animeId === null) {
                    $notFound[] = ['mal_id' => $entry['mal_id'], 'title' => $entry['title']];

                    continue;
                }

                $isOnList = $existing->has($animeId);

                if ($isOnList && ! $overwrite) {
                    $skippedTitles[] = $entry['title'];

                    continue;
                }

                try {
                    $this->write($user, $animeId, $entry, $existing->get($animeId));
                    $imported++;
                    $updated += $isOnList ? 1 : 0;
                } catch (QueryException $e) {
                    Log::warning('MAL import: DB error for entry', [
                        'mal_id' => $entry['mal_id'],
                        'title' => $entry['title'],
                        'error' => $e->getMessage(),
                    ]);
                    $failed[] = $entry['title'];
                }
            }

            $onProgress && $onProgress('processing', min(count($entries), ($index + 1) * 50));
        }

        if ($notFound !== []) {
            Log::info('MAL import: unmatched anime', [
                'user_id' => $user->id,
                'count' => count($notFound),
                'entries' => $notFound,
            ]);
        }

        return [
            // Everything written; `updated` is the part that was on the list before.
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => count($skippedTitles),
            'errors' => count($notFound) + count($failed),
            'total' => count($entries),
            'skipped_titles' => $skippedTitles,
            'not_found' => $notFound,
            'failed' => $failed,
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  string|null  $currentStatus  null when the title isn't on the list
     */
    private function write(User $user, int $animeId, array $entry, ?string $currentStatus): void
    {
        $status = $entry['status'];

        // MyAnimeList can't say "ready to watch" (we export it as "Plan to Watch"), so its
        // "Plan to Watch" doesn't undo it (card 6603).
        if ($status === UserAnimeList::STATUS_PLAN_TO_WATCH && $currentStatus === UserAnimeList::STATUS_READY_TO_WATCH) {
            $status = $currentStatus;
        }

        $optional = [
            'score' => $entry['score'],
            'started_at' => $entry['started_at'],
            'completed_at' => $entry['completed_at'],
            'notes' => $entry['notes'] ?? null,
        ];

        // A title that was removed earlier starts again from the file, blanks included.
        if ($currentStatus !== null) {
            $optional = array_filter($optional);
        }

        $listEntry = UserAnimeList::withTrashed()->updateOrCreate(
            ['user_id' => $user->id, 'anime_id' => $animeId],
            ['status' => $status, 'progress' => $entry['progress'], ...$optional],
        );

        if ($listEntry->trashed()) {
            $listEntry->restore();
        }
    }

    /**
     * Fetch missing anime from AniList by MAL IDs and persist them.
     *
     * @return Collection<int, int> Updated mal_id => anime.id map
     */
    public function fetchAndPersistMissing(array $missingMalIds, Collection $animeMap): Collection
    {
        $client = app(AniListClient::class);
        $persistence = app(AnimeDataPersistenceService::class);

        $uniqueMalIds = array_values(array_unique($missingMalIds));
        $totalFetched = 0;

        Log::info('MAL import: fetching missing anime from AniList', [
            'missing_count' => count($uniqueMalIds),
        ]);

        foreach (array_chunk($uniqueMalIds, 50) as $chunkIndex => $chunk) {
            try {
                foreach ($client->paginatedQuery(
                    AniListQueryBuilder::animeByMalIds(),
                    ['malIds' => $chunk],
                    perPage: 50,
                ) as $pageData) {
                    $mediaItems = $pageData['media'] ?? [];
                    if (! empty($mediaItems)) {
                        $totalFetched += count($mediaItems);
                        $persistence->persistBatch($mediaItems);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to fetch missing anime from AniList during import', [
                    'chunk_index' => $chunkIndex,
                    'chunk_size' => count($chunk),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Generate slugs for newly fetched anime (upsert bypasses Eloquent events)
        Anime::whereIn('mal_id', $uniqueMalIds)->whereNull('slug')->each(function (Anime $anime) {
            $anime->slug = Anime::generateUniqueSlug($anime);
            $anime->saveQuietly();
        });

        $newlyFound = Anime::whereIn('mal_id', $uniqueMalIds)->pluck('id', 'mal_id');

        Log::info('MAL import: AniList fetch complete', [
            'requested' => count($uniqueMalIds),
            'fetched_from_api' => $totalFetched,
            'matched_in_db' => $newlyFound->count(),
            'still_missing' => count($uniqueMalIds) - $newlyFound->count(),
        ]);

        return $newlyFound->union($animeMap);
    }
}
