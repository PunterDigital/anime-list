<?php

namespace App\Services;

use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlaylistService
{
    public const PER_PAGE = 24;

    public function getUserPlaylists(User $user): LengthAwarePaginator
    {
        return $this->ownedBy($user)->paginate(self::PER_PAGE);
    }

    /** Somebody's playlists, the newest first, with what a card shows. */
    public function ownedBy(User $user): HasMany
    {
        return $user->playlists()
            // A card shows three covers.
            ->with(['items' => fn ($items) => $items->limit(3), 'items.anime:id,slug,title_romaji,title_english,cover_image_medium'])
            ->withCount('items')
            ->latest()
            ->orderByDesc('id');
    }

    /**
     * Signed-out viewers don't get items for titles an admin marked NSFW
     * (card 4198). Only the owner still gets items for titles that are off
     * the site: AniList's adult ones and the ones an admin hid (card 7143).
     */
    public function getPlaylistWithItems(Playlist $playlist, ?User $viewer): Playlist
    {
        return $playlist->load([
            'user:id,username,avatar_url',
            'items' => fn ($q) => $viewer?->id === $playlist->user_id
                ? $q
                : $q->whereHas('anime', fn ($anime) => $anime->onSite()->when($viewer === null, fn ($a) => $a->safeForWork())),
            'items.anime:id,slug,title_romaji,title_english,cover_image_medium,cover_image_large,cover_image_color,format,status,episodes,average_score,season,season_year,anilist_id',
            'items.anime.genres',
        ]);
    }

    public function store(User $user, array $data): Playlist
    {
        if ($user->playlists()->count() >= Playlist::MAX_PER_USER) {
            throw ValidationException::withMessages([
                'title' => 'You have '.Playlist::MAX_PER_USER.' playlists, which is the most an account can have. Delete one to make room.',
            ]);
        }

        return $user->playlists()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'is_public' => $data['is_public'] ?? false,
        ]);
    }

    /**
     * Adds at the end, or as number `$place` in the list: that is how Undo puts a removed
     * item back (card 6675). Removing leaves gaps in `position`, so the rest is renumbered.
     */
    public function addItem(Playlist $playlist, int $animeId, ?string $note = null, bool $isOptional = false, ?int $place = null): PlaylistItem
    {
        if ($playlist->items()->count() >= Playlist::MAX_ITEMS) {
            throw ValidationException::withMessages([
                'anime_id' => 'This playlist has '.Playlist::MAX_ITEMS.' anime, which is the most it can hold.',
            ]);
        }

        return DB::transaction(function () use ($playlist, $animeId, $note, $isOptional, $place) {
            $item = $playlist->items()->create([
                'anime_id' => $animeId,
                'position' => ($playlist->items()->max('position') ?? 0) + 1,
                'note' => $note,
                'is_optional' => $isOptional,
            ]);

            if ($place !== null) {
                $ids = $playlist->items()->whereKeyNot($item->id)->pluck('id')->all();
                array_splice($ids, $place - 1, 0, [$item->id]);
                $this->reorder($playlist, $ids);
                $item->refresh();
            }

            return $item;
        });
    }

    public function reorder(Playlist $playlist, array $itemIds): void
    {
        $existingIds = $playlist->items()->pluck('id')->sort()->values()->all();
        $submittedIds = collect($itemIds)->map(fn ($id) => (int) $id)->sort()->values()->all();

        if ($existingIds !== $submittedIds) {
            abort(422, 'Item IDs do not match the playlist items.');
        }

        DB::transaction(function () use ($playlist, $itemIds) {
            foreach ($itemIds as $position => $itemId) {
                $playlist->items()->where('id', $itemId)->update(['position' => $position + 1]);
            }
        });
    }
}
