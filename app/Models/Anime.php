<?php

namespace App\Models;

use App\Casts\HexColor;
use App\Casts\WebAddress;
use App\Services\AnimeRefreshPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Laravel\Scout\Searchable;

class Anime extends Model
{
    use HasFactory, Searchable;

    protected $table = 'anime';

    protected $fillable = [
        'anilist_id',
        'mal_id',
        'title_romaji',
        'title_english',
        'title_native',
        'slug',
        'title_synonyms',
        'format',
        'status',
        'season',
        'season_year',
        'source',
        'episodes',
        'duration',
        'episode_count_unknown',
        'aired_from',
        'aired_to',
        'aired_from_precision',
        'aired_to_precision',
        'synopsis',
        'synopsis_word_count',
        'synopsis_rewritten_at',
        'cover_image_large',
        'cover_image_medium',
        'cover_image_color',
        'banner_image',
        'trailer_url',
        'average_score',
        'mean_score',
        'bayesian_score',
        'popularity',
        'trending',
        'favourites',
        'is_adult',
        'anilist_updated_at',
        'synced_at',
        'refresh_excluded_at',
        'refresh_exclusion_reason',
        'hidden_at',
        'hidden_reason',
        'nsfw_at',
    ];

    protected function casts(): array
    {
        return [
            'title_synonyms' => 'array',
            'cover_image_color' => HexColor::class,
            'trailer_url' => WebAddress::class,
            'episode_count_unknown' => 'boolean',
            'aired_from' => 'date',
            'aired_to' => 'date',
            'is_adult' => 'boolean',
            'anilist_updated_at' => 'datetime',
            'synced_at' => 'datetime',
            'synopsis_word_count' => 'integer',
            'synopsis_rewritten_at' => 'datetime',
            'refresh_excluded_at' => 'datetime',
            'refresh_tried_at' => 'datetime',
            'hidden_at' => 'datetime',
            'nsfw_at' => 'datetime',
        ];
    }

    /**
     * Minimum synopsis word count for a title page to be worth indexing.
     */
    public const MIN_INDEXABLE_SYNOPSIS_WORDS = 150;

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Whether the title page carries enough content to be indexed by search
     * engines. Thin pages (short or missing synopsis, no episode data, no
     * score) get a robots noindex and are left out of the sitemap.
     */
    public function isIndexable(): bool
    {
        if ($this->is_adult || $this->isNsfw() || $this->isHidden()) {
            return false;
        }

        if ($this->synopsisWordCount() < self::MIN_INDEXABLE_SYNOPSIS_WORDS) {
            return false;
        }

        if (! $this->hasEpisodeData()) {
            return false;
        }

        return $this->average_score !== null && $this->average_score > 0;
    }

    public function synopsisWordCount(): int
    {
        return static::countSynopsisWords($this->synopsis);
    }

    /**
     * Count the words in a synopsis, ignoring HTML tags and line breaks.
     * Shared by the model, the sync persistence layer and the backfill
     * migration so every stored `synopsis_word_count` uses the same rule.
     */
    public static function countSynopsisWords(?string $synopsis): int
    {
        $text = trim(strip_tags(str_replace('<br>', ' ', (string) $synopsis)));

        if ($text === '') {
            return 0;
        }

        return count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /**
     * True when the page carries fewer than the minimum number of synopsis
     * words and should be flagged for an editor to expand the content.
     */
    public function hasThinContent(): bool
    {
        return $this->synopsisWordCount() < self::MIN_INDEXABLE_SYNOPSIS_WORDS;
    }

    /**
     * Scope to anime whose stored synopsis word count is under the minimum.
     */
    public function scopeThinContent(Builder $query): Builder
    {
        return $query->where('synopsis_word_count', '<', self::MIN_INDEXABLE_SYNOPSIS_WORDS);
    }

    /**
     * Fold text into the form title search compares against: lower case, no
     * accents, apostrophes dropped ("can't" -> "cant") and every other
     * punctuation mark turned into a space ("Re:Zero" -> "re zero").
     */
    public static function normalizeSearchText(?string $text): string
    {
        $text = (string) $text;

        if (class_exists(\Normalizer::class)) {
            // NFKD splits accents off their letters and folds full-width
            // characters, so "Pokémon" and "Ｐｏｋｅｍｏｎ" both become "pokemon".
            $text = \Normalizer::normalize($text, \Normalizer::FORM_KD) ?: $text;
            $text = preg_replace('/\p{Mn}+/u', '', $text) ?? $text;
        }

        $text = mb_strtolower($text);
        $text = preg_replace("/['‘’`´]/u", '', $text) ?? $text;
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Build the stored `search_text` value from every title of an anime.
     * Each title is stored normalised and also with its spaces removed, so
     * "rezero" finds "Re:Zero" and "komisan" finds "Komi-san". Shared by the
     * model, the sync persistence layer and the backfill migration.
     *
     * @param  array<int, string>|string|null  $synonyms
     */
    public static function buildSearchText(?string $romaji, ?string $english, ?string $native, array|string|null $synonyms): string
    {
        if (is_string($synonyms)) {
            $synonyms = json_decode($synonyms, true);
        }

        $titles = array_merge([$romaji, $english, $native], is_array($synonyms) ? $synonyms : []);

        $parts = [];
        foreach ($titles as $title) {
            $normalized = static::normalizeSearchText(is_string($title) ? $title : null);
            if ($normalized === '') {
                continue;
            }

            $parts[] = $normalized;
            $compact = str_replace(' ', '', $normalized);
            if ($compact !== $normalized) {
                $parts[] = $compact;
            }
        }

        return implode(' | ', array_unique($parts));
    }

    /**
     * Scope to anime whose titles contain every word of the search term,
     * in any order, ignoring case, accents and punctuation.
     */
    public function scopeSearchTitle(Builder $query, string $term): Builder
    {
        $words = array_slice(array_unique(array_filter(explode(' ', static::normalizeSearchText($term)))), 0, 10);

        if ($words === []) {
            return $query->whereRaw('1 = 0');
        }

        // Normalised words hold only letters and digits, so no LIKE
        // wildcards need escaping.
        foreach ($words as $word) {
            $query->where('search_text', 'like', '%'.$word.'%');
        }

        return $query;
    }

    /**
     * True when the title has a known episode count or at least one episode row.
     */
    public function hasEpisodeData(): bool
    {
        if ($this->episodes !== null && $this->episodes > 0) {
            return true;
        }

        if (array_key_exists('episode_list_exists', $this->attributes)) {
            return (bool) $this->attributes['episode_list_exists'];
        }

        if ($this->relationLoaded('episodeList')) {
            return $this->episodeList->isNotEmpty();
        }

        return $this->episodeList()->exists();
    }

    protected static function booted(): void
    {
        static::saving(function (Anime $anime) {
            if (! $anime->slug || $anime->isDirty(['title_english', 'title_romaji'])) {
                $anime->slug = static::generateUniqueSlug($anime);
            }

            // Only recompute when the synopsis is part of this save, so a
            // model loaded with a partial select cannot zero the stored count.
            if (! $anime->exists || $anime->isDirty('synopsis')) {
                $anime->synopsis_word_count = static::countSynopsisWords($anime->synopsis);
            }

            if (! $anime->exists || $anime->isDirty(['title_romaji', 'title_english', 'title_native', 'title_synonyms'])) {
                $anime->search_text = static::buildSearchText(
                    $anime->title_romaji,
                    $anime->title_english,
                    $anime->title_native,
                    $anime->title_synonyms,
                );
            }
        });
    }

    public static function generateUniqueSlug(Anime $anime): string
    {
        $title = $anime->title_english ?: $anime->title_romaji;
        $base = Str::slug($title) ?: 'anime';

        $slug = $base;
        $counter = 2;

        while (static::where('slug', $slug)->where('id', '!=', $anime->id ?? 0)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    // Relationships

    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class, 'anime_genre');
    }

    public function studios(): BelongsToMany
    {
        return $this->belongsToMany(Studio::class, 'anime_studio')
            ->withPivot('is_main');
    }

    public function characters(): BelongsToMany
    {
        return $this->belongsToMany(Character::class, 'anime_character')
            ->withPivot('role');
    }

    public function voiceActorEntries(): HasMany
    {
        return $this->hasMany(CharacterVoiceActor::class);
    }

    public function relations(): HasMany
    {
        return $this->hasMany(AnimeRelation::class);
    }

    public function airingSchedules(): HasMany
    {
        return $this->hasMany(AiringSchedule::class);
    }

    public function nextAiringEpisode(): HasOne
    {
        // Card 5717: one-of-many, so eager loading fetches one row per anime
        // (the earliest future airing) instead of hydrating every future
        // schedule row and keeping the first. Ties on airs_at go to the
        // lowest id.
        return $this->hasOne(AiringSchedule::class)->ofMany(
            ['airs_at' => 'min', 'id' => 'min'],
            fn ($q) => $q->where('airs_at', '>', now()),
        );
    }

    public function episodeList(): HasMany
    {
        return $this->hasMany(Episode::class);
    }

    public function userEntries(): HasMany
    {
        return $this->hasMany(UserAnimeList::class);
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }

    public function externalIds(): HasMany
    {
        return $this->hasMany(ExternalId::class);
    }

    // Scopes

    public function scopeFinished(Builder $query): Builder
    {
        return $query->where('status', 'FINISHED');
    }

    public function scopeReleasing(Builder $query): Builder
    {
        return $query->where('status', 'RELEASING');
    }

    public function scopeForSeason(Builder $query, int $year, string $season): Builder
    {
        return $query->where('season_year', $year)->where('season', $season);
    }

    /** The order of /top. */
    public function scopeTopRated(Builder $query): Builder
    {
        return $query->safeForWork()->visible()
            ->where('bayesian_score', '>', 0)
            ->orderByDesc('bayesian_score')
            ->orderByDesc('id');
    }

    /** The order of /top/popular. */
    public function scopeMostPopular(Builder $query): Builder
    {
        return $query->safeForWork()->visible()
            ->orderByDesc('popularity')
            ->orderByDesc('id');
    }

    public function scopeByFormat(Builder $query, string $format): Builder
    {
        return $query->where('format', $format);
    }

    public function scopeAdultContent(Builder $query, bool $include = false): Builder
    {
        return $include ? $query : $query->where('is_adult', false);
    }

    /**
     * True when an admin has taken the title page down (for example after a
     * copyright takedown request).
     */
    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /**
     * Anime whose title page is not hidden by an admin.
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNull($query->qualifyColumn('hidden_at'));
    }

    /**
     * Titles whose page can open for somebody (card 7143): not an AniList adult title (404 for
     * everyone) and not hidden by an admin. NSFW titles count, signed-in people may open those.
     */
    public function scopeOnSite(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_adult'), false)
            ->whereNull($query->qualifyColumn('hidden_at'));
    }

    /** The same as a validation rule, for an anime id someone sends. */
    public static function existsOnSite(): Exists
    {
        return Rule::exists('anime', 'id')->where('is_adult', false)->whereNull('hidden_at');
    }

    /**
     * True when an admin has marked the title NSFW (card 4198). Separate
     * from AniList's own is_adult, which every refresh overwrites.
     */
    public function isNsfw(): bool
    {
        return $this->nsfw_at !== null;
    }

    /**
     * Anime that AniList does not flag as adult and no admin marked NSFW:
     * the titles search, listings and the sitemap may show (card 4198).
     */
    public function scopeSafeForWork(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_adult'), false)
            ->whereNull($query->qualifyColumn('nsfw_at'));
    }

    /**
     * Anime whose local copy has not been refreshed from AniList recently
     * (never-synced rows included).
     */
    public function scopeStale(Builder $query, ?int $days = null): Builder
    {
        $days ??= (int) config('anilist.refresh.stale_after_days', 30);
        $cutoff = now()->subDays($days);

        return $query->where(function (Builder $q) use ($cutoff) {
            $q->whereNull('synced_at')->orWhere('synced_at', '<', $cutoff);
        });
    }

    /**
     * Anime the stale-refresh sweep is still allowed to fetch.
     */
    public function scopeRefreshable(Builder $query): Builder
    {
        $again = now()->subDays((int) config('anilist.refresh.excluded_again_after_days', 180));

        return $query
            ->where(fn (Builder $q) => $q
                ->whereNull('refresh_excluded_at')
                // Long finished or gone: seldom, but not never. What an admin took out stays out.
                ->orWhere(fn (Builder $excluded) => $excluded
                    ->where('refresh_excluded_at', '<', $again)
                    ->where('refresh_exclusion_reason', '!=', AnimeRefreshPolicy::REASON_MANUAL)))
            // Asked for tonight already, and not refreshed by it.
            ->where(fn (Builder $q) => $q
                ->whereNull('refresh_tried_at')
                ->orWhere('refresh_tried_at', '<', now()->subHours(20)));
    }

    public function scopeRefreshExcluded(Builder $query): Builder
    {
        return $query->whereNotNull('refresh_excluded_at');
    }

    // Score normalization (stored 0-100, displayed 0-10)

    /**
     * Cache key of the anime page's cached data (AnimeController::show).
     * Card 5709 changed the value from an Eloquent graph to plain arrays,
     * hence v4: v3 entries are never read again and expire within the hour.
     */
    public static function pageCacheKey(int $id): string
    {
        return "anime:v7:{$id}";
    }

    public static function normalizeScore(?int $score): ?float
    {
        return $score !== null ? round($score / 10, 1) : null;
    }

    // Scout

    public function shouldBeSearchable(): bool
    {
        return ! $this->isHidden();
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'title_romaji' => $this->title_romaji,
            'title_english' => $this->title_english,
            'title_native' => $this->title_native,
            'title_synonyms' => $this->title_synonyms,
            'format' => $this->format,
            'status' => $this->status,
            'season_year' => $this->season_year,
        ];
    }
}
