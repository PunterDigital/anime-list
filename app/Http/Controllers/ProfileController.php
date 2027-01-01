<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserProfileResource;
use App\Models\User;
use App\Models\UserAnimeList;
use App\Services\UserListService;
use App\Support\ShareTags;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function show(Request $request, User $user, ShareTags $share): Response
    {
        $share->set(
            title: "{$user->name}'s anime profile",
            description: $user->bio ?: "Check out {$user->name}'s anime profile on AniTrack.",
            image: $user->avatar_url,
            type: 'profile',
        );

        $isOwner = $request->user()?->is($user) ?? false;

        // Stats come from the list, so they follow its privacy (card 5529): a
        // private list shows none to others, and private entries never count
        // for anyone but the owner.
        if (! $isOwner && ! $user->list_is_public) {
            return Inertia::render('ProfilePage', [
                'profile' => new UserProfileResource($user),
                'stats_hidden' => true,
                'stats' => (object) [],
                'avg_score' => null,
                'episodes_watched' => 0,
            ]);
        }

        $entries = fn () => $user->animeList()
            ->when(! $isOwner, fn ($query) => $query->where('is_private', false));

        $stats = $entries()
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $scoreData = $entries()
            ->whereNotNull('score')
            ->where('score', '>', 0)
            ->selectRaw('AVG(score) as avg_score, COUNT(*) as scored_count')
            ->first();

        $episodesWatched = UserAnimeList::sumWatchedEpisodes($entries());

        return Inertia::render('ProfilePage', [
            'profile' => new UserProfileResource($user),
            'stats_hidden' => false,
            'stats' => (object) $stats,
            'avg_score' => $scoreData?->avg_score ? round($scoreData->avg_score, 2) : null,
            'episodes_watched' => $episodesWatched,
        ]);
    }

    public function list(Request $request, User $user, UserListService $listService, ShareTags $share): Response
    {
        if (! $user->list_is_public) {
            // The site's own preview: nothing about a list that isn't shared.
            $share->set('AniTrack', 'Discover, track and manage your anime, all in one place.');

            return Inertia::render('PublicListPage', [
                'profile' => new UserProfileResource($user),
                'is_public' => false,
                'entries' => [],
                'counts' => (object) [],
            ]);
        }

        $data = $listService->getPublicListForPage($user, $request->user());

        $total = array_sum($data['counts']);
        $share->set(
            title: "{$user->name}'s anime list, {$total} ".Str::plural('title', $total),
            description: "Browse {$user->name}'s anime list on AniTrack.",
            image: $user->avatar_url,
        );

        return Inertia::render('PublicListPage', [
            'profile' => new UserProfileResource($user),
            'is_public' => true,
            ...$data,
        ]);
    }

    /** The rest of a long public list (card 7112), which the page asks for after it opened. */
    public function listEntries(Request $request, User $user, UserListService $listService): JsonResponse
    {
        abort_unless($user->list_is_public, 404);

        $page = (int) $request->validate(['page' => ['required', 'integer', 'min:1', 'max:1000']])['page'];

        return response()->json(['entries' => $listService->publicListPage($user, $request->user(), $page)->resolve($request)]);
    }
}
