<?php

namespace App\Services;

use App\DTOs\AnimeData;
use App\Models\Anime;
use App\Models\Character;
use App\Models\Episode;
use App\Models\ExternalId;
use App\Models\Genre;
use App\Models\Person;
use App\Models\Studio;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class AnimeDataPersistenceService
{
    use DetectsConcurrencyErrors, DetectsLostConnections;

    /** Rows per INSERT: MySQL takes 65,535 values in one statement. */
    private const ROWS_PER_WRITE = 500;

    public function __construct(private readonly AiringScheduleStore $airings) {}

    /**
     * Persist a batch of raw AniList media items in a single transaction.
     *
     * A title that can't be stored is left out and logged, so it doesn't hold up the 49 others
     * and the pages after it (card 7127).
     *
     * @param  array<int, mixed>  $mediaItems  Raw AniList media arrays
     * @param  bool  $linksMatter  fail when the links between titles can't be kept for later, so a
     *                             sync job tries the page again (card 7135)
     * @return Collection<int, Anime> the stored titles, by AniList id
     */
    public function persistBatch(array $mediaItems, bool $linksMatter = false): Collection
    {
        $dtos = $this->readable($mediaItems);

        if ($dtos === []) {
            return new EloquentCollection;
        }

        $stored = $this->persistAll($dtos);

        // After the commit: a link must not go out for a title that was rolled back.
        $this->pushLinks(array_values(array_filter($dtos, fn (AnimeData $dto) => $stored->has($dto->anilist_id))), $linksMatter);

        return $stored;
    }

    /**
     * @param  list<AnimeData>  $dtos
     * @return Collection<int, Anime>
     */
    private function persistAll(array $dtos): Collection
    {
        try {
            return $this->persistTogether($dtos);
        } catch (\Throwable $e) {
            if ($this->isPassing($e)) {
                throw $e;
            }

            Log::warning('A batch of titles could not be stored together, trying them one by one', [
                'count' => count($dtos),
                'error' => $e->getMessage(),
            ]);

            return $this->persistOneByOne($dtos, $e);
        }
    }

    /**
     * @param  array<int, mixed>  $mediaItems
     * @return list<AnimeData>
     */
    private function readable(array $mediaItems): array
    {
        $dtos = [];

        foreach ($mediaItems as $media) {
            try {
                $dto = AnimeData::fromAniList(is_array($media) ? $media : []);
                $dtos[$dto->anilist_id] = $dto;
            } catch (\Throwable $e) {
                Log::error('Skipped a title from AniList that could not be read', [
                    'anilist_id' => is_array($media) ? ($media['id'] ?? null) : null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return array_values($dtos);
    }

    /**
     * @param  list<AnimeData>  $dtos
     * @return Collection<int, Anime>
     */
    private function persistOneByOne(array $dtos, \Throwable $reason): Collection
    {
        $stored = new EloquentCollection;

        foreach ($dtos as $dto) {
            try {
                $stored->put($dto->anilist_id, $this->persistDto($dto));
            } catch (\Throwable $e) {
                if ($this->isPassing($e)) {
                    throw $e;
                }

                Log::error('Skipped a title from AniList that could not be stored', [
                    'anilist_id' => $dto->anilist_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Not one of several: that is a fault here, not in the data.
        if ($stored->isEmpty() && count($dtos) > 1) {
            throw $reason;
        }

        return $stored;
    }

    /** A lost connection or a lock: the same titles can be stored in a moment. */
    private function isPassing(\Throwable $e): bool
    {
        return $this->causedByLostConnection($e) || $this->causedByConcurrencyError($e);
    }

    /**
     * @param  list<AnimeData>  $dtos
     * @return Collection<int, Anime>
     */
    private function persistTogether(array $dtos): Collection
    {
        return DB::transaction(function () use ($dtos) {
            $animeModels = $this->upsertAnimeBatch($dtos);
            $animeMap = $animeModels->pluck('id', 'anilist_id');

            $this->syncGenresBatch($dtos, $animeMap);
            $this->syncStudiosBatch($dtos, $animeMap);
            $this->syncCharactersBatch($dtos, $animeMap);
            $this->upsertAiringSchedulesBatch($dtos, $animeMap);
            $this->upsertEpisodesBatch($dtos, $animeMap);
            $this->upsertExternalIdsBatch($dtos, $animeMap);
            $this->invalidateCaches($dtos, $animeMap);

            return $animeModels;
        });
    }

    /**
     * Persist a single raw AniList media item.
     */
    public function persistSingle(array $mediaData): Anime
    {
        $dto = AnimeData::fromAniList($mediaData);
        $anime = $this->persistDto($dto);
        $this->pushLinks([$dto], false);

        return $anime;
    }

    private function persistDto(AnimeData $dto): Anime
    {
        $anime = DB::transaction(function () use ($dto) {
            $anime = $this->upsertSingleAnime($dto);

            $this->syncGenresForAnime($anime, $dto);
            $this->syncStudiosForAnime($anime, $dto);
            $this->syncCharactersForAnime($anime, $dto);
            $this->upsertAiringSchedulesForAnime($anime, $dto);
            $this->upsertEpisodesForAnime($anime, $dto);
            $this->upsertExternalIdsForAnime($anime, $dto);

            return $anime;
        });

        Cache::forget(Anime::pageCacheKey($anime->id));
        if ($dto->season && $dto->season_year) {
            Cache::forget("anime:seasonal:v2:{$dto->season_year}:{$dto->season}");
        }

        return $anime;
    }

    // ─── Batch operations ───────────────────────────────────────────────

    /**
     * @param  AnimeData[]  $dtos
     */
    private function upsertAnimeBatch(array $dtos): Collection
    {
        $rows = [];
        foreach ($dtos as $dto) {
            $rows[] = $this->animeAttributes($dto);
        }

        $rows = $this->withoutTakenMalIds($rows);
        $rows = $this->withKnownAdultFlag($rows);

        // Preserve admin-rewritten synopses: keep the existing DB value
        // for any anime whose synopsis_rewritten_at is set.
        $anilistIds = array_column($rows, 'anilist_id');
        $rewritten = Anime::whereIn('anilist_id', $anilistIds)
            ->whereNotNull('synopsis_rewritten_at')
            ->pluck('synopsis', 'anilist_id');

        if ($rewritten->isNotEmpty()) {
            foreach ($rows as &$row) {
                if ($rewritten->has($row['anilist_id'])) {
                    $row['synopsis'] = $rewritten->get($row['anilist_id']);
                    $row['synopsis_word_count'] = Anime::countSynopsisWords($row['synopsis']);
                }
            }
            unset($row);
        }

        Anime::upsert($rows, ['anilist_id'], array_keys($rows[0]));

        $anilistIds = array_column($rows, 'anilist_id');

        $models = Anime::whereIn('anilist_id', $anilistIds)->get()->keyBy('anilist_id');

        // Populate slugs for newly inserted anime (upsert bypasses model
        // events), as for studios and people. Without one a title has no
        // public page, and route('anime.show') throws (card 4505). An
        // existing slug is never changed, so URLs stay put.
        $models->filter(fn (Anime $anime) => ! $anime->slug)->each(function (Anime $anime) {
            $anime->slug = Anime::generateUniqueSlug($anime);
            $anime->saveQuietly();
        });

        return $models;
    }

    /**
     * A MyAnimeList id belongs to one title. When AniList gives it to two, the one that has it
     * keeps it, and only the other goes without (card 7127). Checked before the write: MySQL
     * would take the row with the same MyAnimeList id for the one to update.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withoutTakenMalIds(array $rows): array
    {
        $wanted = array_column($rows, 'mal_id');
        $owners = Anime::whereIn('mal_id', array_values(array_filter($wanted)))->pluck('anilist_id', 'mal_id')->all();

        foreach ($rows as &$row) {
            if ($row['mal_id'] === null) {
                continue;
            }

            $owner = $owners[$row['mal_id']] ??= $row['anilist_id'];
            if ($owner !== $row['anilist_id']) {
                Log::warning('Duplicate mal_id detected, set to null', [
                    'anilist_id' => $row['anilist_id'],
                    'mal_id' => $row['mal_id'],
                    'belongs_to_anilist_id' => $owner,
                ]);
                $row['mal_id'] = null;
            }
        }

        return $rows;
    }

    /**
     * When AniList doesn't say if a title is for adults, what we know stays. A title we don't
     * have counts as one until it does (card 7127).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function withKnownAdultFlag(array $rows): array
    {
        $unknown = array_column(array_filter($rows, fn (array $row) => $row['is_adult'] === null), 'anilist_id');
        if ($unknown === []) {
            return $rows;
        }

        $known = Anime::whereIn('anilist_id', $unknown)->pluck('is_adult', 'anilist_id');

        return array_map(fn (array $row) => [
            ...$row,
            'is_adult' => $row['is_adult'] ?? (bool) $known->get($row['anilist_id'], true),
        ], $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insertRows(string $table, array $rows): void
    {
        foreach (array_chunk($rows, self::ROWS_PER_WRITE) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    /**
     * @param  class-string<Model>  $model
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $uniqueBy
     * @param  list<string>  $update
     */
    private function upsertRows(string $model, array $rows, array $uniqueBy, array $update): void
    {
        foreach (array_chunk($rows, self::ROWS_PER_WRITE) as $chunk) {
            $model::upsert($chunk, $uniqueBy, $update);
        }
    }

    /**
     * @param  AnimeData[]  $dtos
     * @param  Collection<int, int>  $animeMap  anilist_id => anime.id
     */
    private function syncGenresBatch(array $dtos, Collection $animeMap): void
    {
        // Collect all unique genre names
        $allGenreNames = collect($dtos)
            ->flatMap(fn (AnimeData $dto) => collect($dto->genres)->pluck('name'))
            ->unique()
            ->values()
            ->all();

        if (empty($allGenreNames)) {
            return;
        }

        // Ensure all genres exist
        $existing = $this->genreIds($allGenreNames);

        // Build pivot rows, one per anime and genre (card 4394: AniList can
        // list a genre twice, which broke the insert and the whole batch).
        $pivotRows = [];
        foreach ($dtos as $dto) {
            $animeId = $animeMap->get($dto->anilist_id);
            if (! $animeId || empty($dto->genres)) {
                continue;
            }

            foreach ($dto->genres as $genre) {
                $genreId = $existing->get(mb_strtolower(trim((string) $genre->name)));
                if ($genreId) {
                    $pivotRows[$animeId.'-'.$genreId] = ['anime_id' => $animeId, 'genre_id' => $genreId];
                }
            }
        }
        $pivotRows = array_values($pivotRows);

        if (! empty($pivotRows)) {
            // Delete existing and re-insert for the batch
            $affectedAnimeIds = array_unique(array_column($pivotRows, 'anime_id'));
            DB::table('anime_genre')->whereIn('anime_id', $affectedAnimeIds)->delete();
            $this->insertRows('anime_genre', $pivotRows);
        }
    }

    /**
     * @param  AnimeData[]  $dtos
     * @param  Collection<int, int>  $animeMap
     */
    private function syncStudiosBatch(array $dtos, Collection $animeMap): void
    {
        // Collect all studios and upsert them
        $allStudios = collect($dtos)
            ->flatMap(fn (AnimeData $dto) => collect($dto->studios)->map(fn ($edge) => $edge->studio))
            ->unique(fn ($s) => $s->anilist_id)
            ->values();

        if ($allStudios->isEmpty()) {
            return;
        }

        $studioRows = $allStudios->map(fn ($s) => [
            'anilist_id' => $s->anilist_id,
            'name' => $s->name,
            'is_animation_studio' => $s->is_animation_studio,
            'website_url' => $s->website_url,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all();

        Studio::upsert($studioRows, ['anilist_id'], ['name', 'is_animation_studio', 'website_url', 'updated_at']);

        // Populate slugs for newly inserted studios (upsert bypasses model events)
        Studio::whereIn('anilist_id', $allStudios->pluck('anilist_id'))
            ->whereNull('slug')
            ->get()
            ->each(function (Studio $s) {
                $s->slug = Studio::generateUniqueSlug($s);
                $s->saveQuietly();
            });

        $studioMap = Studio::whereIn('anilist_id', $allStudios->pluck('anilist_id'))
            ->pluck('id', 'anilist_id');

        // Build pivot rows
        $pivotRows = [];
        foreach ($dtos as $dto) {
            $animeId = $animeMap->get($dto->anilist_id);
            if (! $animeId || empty($dto->studios)) {
                continue;
            }

            foreach ($dto->studios as $edge) {
                $studioId = $studioMap->get($edge->studio->anilist_id);
                if ($studioId) {
                    $pivotRows[] = [
                        'anime_id' => $animeId,
                        'studio_id' => $studioId,
                        'is_main' => $edge->is_main,
                    ];
                }
            }
        }

        if (! empty($pivotRows)) {
            // Deduplicate: AniList can list the same studio twice (as main + non-main).
            // Keep is_main=true when duplicates exist.
            $unique = [];
            foreach ($pivotRows as $row) {
                $key = $row['anime_id'].'-'.$row['studio_id'];
                if (! isset($unique[$key]) || $row['is_main']) {
                    $unique[$key] = $row;
                }
            }
            $pivotRows = array_values($unique);

            $affectedAnimeIds = array_unique(array_column($pivotRows, 'anime_id'));
            DB::table('anime_studio')->whereIn('anime_id', $affectedAnimeIds)->delete();
            $this->insertRows('anime_studio', $pivotRows);
        }
    }

    /**
     * @param  AnimeData[]  $dtos
     * @param  Collection<int, int>  $animeMap
     */
    private function syncCharactersBatch(array $dtos, Collection $animeMap): void
    {
        // Gather every unique character & person in the batch
        $characters = [];
        $people = [];
        foreach ($dtos as $dto) {
            foreach ($dto->characters as $edge) {
                $characters[$edge->character->anilist_id] = $edge->character;
                foreach ($edge->voice_actors as $va) {
                    $people[$va->person->anilist_id] = $va->person;
                }
            }
        }

        if (empty($characters) && empty($people)) {
            return;
        }

        // Upsert characters
        $characterIdMap = collect();
        if (! empty($characters)) {
            $characterRows = array_map(fn ($c) => [
                'anilist_id' => $c->anilist_id,
                'name_full' => $c->name_full,
                'name_native' => $c->name_native,
                'image_large' => $c->image_large,
                'image_medium' => $c->image_medium,
                'description' => $c->description,
                'gender' => $c->gender,
                'site_url' => $c->site_url,
                'created_at' => now(),
                'updated_at' => now(),
            ], array_values($characters));

            $this->upsertRows(
                Character::class,
                $characterRows,
                ['anilist_id'],
                ['name_full', 'name_native', 'image_large', 'image_medium', 'description', 'gender', 'site_url', 'updated_at'],
            );

            $characterIdMap = Character::whereIn('anilist_id', array_keys($characters))
                ->pluck('id', 'anilist_id');
        }

        // Upsert people (VAs) then backfill slugs
        $personIdMap = collect();
        if (! empty($people)) {
            $personRows = array_map(fn ($p) => [
                'anilist_id' => $p->anilist_id,
                'name_full' => $p->name_full,
                'name_native' => $p->name_native,
                'image_large' => $p->image_large,
                'image_medium' => $p->image_medium,
                'gender' => $p->gender,
                'birthdate' => $p->birthdate,
                'site_url' => $p->site_url,
                'created_at' => now(),
                'updated_at' => now(),
            ], array_values($people));

            $this->upsertRows(
                Person::class,
                $personRows,
                ['anilist_id'],
                ['name_full', 'name_native', 'image_large', 'image_medium', 'gender', 'birthdate', 'site_url', 'updated_at'],
            );

            // Populate slugs for newly inserted people (upsert bypasses model events)
            Person::whereIn('anilist_id', array_keys($people))
                ->whereNull('slug')
                ->get()
                ->each(function (Person $p) {
                    $p->slug = Person::generateUniqueSlug($p);
                    $p->saveQuietly();
                });

            $personIdMap = Person::whereIn('anilist_id', array_keys($people))
                ->pluck('id', 'anilist_id');
        }

        // Build anime_character + character_voice_actor pivot rows
        $animeCharacterRows = [];
        $voiceActorRows = [];
        $affectedAnimeIds = [];

        foreach ($dtos as $dto) {
            $animeId = $animeMap->get($dto->anilist_id);
            if (! $animeId || empty($dto->characters)) {
                continue;
            }
            $affectedAnimeIds[$animeId] = true;

            foreach ($dto->characters as $edge) {
                $characterId = $characterIdMap->get($edge->character->anilist_id);
                if (! $characterId) {
                    continue;
                }

                $animeCharacterRows[$animeId.'-'.$characterId] = [
                    'anime_id' => $animeId,
                    'character_id' => $characterId,
                    'role' => $edge->role,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                foreach ($edge->voice_actors as $va) {
                    $personId = $personIdMap->get($va->person->anilist_id);
                    if (! $personId) {
                        continue;
                    }

                    $key = "{$animeId}-{$characterId}-{$personId}-{$va->language}";
                    $voiceActorRows[$key] = [
                        'anime_id' => $animeId,
                        'character_id' => $characterId,
                        'person_id' => $personId,
                        'language' => $va->language,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
        }

        if (! empty($affectedAnimeIds)) {
            $ids = array_keys($affectedAnimeIds);
            DB::table('anime_character')->whereIn('anime_id', $ids)->delete();
            DB::table('character_voice_actor')->whereIn('anime_id', $ids)->delete();
        }

        $this->insertRows('anime_character', array_values($animeCharacterRows));
        $this->insertRows('character_voice_actor', array_values($voiceActorRows));
    }

    /**
     * @param  AnimeData[]  $dtos
     * @param  Collection<int, int>  $animeMap
     */
    private function upsertAiringSchedulesBatch(array $dtos, Collection $animeMap): void
    {
        $rows = [];
        foreach ($dtos as $dto) {
            $animeId = $animeMap->get($dto->anilist_id);
            if (! $animeId || empty($dto->airing_schedules)) {
                continue;
            }

            foreach ($dto->airing_schedules as $s) {
                $rows[] = [
                    'anime_id' => $animeId,
                    'anilist_airing_id' => $s->anilist_airing_id,
                    'episode' => $s->episode,
                    'airs_at' => $s->airs_at,
                    'time_until_airing' => $s->time_until_airing,
                ];
            }
        }

        $this->airings->store($rows);
    }

    /**
     * @param  AnimeData[]  $dtos
     * @param  Collection<int, int>  $animeMap
     */
    private function upsertEpisodesBatch(array $dtos, Collection $animeMap): void
    {
        $rows = [];
        foreach ($dtos as $dto) {
            $animeId = $animeMap->get($dto->anilist_id);
            if (! $animeId || empty($dto->episodes_data)) {
                continue;
            }

            foreach ($dto->episodes_data as $ep) {
                $rows[] = [
                    'anime_id' => $animeId,
                    'number' => $ep->number,
                    'title' => $ep->title,
                    'description' => null,
                    'thumbnail_url' => $ep->thumbnail_url,
                    'air_date' => $ep->air_date,
                    'runtime_minutes' => $ep->runtime_minutes,
                    'score' => $ep->score,
                    'anilist_airing_id' => $ep->anilist_airing_id,
                    'site_url' => $ep->site_url,
                    'source_site' => $ep->source_site,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        $this->upsertRows(
            Episode::class,
            $rows,
            ['anime_id', 'number'],
            ['title', 'thumbnail_url', 'air_date', 'runtime_minutes', 'anilist_airing_id', 'site_url', 'source_site', 'updated_at'],
        );
    }

    /**
     * @param  AnimeData[]  $dtos
     * @param  Collection<int, int>  $animeMap
     */
    private function upsertExternalIdsBatch(array $dtos, Collection $animeMap): void
    {
        $rows = [];
        foreach ($dtos as $dto) {
            $animeId = $animeMap->get($dto->anilist_id);
            if (! $animeId || empty($dto->external_links)) {
                continue;
            }

            foreach ($dto->external_links as $link) {
                $rows[] = [
                    'anime_id' => $animeId,
                    'platform' => $link->platform,
                    'external_id' => null,
                    'url' => $link->url,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        $this->upsertRows(ExternalId::class, $rows, ['anime_id', 'platform'], ['url', 'updated_at']);
    }

    /**
     * @param  list<AnimeData>  $dtos
     */
    private function pushLinks(array $dtos, bool $matter): void
    {
        try {
            $this->pushPendingRelations($dtos);
            $this->pushPendingRecommendations($dtos);
        } catch (\Throwable $e) {
            Log::error('Could not keep the links between titles for later', ['titles' => count($dtos), 'error' => $e->getMessage()]);

            if ($matter) {
                throw $e;
            }
        }
    }

    /**
     * @param  AnimeData[]  $dtos
     */
    private function pushPendingRelations(array $dtos): void
    {
        $pendingRelations = [];
        foreach ($dtos as $dto) {
            foreach ($dto->relations as $r) {
                $pendingRelations[] = json_encode([
                    'from_anilist_id' => $dto->anilist_id,
                    'to_anilist_id' => $r->related_anilist_id,
                    'relation_type' => $r->relation_type,
                ]);
            }
        }

        if (! empty($pendingRelations)) {
            Redis::rpush('sync:pending_relations', ...$pendingRelations);
        }
    }

    /**
     * Stash recommendations into Redis for deferred resolution. The recommended
     * anime may not yet exist locally when its source is first synced (AniList
     * returns recommendations that point to arbitrary media ids), so we resolve
     * anilist_id -> internal id after the sync sweep finishes.
     *
     * @param  AnimeData[]  $dtos
     */
    private function pushPendingRecommendations(array $dtos): void
    {
        $pending = [];
        foreach ($dtos as $dto) {
            foreach ($dto->recommendations as $r) {
                $pending[] = json_encode([
                    'from_anilist_id' => $dto->anilist_id,
                    'to_anilist_id' => $r->recommended_anilist_id,
                    'anilist_recommendation_id' => $r->anilist_recommendation_id,
                    'rating' => $r->rating,
                ]);
            }
        }

        if (! empty($pending)) {
            Redis::rpush('sync:pending_recommendations', ...$pending);
        }
    }

    /**
     * @param  AnimeData[]  $dtos
     * @param  Collection<int, int>  $animeMap
     */
    private function invalidateCaches(array $dtos, Collection $animeMap): void
    {
        foreach ($dtos as $dto) {
            $animeId = $animeMap->get($dto->anilist_id);
            if ($animeId) {
                Cache::forget(Anime::pageCacheKey($animeId));
            }
            if ($dto->season && $dto->season_year) {
                Cache::forget("anime:seasonal:v2:{$dto->season_year}:{$dto->season}");
            }
        }
    }

    // ─── Single-item operations (for persistSingle) ─────────────────────

    private function upsertSingleAnime(AnimeData $dto): Anime
    {
        [$attributes] = $this->withKnownAdultFlag([$this->animeAttributes($dto)]);
        unset($attributes['anilist_id']);

        // Preserve admin-rewritten synopses on re-sync.
        $existing = Anime::where('anilist_id', $dto->anilist_id)
            ->whereNotNull('synopsis_rewritten_at')
            ->first(['synopsis']);
        if ($existing) {
            unset($attributes['synopsis'], $attributes['synopsis_word_count']);
        }

        try {
            return Anime::updateOrCreate(
                ['anilist_id' => $dto->anilist_id],
                $attributes,
            );
        } catch (UniqueConstraintViolationException $e) {
            if (str_contains($e->getMessage(), 'mal_id')) {
                $attributes['mal_id'] = null;
                Log::warning('Duplicate mal_id detected, set to null', [
                    'anilist_id' => $dto->anilist_id,
                    'mal_id' => $dto->mal_id,
                ]);

                return Anime::updateOrCreate(
                    ['anilist_id' => $dto->anilist_id],
                    $attributes,
                );
            }

            throw $e;
        }
    }

    private function syncGenresForAnime(Anime $anime, AnimeData $dto): void
    {
        if (empty($dto->genres)) {
            return;
        }

        $genreIds = $this->genreIds(collect($dto->genres)->pluck('name')->all());

        $anime->genres()->sync($genreIds->values()->unique()->all());
    }

    /**
     * Genre ids keyed by lower-case name, creating the missing genres once.
     *
     * Card 4394: AniList can list the same genre twice for one anime, and
     * MySQL compares names case-insensitively, so names are matched on
     * their lower-case form and every name is inserted at most once.
     *
     * @param  array<int, string>  $names
     * @return Collection<string, int>
     */
    private function genreIds(array $names): Collection
    {
        $unique = collect($names)
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn (string $name) => $name !== '')
            ->unique(fn (string $name) => mb_strtolower($name))
            ->values();

        if ($unique->isEmpty()) {
            return collect();
        }

        // LOWER() so SQLite (tests) matches like MySQL's case-insensitive collation.
        $lookup = fn () => Genre::whereIn(DB::raw('LOWER(name)'), $unique->map(fn (string $name) => mb_strtolower($name))->all())
            ->get(['id', 'name'])
            ->mapWithKeys(fn (Genre $genre) => [mb_strtolower($genre->name) => $genre->id]);

        $existing = $lookup();
        $missing = $unique->reject(fn (string $name) => $existing->has(mb_strtolower($name)));

        if ($missing->isNotEmpty()) {
            Genre::insert($missing->map(fn (string $name) => [
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ])->values()->all());
            $existing = $lookup();
        }

        return $existing;
    }

    private function syncStudiosForAnime(Anime $anime, AnimeData $dto): void
    {
        if (empty($dto->studios)) {
            return;
        }

        $studioSync = [];
        foreach ($dto->studios as $edge) {
            $studio = Studio::updateOrCreate(
                ['anilist_id' => $edge->studio->anilist_id],
                [
                    'name' => $edge->studio->name,
                    'is_animation_studio' => $edge->studio->is_animation_studio,
                    'website_url' => $edge->studio->website_url,
                ],
            );
            $studioSync[$studio->id] = ['is_main' => $edge->is_main];
        }

        $anime->studios()->sync($studioSync);
    }

    private function syncCharactersForAnime(Anime $anime, AnimeData $dto): void
    {
        if (empty($dto->characters)) {
            return;
        }

        $animeCharacterRows = [];
        $voiceActorRows = [];

        foreach ($dto->characters as $edge) {
            $character = Character::updateOrCreate(
                ['anilist_id' => $edge->character->anilist_id],
                [
                    'name_full' => $edge->character->name_full,
                    'name_native' => $edge->character->name_native,
                    'image_large' => $edge->character->image_large,
                    'image_medium' => $edge->character->image_medium,
                    'description' => $edge->character->description,
                    'gender' => $edge->character->gender,
                    'site_url' => $edge->character->site_url,
                ],
            );

            $animeCharacterRows[$character->id] = [
                'anime_id' => $anime->id,
                'character_id' => $character->id,
                'role' => $edge->role,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            foreach ($edge->voice_actors as $va) {
                $person = Person::updateOrCreate(
                    ['anilist_id' => $va->person->anilist_id],
                    [
                        'name_full' => $va->person->name_full,
                        'name_native' => $va->person->name_native,
                        'image_large' => $va->person->image_large,
                        'image_medium' => $va->person->image_medium,
                        'gender' => $va->person->gender,
                        'birthdate' => $va->person->birthdate,
                        'site_url' => $va->person->site_url,
                    ],
                );

                $key = "{$character->id}-{$person->id}-{$va->language}";
                $voiceActorRows[$key] = [
                    'anime_id' => $anime->id,
                    'character_id' => $character->id,
                    'person_id' => $person->id,
                    'language' => $va->language,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        DB::table('anime_character')->where('anime_id', $anime->id)->delete();
        DB::table('character_voice_actor')->where('anime_id', $anime->id)->delete();

        $this->insertRows('anime_character', array_values($animeCharacterRows));
        $this->insertRows('character_voice_actor', array_values($voiceActorRows));
    }

    private function upsertAiringSchedulesForAnime(Anime $anime, AnimeData $dto): void
    {
        $this->airings->store(array_values(array_map(fn ($s) => [
            'anime_id' => $anime->id,
            'anilist_airing_id' => $s->anilist_airing_id,
            'episode' => $s->episode,
            'airs_at' => $s->airs_at,
            'time_until_airing' => $s->time_until_airing,
        ], $dto->airing_schedules)));
    }

    private function upsertEpisodesForAnime(Anime $anime, AnimeData $dto): void
    {
        if (empty($dto->episodes_data)) {
            return;
        }

        $rows = array_map(fn ($ep) => [
            'anime_id' => $anime->id,
            'number' => $ep->number,
            'title' => $ep->title,
            'description' => null,
            'thumbnail_url' => $ep->thumbnail_url,
            'air_date' => $ep->air_date,
            'runtime_minutes' => $ep->runtime_minutes,
            'score' => $ep->score,
            'anilist_airing_id' => $ep->anilist_airing_id,
            'site_url' => $ep->site_url,
            'source_site' => $ep->source_site,
            'created_at' => now(),
            'updated_at' => now(),
        ], $dto->episodes_data);

        $this->upsertRows(
            Episode::class,
            $rows,
            ['anime_id', 'number'],
            ['title', 'thumbnail_url', 'air_date', 'runtime_minutes', 'anilist_airing_id', 'site_url', 'source_site', 'updated_at'],
        );
    }

    private function upsertExternalIdsForAnime(Anime $anime, AnimeData $dto): void
    {
        if (empty($dto->external_links)) {
            return;
        }

        $rows = array_map(fn ($link) => [
            'anime_id' => $anime->id,
            'platform' => $link->platform,
            'external_id' => null,
            'url' => $link->url,
            'created_at' => now(),
            'updated_at' => now(),
        ], $dto->external_links);

        ExternalId::upsert(
            $rows,
            ['anime_id', 'platform'],
            ['url', 'updated_at'],
        );
    }

    // ─── Helpers ────────────────────────────────────────────────────────

    private function animeAttributes(AnimeData $dto): array
    {
        return [
            'anilist_id' => $dto->anilist_id,
            'mal_id' => $dto->mal_id,
            'title_romaji' => $dto->title_romaji,
            'title_english' => $dto->title_english,
            'title_native' => $dto->title_native,
            'title_synonyms' => json_encode($dto->title_synonyms),
            // Upserts bypass model events, so the search text is built here too.
            'search_text' => Anime::buildSearchText($dto->title_romaji, $dto->title_english, $dto->title_native, $dto->title_synonyms),
            'format' => $dto->format,
            'status' => $dto->status,
            'season' => $dto->season,
            'season_year' => $dto->season_year,
            'source' => $dto->source,
            'episodes' => $dto->episodes,
            'duration' => $dto->duration,
            'episode_count_unknown' => $dto->episode_count_unknown,
            'aired_from' => $dto->aired_from,
            'aired_to' => $dto->aired_to,
            'aired_from_precision' => $dto->aired_from_precision,
            'aired_to_precision' => $dto->aired_to_precision,
            'synopsis' => $dto->synopsis,
            // Upserts bypass model events, so the count is computed here too.
            'synopsis_word_count' => Anime::countSynopsisWords($dto->synopsis),
            'cover_image_large' => $dto->cover_image_large,
            'cover_image_medium' => $dto->cover_image_medium,
            'cover_image_color' => $dto->cover_image_color,
            'banner_image' => $dto->banner_image,
            'trailer_url' => $dto->trailer_url,
            'average_score' => $dto->average_score,
            'mean_score' => $dto->mean_score,
            'popularity' => $dto->popularity,
            'trending' => $dto->trending,
            'favourites' => $dto->favourites,
            'is_adult' => $dto->is_adult,
            'anilist_updated_at' => $dto->anilist_updated_at,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
