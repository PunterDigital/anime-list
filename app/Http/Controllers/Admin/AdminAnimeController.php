<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Anime;
use App\Models\UserAnimeRecommendation;
use App\Services\DiscoverService;
use App\Services\SiteStatsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class AdminAnimeController extends Controller
{
    /**
     * Sort orders the anime list accepts. Popularity is the default so the
     * most-visited pages come first; the word-count orders let an editor
     * work from the longest or shortest synopses.
     */
    public const SORTS = ['popularity', 'words_desc', 'words_asc'];

    public function index(Request $request): Response
    {
        $query = Anime::query()
            ->select([
                'id',
                'slug',
                'title_romaji',
                'title_english',
                'format',
                'status',
                'season',
                'season_year',
                'cover_image_medium',
                'synopsis',
                'synopsis_word_count',
                'synopsis_rewritten_at',
                'hidden_at',
                'is_adult',
                'nsfw_at',
            ]);

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('title_english', 'like', "%{$search}%")
                    ->orWhere('title_romaji', 'like', "%{$search}%")
                    ->orWhere('title_native', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%");
            });
        }

        if ($request->boolean('rewritten_only')) {
            $query->whereNotNull('synopsis_rewritten_at');
        }

        if ($request->boolean('thin_only')) {
            $query->thinContent();
        }

        if ($request->boolean('hidden_only')) {
            $query->whereNotNull('hidden_at');
        }

        if ($request->boolean('nsfw_only')) {
            $query->whereNotNull('nsfw_at');
        }

        $sort = (string) $request->input('sort', 'popularity');
        if (! in_array($sort, self::SORTS, true)) {
            $sort = 'popularity';
        }

        match ($sort) {
            'words_desc' => $query->orderByDesc('synopsis_word_count')->orderByDesc('popularity'),
            'words_asc' => $query->orderBy('synopsis_word_count')->orderByDesc('popularity'),
            default => $query->orderByDesc('popularity'),
        };

        $paginator = $query
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Anime $a) => [
                'id' => $a->id,
                'slug' => $a->slug,
                'title' => $a->title_english ?: $a->title_romaji,
                'title_secondary' => $a->title_english ? $a->title_romaji : null,
                'format' => $a->format,
                'status' => $a->status,
                'season' => $a->season,
                'season_year' => $a->season_year,
                'cover_image_medium' => $a->cover_image_medium,
                'synopsis_word_count' => $a->synopsis_word_count,
                'is_thin' => $a->hasThinContent(),
                'synopsis_rewritten_at' => $a->synopsis_rewritten_at?->toIso8601String(),
                'is_hidden' => $a->isHidden(),
                'is_nsfw' => $a->isNsfw(),
                'is_adult' => $a->is_adult,
            ]);

        return Inertia::render('Admin/AnimeListPage', [
            'anime' => [
                'data' => $paginator->items(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
                'links' => [
                    'first' => $paginator->url(1),
                    'last' => $paginator->url($paginator->lastPage()),
                    'prev' => $paginator->previousPageUrl(),
                    'next' => $paginator->nextPageUrl(),
                ],
            ],
            'filters' => [
                'search' => $search ?: null,
                'rewritten_only' => $request->boolean('rewritten_only'),
                'thin_only' => $request->boolean('thin_only'),
                'hidden_only' => $request->boolean('hidden_only'),
                'nsfw_only' => $request->boolean('nsfw_only'),
                'sort' => $sort,
            ],
            'thin_content' => [
                'min_words' => Anime::MIN_INDEXABLE_SYNOPSIS_WORDS,
                'total' => Anime::query()->thinContent()->count(),
            ],
        ]);
    }

    public function edit(Anime $anime): Response
    {
        return Inertia::render('Admin/AnimeEditPage', [
            'anime' => [
                'id' => $anime->id,
                'slug' => $anime->slug,
                'title_english' => $anime->title_english,
                'title_romaji' => $anime->title_romaji,
                'title_native' => $anime->title_native,
                'cover_image_medium' => $anime->cover_image_medium,
                'format' => $anime->format,
                'status' => $anime->status,
                'season' => $anime->season,
                'season_year' => $anime->season_year,
                'synopsis' => $anime->synopsis,
                'synopsis_word_count' => $anime->synopsis_word_count,
                'is_thin' => $anime->hasThinContent(),
                'synopsis_rewritten_at' => $anime->synopsis_rewritten_at?->toIso8601String(),
                'is_hidden' => $anime->isHidden(),
                'hidden_at' => $anime->hidden_at?->toIso8601String(),
                'hidden_reason' => $anime->hidden_reason,
                'is_nsfw' => $anime->isNsfw(),
                'nsfw_at' => $anime->nsfw_at?->toIso8601String(),
                'is_adult' => $anime->is_adult,
            ],
            'min_words' => Anime::MIN_INDEXABLE_SYNOPSIS_WORDS,
        ]);
    }

    public function update(Request $request, Anime $anime): RedirectResponse
    {
        $validated = $request->validate([
            'synopsis' => ['required', 'string', 'min:10', 'max:10000'],
        ]);

        $anime->forceFill([
            'synopsis' => $validated['synopsis'],
            'synopsis_rewritten_at' => now(),
        ])->save();

        Cache::forget(Anime::pageCacheKey($anime->id));

        return redirect()
            ->route('admin.anime.edit', $anime)
            ->with('message', 'Description saved.');
    }

    /**
     * Show or hide the public title page. Hiding needs a reason so the team
     * can see later why the page was taken down (for example a copyright
     * takedown request).
     */
    public function updateVisibility(Request $request, Anime $anime): RedirectResponse
    {
        $validated = $request->validate([
            'shown' => ['required', 'boolean'],
            'hidden_reason' => ['nullable', 'required_if:shown,false', 'string', 'max:2000'],
        ]);

        $shown = (bool) $validated['shown'];

        $anime->forceFill([
            'hidden_at' => $shown ? null : ($anime->hidden_at ?? now()),
            'hidden_reason' => $shown ? null : trim($validated['hidden_reason']),
        ])->save();

        $this->forgetPublicCaches($anime);

        return redirect()
            ->route('admin.anime.edit', $anime)
            ->with('message', $shown ? 'Page is now shown.' : 'Page is now hidden.');
    }

    /**
     * Card 4198: mark a title NSFW (or clear it). Kept apart from AniList's
     * is_adult, so a refresh never undoes it.
     */
    public function updateNsfw(Request $request, Anime $anime): RedirectResponse
    {
        $validated = $request->validate([
            'nsfw' => ['required', 'boolean'],
        ]);

        $nsfw = (bool) $validated['nsfw'];

        $anime->forceFill([
            'nsfw_at' => $nsfw ? ($anime->nsfw_at ?? now()) : null,
        ])->save();

        $this->forgetPublicCaches($anime);

        return redirect()
            ->route('admin.anime.edit', $anime)
            ->with('message', $nsfw ? 'Marked NSFW.' : 'No longer marked NSFW.');
    }

    /**
     * Drop the page cache and the long-lived public listings that can link
     * to the title, so a visibility or NSFW change shows at once.
     */
    private function forgetPublicCaches(Anime $anime): void
    {
        foreach ([
            Anime::pageCacheKey($anime->id),
            'sitemap:xml',
            'top:v2:rated:100',
            'top:v2:popular:100',
            'welcome:v2:featured_anime',
            'welcome:total_anime',
            'discover:v2:trending:top10',
        ] as $key) {
            Cache::forget($key);
        }

        if ($anime->season_year && $anime->season) {
            Cache::forget("anime:seasonal:v2:{$anime->season_year}:{$anime->season}");
        }

        if ($anime->isHidden() || $anime->isNsfw()) {
            UserAnimeRecommendation::where('anime_id', $anime->id)->delete();
        }

        DiscoverService::forgetMoodCaches();
        SiteStatsService::forget();
    }

    public function reset(Anime $anime): RedirectResponse
    {
        $anime->forceFill([
            'synopsis_rewritten_at' => null,
        ])->save();

        Cache::forget(Anime::pageCacheKey($anime->id));

        return back()->with('message', 'Reverted to auto-synced description. The next sync will overwrite it.');
    }
}
