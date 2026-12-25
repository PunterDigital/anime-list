<?php

namespace App\Models;

use App\Services\AnimeRatingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserAnimeList extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_WATCHING = 'watching';

    /** Downloaded, not started (card 6603). */
    public const STATUS_READY_TO_WATCH = 'ready_to_watch';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_DROPPED = 'dropped';

    public const STATUS_PLAN_TO_WATCH = 'plan_to_watch';

    /** In the order the site shows them (card 6640), like LIST_STATUSES in resources/js/types/list.ts. */
    public const STATUSES = [
        self::STATUS_PLAN_TO_WATCH,
        self::STATUS_READY_TO_WATCH,
        self::STATUS_WATCHING,
        self::STATUS_COMPLETED,
        self::STATUS_ON_HOLD,
        self::STATUS_DROPPED,
    ];

    /** Statuses for something not started yet: the first episode moves it to Watching (card 6668). */
    public const NOT_STARTED = [
        self::STATUS_PLAN_TO_WATCH,
        self::STATUS_READY_TO_WATCH,
    ];

    /** The most episodes an entry takes when the anime's own total isn't known (card 6677). */
    public const MAX_PROGRESS = 9999;

    public const MAX_NOTES_LENGTH = 2000;

    protected $fillable = [
        'user_id',
        'anime_id',
        'status',
        'score',
        'progress',
        'rewatch_count',
        'started_at',
        'completed_at',
        'notes',
        'tags',
        'is_private',
        'is_rewatching',
    ];

    protected static function booted(): void
    {
        // Card 4476: the AniTrack rating is cached per anime; forget it when
        // a score is added, changed or removed. Every write path (list form,
        // API, MAL import, re-adding a removed entry) goes through Eloquent.
        static::saved(function (UserAnimeList $entry) {
            if ($entry->wasRecentlyCreated || $entry->wasChanged('score')) {
                AnimeRatingService::forget($entry->anime_id);
            }
        });
        static::deleted(fn (UserAnimeList $entry) => AnimeRatingService::forget($entry->anime_id));
        static::restored(fn (UserAnimeList $entry) => AnimeRatingService::forget($entry->anime_id));
    }

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'progress' => 'integer',
            'rewatch_count' => 'integer',
            'started_at' => 'date',
            'completed_at' => 'date',
            'tags' => 'array',
            'is_private' => 'boolean',
            'is_rewatching' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function anime(): BelongsTo
    {
        return $this->belongsTo(Anime::class);
    }

    /**
     * The episodes to show and count. Adding used to accept any number, so some
     * rows are over the anime's total (card 6677); they're capped here, and the
     * stored number stays in case AniList's total was the wrong one.
     */
    public function watchedEpisodes(): int
    {
        $total = $this->relationLoaded('anime') ? $this->anime?->episodes : null;

        return $total ? min($this->progress, $total) : $this->progress;
    }

    /** The sum of watchedEpisodes() over a query of list entries. */
    public static function sumWatchedEpisodes(Builder|Relation $entries): int
    {
        return (int) $entries
            ->leftJoin('anime', 'anime.id', '=', 'user_anime_lists.anime_id')
            ->selectRaw('SUM(CASE WHEN anime.episodes > 0 AND user_anime_lists.progress > anime.episodes THEN anime.episodes ELSE user_anime_lists.progress END) AS watched')
            ->value('watched');
    }

    public function getDisplayScoreAttribute(): ?int
    {
        return $this->score;
    }
}
