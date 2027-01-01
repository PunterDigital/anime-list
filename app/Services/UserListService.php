<?php

namespace App\Services;

use App\Http\Resources\ListPageEntryResource;
use App\Models\Anime;
use App\Models\User;
use App\Models\UserAnimeList;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserListService
{
    public function getListForPage(User $user): array
    {
        $entries = $user->animeList()
            ->with(['anime:id,slug,title_romaji,title_english,format,episodes,cover_image_large,cover_image_medium,cover_image_color,average_score,status as anime_status'])
            ->with(['anime.genres'])
            ->get();

        $counts = $user->animeList()
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        return [
            'entries' => ListPageEntryResource::collection($entries),
            'counts' => $counts,
            // The export is made for MyAnimeList, so it can only hold titles MyAnimeList has (card 7127).
            'not_exported' => $user->animeList()->whereHas('anime', fn ($anime) => $anime->whereNull('mal_id'))->count(),
        ];
    }

    /**
     * Home's "Continue watching" row (card 6679): the last ones someone changed.
     *
     * @return list<array<string, mixed>>
     */
    public function continueWatching(User $user, int $limit = 12): array
    {
        $entries = $user->animeList()
            ->where('status', UserAnimeList::STATUS_WATCHING)
            ->whereHas('anime', fn ($anime) => $anime->visible())
            ->with(['anime:id,slug,title_romaji,title_english,format,episodes,cover_image_large,cover_image_medium,cover_image_color,average_score'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return ListPageEntryResource::collection($entries)->resolve();
    }

    /** Titles of a public list that go out at once (card 7112). The page asks for the rest. */
    public const PUBLIC_LIST_PAGE = 500;

    /**
     * The entries anyone may see. Signed-out viewers don't get titles an
     * admin marked NSFW (card 4198). Only the owner still gets titles that are
     * off the site: AniList's adult ones and the ones an admin hid (card 7143).
     * The counts leave out the same ones.
     */
    private function publicEntries(User $user, ?User $viewer): HasMany
    {
        return $user->animeList()
            ->where('is_private', false)
            ->unless($viewer?->is($user), fn ($q) => $q->whereHas('anime', fn ($anime) => $anime->onSite()->when($viewer === null, fn ($a) => $a->safeForWork())));
    }

    /** One page of a public list, the last changed first. */
    public function publicListPage(User $user, ?User $viewer, int $page): AnonymousResourceCollection
    {
        return ListPageEntryResource::collection(
            $this->publicEntries($user, $viewer)
                ->with(['anime:id,slug,title_romaji,title_english,format,episodes,cover_image_large,cover_image_medium,cover_image_color,average_score,status as anime_status'])
                ->with(['anime.genres'])
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->forPage($page, self::PUBLIC_LIST_PAGE)
                ->get(),
        );
    }

    public function getPublicListForPage(User $user, ?User $viewer = null): array
    {
        $counts = $this->publicEntries($user, $viewer)
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        return [
            'entries' => $this->publicListPage($user, $viewer, 1),
            'counts' => $counts,
        ];
    }

    public function store(User $user, array $data): UserAnimeList
    {
        $data['score'] = $data['score'] ?? 0;
        $data['progress'] = $data['progress'] ?? 0;

        // If creating as "watching" and no start date was supplied, default to today.
        if (
            ($data['status'] ?? null) === UserAnimeList::STATUS_WATCHING
            && empty($data['started_at'])
            && empty($data['completed_at'])
        ) {
            $data['started_at'] = now();
        }

        // The DB has a hard unique(user_id, anime_id) constraint that doesn't
        // account for soft-deletes. If a user previously removed this anime
        // from their list, the trashed row still blocks a fresh insert — so
        // restore and overwrite it instead of attempting a duplicate insert.
        $trashed = $user->animeList()
            ->onlyTrashed()
            ->where('anime_id', $data['anime_id'])
            ->first();

        if ($trashed) {
            // Treat a re-add as a fresh entry: wipe prior progress/score/notes
            // etc. so stale data from the removed entry doesn't leak through.
            $trashed->restore();
            $trashed->forceFill([
                'status' => $data['status'],
                'score' => $data['score'] ?? 0,
                'progress' => $data['progress'] ?? 0,
                'rewatch_count' => 0,
                'started_at' => $data['started_at'] ?? null,
                'completed_at' => $data['completed_at'] ?? null,
                'notes' => $data['notes'] ?? null,
                'tags' => $data['tags'] ?? null,
                'is_private' => $data['is_private'] ?? false,
                'is_rewatching' => false,
            ])->save();
            $entry = $trashed;
        } else {
            $entry = $user->animeList()->create($data);
        }

        $entry->load('anime');

        // Adding always sends a status. On Hold and Dropped are kept as picked, also with every
        // episode watched; the others mean "I'm done" then.
        $keepStatus = in_array($entry->status, [UserAnimeList::STATUS_ON_HOLD, UserAnimeList::STATUS_DROPPED], true);

        return $this->applyAutoComplete($entry, raised: $entry->progress > 0 && ! $keepStatus);
    }

    public function update(UserAnimeList $entry, array $data): UserAnimeList
    {
        if (array_key_exists('score', $data)) {
            $data['score'] = $data['score'] ?? 0;
        }

        $before = $entry->status;
        $notStarted = in_array($before, UserAnimeList::NOT_STARTED, true);
        $raised = ($data['progress'] ?? 0) > $entry->progress;
        $picked = isset($data['status']) && $data['status'] !== $before;

        // Card 6668: +1 (a save without a status) on something planned starts it.
        if ($raised && $notStarted && ! isset($data['status'])) {
            $data['status'] = UserAnimeList::STATUS_WATCHING;
        }

        // Starting something new without a start date means today. Going back to it from
        // Completed or On Hold doesn't: when that started, we don't know.
        if (
            ($data['status'] ?? null) === UserAnimeList::STATUS_WATCHING
            && $notStarted
            && $entry->progress === 0
            && $entry->started_at === null
            && empty($data['started_at'])
            && empty($data['completed_at'])
        ) {
            $data['started_at'] = now();
        }

        $entry->update($data);
        $entry->load('anime');

        return $this->applyAutoComplete($entry, raised: $raised && ! $picked);
    }

    /** Undo for a removed entry (card 6673): the row comes back as it was. */
    public function restore(UserAnimeList $entry): UserAnimeList
    {
        if ($entry->trashed()) {
            $entry->restore();
        }

        return $entry;
    }

    public function delete(UserAnimeList $entry): void
    {
        $entry->delete();
    }

    /**
     * @param  bool  $raised  this save raised the progress and nobody picked another status:
     *                        reaching the last episode then completes the entry (card 6668)
     */
    private function applyAutoComplete(UserAnimeList $entry, bool $raised): UserAnimeList
    {
        $anime = $entry->anime;
        $dirty = false;

        // When status set to completed:
        // - fill progress to total episodes (if known)
        // - default completed_at to today if unset
        if ($entry->status === UserAnimeList::STATUS_COMPLETED) {
            if ($anime && $anime->episodes !== null && $anime->episodes > 0 && $entry->progress < $anime->episodes) {
                $entry->progress = $anime->episodes;
                $dirty = true;
            }
            if ($entry->completed_at === null) {
                $entry->completed_at = now();
                $dirty = true;
            }
        }

        // When this save brought the progress to the total, auto-mark as completed
        if ($raised && $anime && $anime->episodes !== null && $entry->progress >= $anime->episodes && $anime->episodes > 0) {
            if ($entry->status !== UserAnimeList::STATUS_COMPLETED) {
                $entry->status = UserAnimeList::STATUS_COMPLETED;
                $dirty = true;
            }
            if ($entry->completed_at === null) {
                $entry->completed_at = now();
                $dirty = true;
            }
        }

        if ($dirty) {
            $entry->save();
        }

        return $entry;
    }
}
