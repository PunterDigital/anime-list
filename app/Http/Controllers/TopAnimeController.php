<?php

namespace App\Http\Controllers;

use App\Http\Resources\AnimeCardResource;
use App\Models\Anime;
use App\Support\CardFields;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class TopAnimeController extends Controller
{
    public function rated(): Response
    {
        $anime = Cache::remember('top:v2:rated:100', 86400, fn () => AnimeCardResource::plain(
            Anime::query()
                ->topRated()
                ->with(['genres', 'nextAiringEpisode'])
                ->limit(100)
                ->get()
        ));

        return Inertia::render('TopAnimePage', [
            'anime' => CardFields::only($anime, CardFields::RANKED),
            'metric' => 'rated',
        ]);
    }

    public function popular(): Response
    {
        $anime = Cache::remember('top:v2:popular:100', 86400, fn () => AnimeCardResource::plain(
            Anime::query()
                ->mostPopular()
                ->with(['genres', 'nextAiringEpisode'])
                ->limit(100)
                ->get()
        ));

        return Inertia::render('TopAnimePage', [
            'anime' => CardFields::only($anime, CardFields::RANKED),
            'metric' => 'popular',
        ]);
    }
}
