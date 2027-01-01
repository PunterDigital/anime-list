<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Playlist extends Model
{
    use HasFactory, SoftDeletes;

    /** Limits (card 7112). Who already has more keeps them, but can't add another. */
    public const MAX_PER_USER = 200;

    public const MAX_ITEMS = 500;

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'slug',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::saving(function (Playlist $playlist) {
            // Only once: a renamed playlist keeps its address, or links already shared break (card 6675).
            if (! $playlist->slug) {
                $playlist->slug = static::generateUniqueSlug($playlist);
            }
        });
    }

    public static function generateUniqueSlug(Playlist $playlist): string
    {
        // The column holds 255, and a title in another script gets longer as a slug.
        $base = Str::slug($playlist->title) ?: 'playlist';
        $base = rtrim(substr($base, 0, 240), '-');
        $slugs = [$base, ...array_map(fn (int $number): string => "{$base}-{$number}", range(2, 10))];

        // Deleted playlists still hold their slug in the unique index.
        $taken = static::withTrashed()->whereIn('slug', $slugs)->where('id', '!=', $playlist->id ?? 0)->pluck('slug')->all();

        // One query, however many have this title (card 7112).
        return array_values(array_diff($slugs, $taken))[0] ?? $base.'-'.Str::lower(Str::random(8));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PlaylistItem::class)->orderBy('position');
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }
}
