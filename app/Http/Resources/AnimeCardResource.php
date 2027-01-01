<?php

namespace App\Http\Resources;

use App\Models\Anime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class AnimeCardResource extends JsonResource
{
    /**
     * Cards to put in the cache. resolve() leaves genres and the next episode as objects that still
     * hold their models, and nothing comes back from the cache but plain values (card 7163).
     *
     * @param  Collection<int, Anime>  $anime
     * @return list<array<string, mixed>>
     */
    public static function plain(Collection $anime): array
    {
        return json_decode(json_encode(self::collection($anime)->resolve(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'anilist_id' => $this->anilist_id,
            'title_romaji' => $this->title_romaji,
            'title_english' => $this->title_english,
            'format' => $this->format,
            'status' => $this->status,
            'season' => $this->season,
            'season_year' => $this->season_year,
            'episodes' => $this->episodes,
            'cover_image_large' => $this->cover_image_large,
            'cover_image_medium' => $this->cover_image_medium,
            'cover_image_color' => $this->cover_image_color,
            'average_score' => Anime::normalizeScore($this->average_score),
            'bayesian_score' => Anime::normalizeScore($this->bayesian_score),
            'popularity' => $this->popularity,
            'genres' => GenreResource::collection($this->whenLoaded('genres')),
            'next_airing_episode' => $this->whenLoaded('nextAiringEpisode', function () {
                return $this->nextAiringEpisode
                    ? new AiringScheduleResource($this->nextAiringEpisode)
                    : null;
            }),
        ];
    }
}
