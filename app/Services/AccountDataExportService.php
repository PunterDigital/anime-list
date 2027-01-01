<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Models\UserAnimeRecommendation;

/**
 * Everything someone put into their account, to take along before it is erased (card 6933).
 * Unlike the MyAnimeList export it also has titles without a MyAnimeList id, playlists and the profile.
 */
class AccountDataExportService
{
    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        $anime = 'anime:id,anilist_id,mal_id,title_romaji,title_english,episodes';

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'pending_email' => $user->pending_email,
                'bio' => $user->bio,
                'timezone' => $user->timezone,
                'avatar_url' => $user->avatar_url,
                'list_is_public' => $user->list_is_public,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'list' => $user->animeList()->with($anime)->orderBy('id')->get()->map(fn (UserAnimeList $entry): array => [
                ...$this->title($entry->anime),
                'status' => $entry->status,
                'score' => $entry->score ?: null,
                'progress' => $entry->watchedEpisodes(),
                'rewatch_count' => $entry->rewatch_count,
                'started_at' => $entry->started_at?->toDateString(),
                'completed_at' => $entry->completed_at?->toDateString(),
                'notes' => $entry->notes,
                'tags' => $entry->tags ?? [],
                'is_private' => $entry->is_private,
            ])->all(),
            'playlists' => $user->playlists()->with("items.{$anime}")->orderBy('id')->get()->map(fn (Playlist $playlist): array => [
                'title' => $playlist->title,
                'description' => $playlist->description,
                'is_public' => $playlist->is_public,
                'items' => $playlist->items->sortBy('position')->map(fn (PlaylistItem $item): array => [
                    ...$this->title($item->anime),
                    'note' => $item->note,
                    'is_optional' => $item->is_optional,
                ])->values()->all(),
            ])->all(),
            // Worked out from the list, for "Picked for you" (card 7141).
            'recommendations' => UserAnimeRecommendation::where('user_id', $user->id)->with($anime)->orderBy('rank')->get()
                ->map(fn (UserAnimeRecommendation $row): array => [
                    ...$this->title($row->anime),
                    'rank' => $row->rank,
                    'computed_at' => $row->computed_at->toIso8601String(),
                ])->all(),
            // Sign-ins and changes to the account, of the last 90 days (card 7113).
            'security_events' => AuditEvent::where('user_id', $user->id)->orderBy('id')->get()
                ->map(fn (AuditEvent $row): array => ['event' => $row->event, 'at' => $row->created_at->toIso8601String()])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function title(?object $anime): array
    {
        return [
            'title' => $anime?->title_english ?: $anime?->title_romaji,
            'anilist_id' => $anime?->anilist_id,
            'mal_id' => $anime?->mal_id,
        ];
    }
}
