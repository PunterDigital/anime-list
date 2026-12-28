<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PagesResults;
use App\Http\Controllers\Controller;
use App\Http\Requests\StorePlaylistRequest;
use App\Http\Requests\UpdatePlaylistRequest;
use App\Http\Resources\PlaylistCardResource;
use App\Http\Resources\PlaylistResource;
use App\Models\Playlist;
use App\Services\FeatureFlagService;
use App\Services\PlaylistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Playlists (card 7057). Deleting one and everything about its titles go straight to the
 * site's PlaylistController, which already answers in JSON and checks the owner.
 */
class PlaylistController extends Controller
{
    use PagesResults;

    public function __construct(private readonly PlaylistService $playlists) {}

    /** Your own playlists, the newest first. */
    public function index(Request $request): JsonResponse
    {
        $request->validate($this->pageRules());

        $page = $this->playlists->ownedBy($request->user())
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return response()->json($this->pageOf($page, PlaylistCardResource::collection($page->items())->resolve($request)));
    }

    /** Your own, or somebody else's public one. */
    public function show(Request $request, Playlist $playlist, FeatureFlagService $flags): JsonResponse
    {
        // As on the site: gone with a closed account (card 6697), and with the owner's flag.
        abort_if($playlist->user === null || ! $flags->active('playlists', $playlist->user), 404);
        abort_unless($playlist->is_public || $playlist->user_id === $request->user()->id, 403);

        return $this->answer($request, $playlist);
    }

    public function store(StorePlaylistRequest $request): JsonResponse
    {
        return $this->answer($request, $this->playlists->store($request->user(), $request->validated()), 201);
    }

    public function update(UpdatePlaylistRequest $request, Playlist $playlist): JsonResponse
    {
        $playlist->update($request->validated());

        return $this->answer($request, $playlist);
    }

    private function answer(Request $request, Playlist $playlist, int $status = 200): JsonResponse
    {
        return response()->json(new PlaylistResource($this->playlists->getPlaylistWithItems($playlist, $request->user())), $status);
    }
}
