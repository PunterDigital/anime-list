<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlaylistRequest;
use App\Http\Requests\UpdatePlaylistRequest;
use App\Http\Resources\PlaylistCardResource;
use App\Http\Resources\PlaylistItemResource;
use App\Http\Resources\PlaylistResource;
use App\Models\Anime;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Services\FeatureFlagService;
use App\Services\PlaylistService;
use App\Support\LastPage;
use App\Support\ShareTags;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PlaylistController extends Controller
{
    public function __construct(
        private readonly PlaylistService $playlistService,
        private readonly FeatureFlagService $featureFlags,
    ) {}

    private function ensureFeatureEnabled(?Request $request = null): void
    {
        $user = $request?->user();
        if (! $this->featureFlags->active('playlists', $user)) {
            abort(404);
        }
    }

    public function index(Request $request): Response
    {
        $this->ensureFeatureEnabled($request);
        $playlists = $this->playlistService->getUserPlaylists($request->user());
        LastPage::orRedirect($playlists);

        return Inertia::render('PlaylistsIndexPage', [
            'playlists' => [
                'data' => PlaylistCardResource::collection($playlists->items())->resolve($request),
                'meta' => [
                    'current_page' => $playlists->currentPage(),
                    'last_page' => $playlists->lastPage(),
                    'total' => $playlists->total(),
                    'per_page' => $playlists->perPage(),
                ],
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->ensureFeatureEnabled($request);

        return Inertia::render('PlaylistEditPage', [
            'playlist' => null,
        ]);
    }

    public function show(Playlist $playlist, Request $request, ShareTags $share): Response
    {
        // The owner's account is closed or deleted: gone from the site, playlists included (card 6697).
        abort_if($playlist->user === null, 404);

        if (! $this->featureFlags->active('playlists', $playlist->user)) {
            abort(404);
        }

        if (! $playlist->is_public && $request->user()?->id !== $playlist->user_id) {
            abort(403);
        }

        $this->playlistService->getPlaylistWithItems($playlist, $request->user());

        if ($playlist->is_public) {
            $cover = $playlist->items->first()?->anime;
            $share->set(
                title: $playlist->title,
                description: Str::limit(trim("By {$playlist->user->username}, {$playlist->items->count()} anime. {$playlist->description}"), 200),
                image: $cover?->cover_image_large ?: $cover?->cover_image_medium,
            );
        }

        return Inertia::render('PlaylistDetailPage', [
            'playlist' => new PlaylistResource($playlist),
            'isOwner' => $request->user()?->id === $playlist->user_id,
        ]);
    }

    public function edit(Playlist $playlist, Request $request): Response
    {
        $this->ensureFeatureEnabled($request);
        abort_if($request->user()->id !== $playlist->user_id, 403);

        $this->playlistService->getPlaylistWithItems($playlist, $request->user());

        return Inertia::render('PlaylistEditPage', [
            'playlist' => new PlaylistResource($playlist),
        ]);
    }

    public function store(StorePlaylistRequest $request): JsonResponse
    {
        $this->ensureFeatureEnabled($request);
        $playlist = $this->playlistService->store($request->user(), $request->validated());

        return response()->json([
            'playlist' => new PlaylistResource($playlist->load('user:id,username,avatar_url')),
        ], 201);
    }

    public function update(UpdatePlaylistRequest $request, Playlist $playlist): JsonResponse
    {
        $this->ensureFeatureEnabled($request);
        $playlist->update($request->validated());

        return response()->json([
            'playlist' => new PlaylistResource($playlist->load(['user:id,username,avatar_url', 'items.anime'])),
        ]);
    }

    public function destroy(Request $request, Playlist $playlist): JsonResponse
    {
        $this->ensureFeatureEnabled($request);
        abort_if($request->user()->id !== $playlist->user_id, 403);

        $playlist->delete();

        return response()->json(null, 204);
    }

    public function addItem(Request $request, Playlist $playlist): JsonResponse
    {
        $this->ensureFeatureEnabled($request);
        abort_if($request->user()->id !== $playlist->user_id, 403);

        $request->validate([
            'anime_id' => ['required', 'integer', Anime::existsOnSite(), Rule::unique('playlist_items')->where('playlist_id', $playlist->id)],
            'note' => ['nullable', 'string', 'max:500'],
            'is_optional' => ['boolean'],
            'position' => ['sometimes', 'integer', 'min:1'],
        ], ['anime_id.unique' => 'This anime is already in the playlist.']);

        $item = $this->playlistService->addItem(
            $playlist,
            $request->input('anime_id'),
            $request->input('note'),
            $request->boolean('is_optional'),
            $request->has('position') ? $request->integer('position') : null,
        );

        $item->load('anime:id,slug,title_romaji,title_english,cover_image_medium,cover_image_large,cover_image_color,format,status,episodes,average_score,season,season_year,anilist_id');
        $item->load('anime.genres');

        return response()->json(new PlaylistItemResource($item), 201);
    }

    public function updateItem(Request $request, Playlist $playlist, PlaylistItem $item): JsonResponse
    {
        $this->ensureFeatureEnabled($request);
        abort_if($request->user()->id !== $playlist->user_id, 403);
        abort_if($item->playlist_id !== $playlist->id, 404);

        $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'is_optional' => ['sometimes', 'boolean'],
        ]);

        $item->update($request->only(['note', 'is_optional']));

        return response()->json(new PlaylistItemResource($item->load('anime')));
    }

    public function removeItem(Request $request, Playlist $playlist, PlaylistItem $item): JsonResponse
    {
        $this->ensureFeatureEnabled($request);
        abort_if($request->user()->id !== $playlist->user_id, 403);
        abort_if($item->playlist_id !== $playlist->id, 404);

        $item->delete();

        return response()->json(null, 204);
    }

    public function reorder(Request $request, Playlist $playlist): JsonResponse
    {
        $this->ensureFeatureEnabled($request);
        abort_if($request->user()->id !== $playlist->user_id, 403);

        $request->validate([
            'item_ids' => ['required', 'array'],
            'item_ids.*' => ['integer'],
        ]);

        $this->playlistService->reorder($playlist, $request->input('item_ids'));

        return response()->json(null, 204);
    }
}
