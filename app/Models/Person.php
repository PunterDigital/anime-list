<?php

namespace App\Models;

use App\Casts\WebAddress;
use App\Models\Concerns\SearchesNames;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Person extends Model
{
    use HasFactory, SearchesNames;

    protected $table = 'people';

    protected $fillable = [
        'anilist_id',
        'name_full',
        'name_native',
        'slug',
        'image_large',
        'image_medium',
        'gender',
        'birthdate',
        'site_url',
    ];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'site_url' => WebAddress::class,
            'role_count' => 'integer',
        ];
    }

    /** @return list<string> */
    protected function nameColumns(): array
    {
        return ['name_full', 'name_native'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::saving(function (Person $person) {
            if (! $person->slug || $person->isDirty('name_full')) {
                $person->slug = static::generateUniqueSlug($person);
            }
        });
    }

    public static function generateUniqueSlug(Person $person): string
    {
        $base = Str::slug($person->name_full) ?: 'person';

        $slug = $base;
        $counter = 2;

        while (static::where('slug', $slug)->where('id', '!=', $person->id ?? 0)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function voiceActorEntries(): HasMany
    {
        return $this->hasMany(CharacterVoiceActor::class);
    }

    /** Roles in titles the catalogue shows, the best known first. */
    public function listableRoles(): HasMany
    {
        return $this->voiceActorEntries()
            ->select('character_voice_actor.*')
            ->join('anime', 'anime.id', '=', 'character_voice_actor.anime_id')
            ->where('anime.is_adult', false)->whereNull('anime.nsfw_at')->whereNull('anime.hidden_at')
            ->with([
                'anime:id,slug,title_romaji,title_english,cover_image_large,cover_image_medium,format,season_year,average_score',
                'character:id,name_full,name_native,image_medium',
            ])
            ->orderByDesc('anime.popularity')
            ->orderByDesc('anime.season_year');
    }

    /**
     * One role, for the person's page and the public API.
     *
     * @return array{anime: array<string, mixed>|null, character: array<string, mixed>|null, language: string|null}
     */
    public static function roleFields(CharacterVoiceActor $role): array
    {
        return [
            'anime' => $role->anime ? [
                'id' => $role->anime->id,
                'slug' => $role->anime->slug,
                'title_romaji' => $role->anime->title_romaji,
                'title_english' => $role->anime->title_english,
                'cover_image_large' => $role->anime->cover_image_large,
                'cover_image_medium' => $role->anime->cover_image_medium,
                'format' => $role->anime->format,
                'season_year' => $role->anime->season_year,
                'average_score' => Anime::normalizeScore($role->anime->average_score),
            ] : null,
            'character' => $role->character ? [
                'id' => $role->character->id,
                'name_full' => $role->character->name_full,
                'name_native' => $role->character->name_native,
                'image_medium' => $role->character->image_medium,
            ] : null,
            'language' => $role->language,
        ];
    }
}
