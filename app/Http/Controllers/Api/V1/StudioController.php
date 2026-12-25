<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\PagesResults;
use App\Http\Controllers\Controller;
use App\Http\Resources\AnimeCardResource;
use App\Models\Studio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Studios and producers (card 7045); `is_animation_studio` tells them apart. */
class StudioController extends Controller
{
    use PagesResults;

    public function index(Request $request): JsonResponse
    {
        $request->validate($this->pageRules() + ['search' => ['nullable', 'string', 'max:200']]);

        $search = trim((string) $request->string('search'));

        $page = Studio::query()
            ->withListableAnime()
            ->when($search !== '', fn ($q) => $q->searchName($search))
            ->orderByDesc('anime_count')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($this->perPage($request));

        return response()->json($this->pageOf($page, array_map($this->studio(...), $page->items())));
    }

    public function show(Request $request, Studio $studio): JsonResponse
    {
        $request->validate($this->pageRules());

        $page = $studio->anime()
            ->safeForWork()->visible()
            ->with(['genres', 'nextAiringEpisode'])
            ->orderByDesc('popularity')
            ->orderByDesc('anime.id')
            ->paginate($this->perPage($request));

        $studio->setAttribute('anime_count', $page->total());

        return response()->json([
            'studio' => $this->studio($studio),
            'anime' => $this->pageOf($page, AnimeCardResource::collection($page->items())->resolve($request)),
        ]);
    }

    /** @return array<string, mixed> */
    private function studio(Studio $studio): array
    {
        return [
            'id' => $studio->id,
            'slug' => $studio->slug,
            'name' => $studio->name,
            'is_animation_studio' => $studio->is_animation_studio,
            'website_url' => $studio->website_url,
            'anime_count' => (int) $studio->getAttribute('anime_count'),
        ];
    }
}
