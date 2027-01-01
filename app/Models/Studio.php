<?php

namespace App\Models;

use App\Casts\WebAddress;
use App\Models\Concerns\SearchesNames;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class Studio extends Model
{
    use HasFactory, SearchesNames;

    protected $fillable = [
        'anilist_id',
        'name',
        'slug',
        'is_animation_studio',
        'website_url',
    ];

    protected function casts(): array
    {
        return [
            'is_animation_studio' => 'boolean',
            'website_url' => WebAddress::class,
        ];
    }

    /** @return list<string> */
    protected function nameColumns(): array
    {
        return ['name'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::saving(function (Studio $studio) {
            if (! $studio->slug || $studio->isDirty('name')) {
                $studio->slug = static::generateUniqueSlug($studio);
            }
        });
    }

    public static function generateUniqueSlug(Studio $studio): string
    {
        $base = Str::slug($studio->name) ?: 'studio';

        $slug = $base;
        $counter = 2;

        while (static::where('slug', $slug)->where('id', '!=', $studio->id ?? 0)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /** Studios with at least one title the catalogue shows, and how many (`anime_count`). */
    public function scopeWithListableAnime(Builder $query): Builder
    {
        return $query
            ->whereHas('anime', fn ($q) => $q->safeForWork()->visible())
            ->withCount(['anime' => fn ($q) => $q->safeForWork()->visible()]);
    }

    public function anime(): BelongsToMany
    {
        return $this->belongsToMany(Anime::class, 'anime_studio')
            ->withPivot('is_main');
    }
}
