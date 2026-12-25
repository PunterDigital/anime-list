<?php

namespace App\Models;

use App\Services\AnimeRatingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    public function getDisplayScoreAttribute(): ?int
    {
        return $this->score;
    }
}
